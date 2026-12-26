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
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceCalculator;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceInputs;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingMoney;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/** Sets or replaces the price and asks the customer to pay it. */
final class QuoteBooking
{
    private const QUOTABLE = ['pending_admin_review', 'quoted', 'pending_payment'];

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly BookingRepository $bookings,
        private readonly BookingMoney $money,
        private readonly BookingNotifier $notifier,
        private readonly PriceCalculator $calculator,
        private readonly TripTime $time,
        private readonly Registry $params
    ) {
    }

    /**
     * @param array<string, mixed> $priceInput
     * @param float $depositPercent Part of the price that is due before the booking is confirmed. Zero asks for the full price.
     * @return array<string, mixed>
     */
    public function execute(int $bookingId, array $priceInput, int $validHours, int $actorId, ?int $version = null, float $depositPercent = 0): array
    {
        $price = $this->calculator->calculate($priceInput);

        // Razorpay does not accept orders below one rupee.
        if ($price['totalMinor'] < 100) {
            throw new \DomainException('Enter a price above zero.');
        }

        if ($depositPercent < 0 || $depositPercent > 100) {
            throw new \DomainException('Enter a deposit between 0 and 100 percent.');
        }

        $booking = $this->bookings->transactional(function () use ($bookingId, $price, $validHours, $actorId, $version, $depositPercent): array {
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
            $snapshot = json_encode(['version' => 2, 'currency' => (string) $booking['currency'], 'depositPercent' => $depositPercent] + $price, JSON_THROW_ON_ERROR);
            $total = Money::toDecimal($price['totalMinor']);
            $deposit = Balance::depositFor($price['totalMinor'], $depositPercent);
            $this->bookings->closeQuotes($bookingId, 'superseded');
            $quote = (object) [
                'booking_id' => $bookingId,
                'public_token' => $this->uuid(),
                'customer_id' => $booking['customer_id'],
                'product_type' => $booking['product_type'],
                'pricing_snapshot' => $snapshot,
                'total_amount' => $total,
                'deposit_amount' => Money::toDecimal($deposit),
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
                'deposit_amount' => Money::toDecimal($deposit),
                'access_nonce' => $booking['access_nonce'] ?: BookingAccess::newNonce(),
            ];
            $fields = $this->money->sums($fields + $booking) + $fields;
            $reason = 'Quote sent: ' . Money::format($price['totalMinor'], (string) $booking['currency']) . ($deposit > 0 ? ', deposit ' . Money::format($deposit, (string) $booking['currency']) : '');

            if (Balance::of($fields + $booking)->kept() > 0 && Balance::of($fields + $booking)->dueToConfirm() === 0) {
                throw new \DomainException('The customer has already paid this much. Refund the difference first, then send the new price.');
            }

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

        $days = $this->time->days((string) $booking['departure_at'], $booking['return_at']);
        $tax = (float) $this->params->get('tax_percent', 0);

        if ((int) $booking['package_id'] > 0) {
            $package = $this->db->setQuery('SELECT base_price, booking_mode FROM ' . $this->db->quoteName('#__kaar_packages') . ' WHERE id = ' . (int) $booking['package_id'])->loadAssoc();

            return $package ? PriceInputs::fromPackage($package, (int) $booking['passengers'], $days, $tax) : PriceInputs::blank($days, $tax);
        }

        $plans = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kaar_price_plans') . ' WHERE state = 1 AND vehicle_type_id = ' . (int) $booking['vehicle_type_id'])->loadAssocList() ?: [];
        $plan = PriceInputs::choose($plans, (int) $booking['vehicle_type_id'], (string) $booking['service_type']);

        return $plan ? PriceInputs::fromPlan($plan, $days, (string) $booking['driver_mode']) : PriceInputs::blank($days, $tax);
    }

    /** @param array<string, mixed> $booking */
    public function suggestDeposit(array $booking): float
    {
        $saved = json_decode((string) ($booking['pricing_snapshot'] ?? ''), true);

        return (float) ($saved['depositPercent'] ?? $this->params->get('deposit_percent', 0));
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
