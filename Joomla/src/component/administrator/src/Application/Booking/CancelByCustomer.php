<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Booking;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/** An unpaid booking is cancelled at once. For a paid one the office decides, because a refund is involved. */
final class CancelByCustomer
{
    public const REQUESTED = 'cancel_requested';
    private const UNPAID = ['pending_admin_review', 'quoted', 'pending_payment'];
    private const PAID = ['paid_pending_confirmation', 'confirmed', 'allocated'];

    public function __construct(private readonly BookingRepository $bookings, private readonly BookingNotifier $notifier, private readonly ChangeBookingStatus $status)
    {
    }

    /**
     * What the customer can do now: "cancel", "request" or nothing.
     *
     * @param array<string, mixed> $booking
     */
    public static function option(array $booking, string $nowUtc): string
    {
        // A payment problem, or an earlier request, is for the office to settle first.
        if ($booking['departure_at'] <= $nowUtc || !in_array((string) $booking['attention_code'], ['', 'resource_non_compliant'], true)) {
            return '';
        }

        return match (true) {
            in_array($booking['status'], self::UNPAID, true) && in_array($booking['payment_status'], ['unpaid', 'refunded'], true) => 'cancel',
            in_array($booking['status'], [...self::UNPAID, ...self::PAID], true) => 'request',
            default => '',
        };
    }

    /**
     * The caller must have checked that the booking belongs to this customer.
     *
     * @param array<string, mixed> $booking
     * @return string "cancel" when the booking is cancelled, "request" when the office was asked
     */
    public function execute(array $booking, string $reason, int $actorId): string
    {
        $id = (int) $booking['id'];
        $reason = mb_substr(trim($reason), 0, 500);
        $option = self::option($booking, gmdate('Y-m-d H:i:s'));

        if ($option === '') {
            throw new \DomainException('This booking can no longer be cancelled here. Call us.');
        }

        if ($option === 'cancel') {
            $this->status->execute($id, BookingStatus::Cancelled, 'Cancelled by the customer' . ($reason !== '' ? ': ' . $reason : ''), $actorId, (int) $booking['version']);
            $this->notifier->queue($booking, 'booking.customer_cancelled', 'operator');
            $this->notifier->sendFor($id);

            return $option;
        }

        $this->bookings->transactional(function () use ($id, $booking, $reason, $actorId): void {
            $current = $this->bookings->lock($id, (int) $booking['version']);

            // A payment problem must stay visible to the office until someone has dealt with it.
            if ($current['attention_code'] && $current['attention_code'] !== 'resource_non_compliant') {
                throw new \DomainException('We are already checking this booking. Call us to cancel it.');
            }

            $updated = $this->bookings->update($current, [
                'attention_code' => self::REQUESTED,
                'attention_details' => 'The customer asks to cancel this paid booking' . ($reason !== '' ? ': ' . $reason : '.') . ' Cancel it, or agree something else with the customer and mark this as resolved.',
            ], $actorId);
            $this->bookings->history($id, (string) $current['status'], (string) $current['status'], $actorId, 'Customer asked to cancel' . ($reason !== '' ? ': ' . $reason : ''));
            $this->notifier->queue($updated, 'booking.cancel_requested', 'operator');
        });
        $this->notifier->sendFor($id);

        return $option;
    }
}