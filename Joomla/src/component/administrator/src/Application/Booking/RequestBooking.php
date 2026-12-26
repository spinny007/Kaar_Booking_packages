<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Booking;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingAccess;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingReference;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\IdempotencyKey;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TooManyRequests;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\ValidationException;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/** Creates a booking request from the website, the API or a phone call with one set of rules. */
final class RequestBooking
{
    public const SERVICES = ['outstation_one_way', 'outstation_round_trip', 'airport', 'hourly', 'half_day', 'full_day', 'tour_package', 'wedding_event'];
    private const MAX_REQUESTS_PER_HOUR = 5;

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly BookingRepository $bookings,
        private readonly BookingNotifier $notifier,
        private readonly TripTime $time,
        private readonly Registry $params
    ) {
    }

    /**
     * With a key, repeating the same request returns the booking of the first one, even when both arrive together.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function execute(array $input, string $source, int $actorId, ?IdempotencyKey $key = null): array
    {
        // Looked up before the rules run, because a repeated request may break a rule by now, such as a passed departure.
        $existing = $this->byKey($key);

        if ($existing) {
            return $existing;
        }

        try {
            return $this->create($input, $source, $actorId, $key);
        } catch (\Throwable $error) {
            // The same request arrived a moment earlier: the database refuses a second booking with this key,
            // and rules such as the hourly limit already count the first one. The first booking is the answer.
            return $this->byKey($key) ?? throw $error;
        }
    }

    /** @return array<string, mixed>|null */
    private function byKey(?IdempotencyKey $key): ?array
    {
        $booking = $key ? $this->bookings->findByRequestKey($key->hash) : null;

        if ($booking) {
            $key->assertSameRequest($booking);
        }

        return $booking;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function create(array $input, string $source, int $actorId, ?IdempotencyKey $key): array
    {
        $text = static fn (string $key, int $length): string => mb_substr(trim(is_scalar($input[$key] ?? null) ? (string) $input[$key] : ''), 0, $length);
        $isPhone = $source === 'phone';
        $name = $text('customer_name', 190);
        $email = $text('customer_email', 190);
        $phone = $text('customer_phone', 40);

        if ($name === '') {
            throw new ValidationException('customer_name', 'Enter the customer name.');
        }

        if ($email !== '' ? !filter_var($email, FILTER_VALIDATE_EMAIL) : !$isPhone) {
            throw new ValidationException('customer_email', 'Enter a valid email address.');
        }

        if ($source !== 'flutter_customer' && preg_match_all('/\d/', $phone) < 7) {
            throw new ValidationException('customer_phone', 'Enter a phone number we can call.');
        }

        $package = $this->package((int) ($input['package_id'] ?? 0));
        $service = $package ? 'tour_package' : $text('service_type', 40);

        if (!in_array($service, self::SERVICES, true)) {
            throw new ValidationException('service_type', 'Choose a service type.');
        }

        if ($service === 'tour_package' && !$package) {
            throw new ValidationException('package_id', 'Choose a package.');
        }

        $departure = $this->date('departure_at', $input);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        if ($departure <= $now) {
            throw new ValidationException('departure_at', 'Departure must be in the future.');
        }

        $advanceDays = max(1, (int) $this->params->get('advance_days', 365));

        if ($departure > $now->modify('+' . $advanceDays . ' days')) {
            throw new ValidationException('departure_at', 'Bookings open ' . $advanceDays . ' days ahead.');
        }

        $return = trim((string) ($input['return_at'] ?? '')) === '' ? null : $this->date('return_at', $input);

        if ($package && $return === null) {
            $return = $departure->modify('+' . max(1, (int) $package['duration_days']) . ' days');
        }

        if ($service === 'outstation_round_trip' && $return === null) {
            throw new ValidationException('return_at', 'Enter the return date and time.');
        }

        if ($return !== null && $return <= $departure) {
            throw new ValidationException('return_at', 'Return must be after departure.');
        }

        $passengers = (int) ($input['passengers'] ?? 1);

        if ($passengers < 1 || $passengers > 100) {
            throw new ValidationException('passengers', 'Enter between 1 and 100 passengers.');
        }

        $driverMode = $text('driver_mode', 24) ?: 'with_driver';

        if (!in_array($driverMode, ['with_driver', 'self_drive'], true) || !(int) $this->params->get($driverMode, $driverMode === 'with_driver' ? 1 : 0)) {
            throw new ValidationException('driver_mode', 'This driver option is not available.');
        }

        $typeId = $package ? (int) $package['vehicle_type_id'] : (int) ($input['vehicle_type_id'] ?? 0);
        $this->assertVehicleType($typeId, $passengers, $driverMode);

        if ($package && (int) $package['capacity'] > 0 && $passengers > (int) $package['capacity']) {
            throw new ValidationException('passengers', 'This package takes up to ' . (int) $package['capacity'] . ' passengers.');
        }

        $origin = $text('origin_text', 500);
        $destination = $text('destination_text', 500) ?: ($package ? (string) $package['title'] : '');

        if ($origin === '') {
            throw new ValidationException('origin_text', 'Enter the pickup place.');
        }

        if ($destination === '' && !in_array($service, ['hourly', 'half_day', 'full_day', 'wedding_event'], true)) {
            throw new ValidationException('destination_text', 'Enter the destination.');
        }

        if (!$isPhone) {
            $this->assertNotFlooding($email, $now);
        }

        $stops = array_slice(array_values(array_filter(array_map(
            static fn (mixed $stop): string => is_scalar($stop) ? mb_substr(trim((string) $stop), 0, 200) : '',
            is_array($input['stops'] ?? null) ? $input['stops'] : []
        ))), 0, 20);

        $booking = $this->bookings->transactional(function () use ($now, $source, $package, $service, $actorId, $isPhone, $name, $email, $phone, $typeId, $origin, $destination, $stops, $departure, $return, $passengers, $driverMode, $text, $key): array {
            $booking = $this->bookings->insert([
                'reference' => BookingReference::generate($now),
                'source' => $source,
                'product_type' => $package ? 'tour_package' : 'vehicle',
                'service_type' => $service,
                'customer_id' => $isPhone ? null : $this->customerId($actorId),
                'customer_name' => $name,
                'customer_email' => $email,
                'customer_phone' => $phone,
                'package_id' => $package ? (int) $package['id'] : null,
                'departure_id' => null,
                'vehicle_type_id' => $typeId ?: null,
                'origin_text' => $origin,
                'destination_text' => $destination,
                'stops_json' => json_encode($stops, JSON_THROW_ON_ERROR),
                'departure_at' => $departure->format(TripTime::SQL),
                'return_at' => $return?->format(TripTime::SQL),
                'passengers' => $passengers,
                'driver_mode' => $driverMode,
                'status' => 'pending_admin_review',
                'payment_status' => 'unpaid',
                'pricing_snapshot' => null,
                'total_amount' => 0,
                'currency' => 'INR',
                'access_nonce' => BookingAccess::newNonce(),
                'admin_notes' => $isPhone ? $text('admin_notes', 2000) : null,
                'created_by' => $actorId,
                'created' => $now->format(TripTime::SQL),
                'modified_by' => 0,
                'version' => 1,
                'request_key' => $key?->hash,
                'request_hash' => $key?->requestHash,
            ]);
            $this->notifier->queue($booking, 'booking.requested', 'customer');

            if (!$isPhone) {
                $this->notifier->queue($booking, 'booking.requested', 'operator');
            }

            return $booking;
        });
        $this->notifier->sendFor((int) $booking['id']);

        return $booking;
    }

    /** @param array<string, mixed> $input */
    private function date(string $field, array $input): \DateTimeImmutable
    {
        try {
            return $this->time->parse(is_scalar($input[$field] ?? null) ? (string) $input[$field] : '');
        } catch (\DomainException $error) {
            throw new ValidationException($field, $error->getMessage());
        }
    }

    /** @return array<string, mixed>|null */
    private function package(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $now = $this->db->quote(gmdate(TripTime::SQL));
        $package = $this->db->setQuery(
            'SELECT id, title, vehicle_type_id, capacity, duration_days FROM ' . $this->db->quoteName('#__kaar_packages') . ' WHERE id = ' . $id
            . ' AND state = 1 AND (sale_start IS NULL OR sale_start <= ' . $now . ') AND (sale_end IS NULL OR sale_end >= ' . $now . ')'
        )->loadAssoc();

        return $package ?: throw new ValidationException('package_id', 'This package is not available now.');
    }

    private function assertVehicleType(int $typeId, int $passengers, string $driverMode): void
    {
        if ($typeId < 1) {
            return;
        }

        $type = $this->db->setQuery(
            'SELECT passenger_capacity, with_driver, self_drive FROM ' . $this->db->quoteName('#__kaar_vehicle_types') . ' WHERE state = 1 AND id = ' . $typeId
        )->loadAssoc();

        if (!$type || (int) $type[$driverMode] !== 1) {
            throw new ValidationException('vehicle_type_id', 'This vehicle type is not available for this trip.');
        }

        if ($passengers > (int) $type['passenger_capacity']) {
            throw new ValidationException('passengers', 'This vehicle type takes up to ' . (int) $type['passenger_capacity'] . ' passengers.');
        }
    }

    private function assertNotFlooding(string $email, \DateTimeImmutable $now): void
    {
        $recent = (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__kaar_bookings') . ' WHERE customer_email = ' . $this->db->quote($email)
            . ' AND created >= ' . $this->db->quote($now->modify('-1 hour')->format(TripTime::SQL))
        )->loadResult();

        if ($recent >= self::MAX_REQUESTS_PER_HOUR) {
            throw new TooManyRequests('customer_email', 'Too many requests from this address. Try again in an hour or call us.', 3600);
        }
    }

    private function customerId(int $userId): ?int
    {
        if ($userId < 1) {
            return null;
        }

        return (int) $this->db->setQuery('SELECT id FROM ' . $this->db->quoteName('#__kaar_customers') . ' WHERE user_id = ' . $userId)->loadResult() ?: null;
    }
}
