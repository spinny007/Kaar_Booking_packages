<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Booking;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingAccess;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceCalculator;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/** Sets or replaces the price and asks the customer to pay it. */
final class QuoteBooking
{
    private const QUOTABLE = ['pending_admin_review', 'quoted', 'pending_payment'];

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly BookingRepository $bookings,
        private readonly BookingNotifier $notifier,
        private readonly PriceCalculator $calculator,
        private readonly TripTime $time,
        private readonly Registry $params
    ) {
    }

    /**
     * @param array<string, mixed> $priceInput
     * @return array<string, mixed>
     */
    public function execute(int $bookingId, array $priceInput, int $validHours, int $actorId, ?int $version = null): array
    {
        $price = $this->calculator->calculate($priceInput);

        // Razorpay does not accept orders below one rupee.
        if ($price['totalMinor'] < 100) {
            throw new \DomainException('Enter a price above zero.');
        }

        $booking = $this->bookings->transactional(function () use ($bookingId, $price, $validHours, $actorId, $version): array {
            $booking = $this->bookings->lock($bookingId, $version);

            if (!in_array($booking['status'], self::QUOTABLE, true)) {
                throw new \DomainException('The price can no longer be changed for this booking.');
            }

            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $departure = new \DateTimeImmutable((string) $booking['departure_at'], new \DateTimeZone('UTC'));

            if ($departure <= $now) {
                throw new \DomainException('The departure time has passed. Create a new booking.');
            }

            $expires = min($now->modify('+' . max(1, min(720, $validHours)) . ' hours'), $departure);
            $snapshot = json_encode(['version' => 2, 'currency' => (string) $booking['currency']] + $price, JSON_THROW_ON_ERROR);
            $total = Money::toDecimal($price['totalMinor']);
            $this->bookings->closeQuotes($bookingId, 'superseded');
            $quote = (object) [
                'booking_id' => $bookingId,
                'public_token' => $this->uuid(),
                'customer_id' => $booking['customer_id'],
                'product_type' => $booking['product_type'],
                'pricing_snapshot' => $snapshot,
                'total_amount' => $total,
                'currency' => $booking['currency'],
                'status' => 'active',
                'expires_at' => $expires->format(TripTime::SQL),
                'created' => $now->format(TripTime::SQL),
                'created_by' => $actorId,
            ];
            $this->db->insertObject('#__kaar_quotes', $quote, 'id');
            $fields = [
                'pricing_snapshot' => $snapshot,
                'total_amount' => $total,
                'access_nonce' => $booking['access_nonce'] ?: BookingAccess::newNonce(),
            ];
            $reason = 'Quote sent: ' . Money::format($price['totalMinor'], (string) $booking['currency']);

            if ($booking['status'] === BookingStatus::PendingPayment->value) {
                $booking = $this->bookings->update($booking, $fields, $actorId);
                $this->bookings->history($bookingId, BookingStatus::PendingPayment->value, BookingStatus::PendingPayment->value, $actorId, $reason);
            } else {
                $booking = $this->bookings->transition($booking, BookingStatus::PendingPayment, $actorId, $reason, $fields);
            }

            $this->bookings->audit($bookingId, $actorId, 'booking.quoted', ['quoteId' => (int) $quote->id]);
            $this->notifier->queue($booking, 'booking.quoted', 'customer');

            return $booking;
        });
        $this->notifier->sendFor($bookingId);

        return $booking;
    }

    /**
     * Values to show in the price form before the operator edits them.
     *
     * @param array<string, mixed> $booking
     * @return array<string, float|int|string>
     */
    public function suggest(array $booking): array
    {
        $saved = json_decode((string) ($booking['pricing_snapshot'] ?? ''), true);

        if (is_array($saved) && ($saved['version'] ?? 0) === 2 && is_array($saved['inputs'] ?? null)) {
            return $saved['inputs'];
        }

        $values = [
            'distanceKm' => 0, 'perKm' => 0, 'minKmPerDay' => 0, 'driverAllowance' => 0, 'baseFare' => 0, 'tolls' => 0, 'discount' => 0,
            'days' => $this->time->days((string) $booking['departure_at'], $booking['return_at']),
            'taxPercent' => (float) $this->params->get('tax_percent', 0),
        ];

        if ((int) $booking['package_id'] > 0) {
            $package = $this->db->setQuery('SELECT base_price, booking_mode FROM ' . $this->db->quoteName('#__kaar_packages') . ' WHERE id = ' . (int) $booking['package_id'])->loadAssoc();

            if ($package) {
                $values['baseFare'] = (float) $package['base_price'] * ($package['booking_mode'] === 'per_seat' ? (int) $booking['passengers'] : 1);
            }

            return $values;
        }

        $plan = $this->db->setQuery(
            'SELECT * FROM ' . $this->db->quoteName('#__kaar_price_plans') . ' WHERE state = 1 AND vehicle_type_id = ' . (int) $booking['vehicle_type_id']
            . ' AND service_type IN (' . $this->db->quote('') . ', ' . $this->db->quote((string) $booking['service_type']) . ') ORDER BY service_type DESC, id DESC',
            0,
            1
        )->loadAssoc();

        if ($plan) {
            $values = array_merge($values, [
                'perKm' => (float) $plan['per_km'], 'minKmPerDay' => (float) $plan['min_km_per_day'], 'driverAllowance' => (float) $plan['driver_allowance'],
                'baseFare' => (float) $plan['base_fare'], 'taxPercent' => (float) $plan['tax_percent'],
            ]);
        }

        if ($booking['driver_mode'] === 'self_drive') {
            $values['driverAllowance'] = 0;
        }

        return $values;
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
