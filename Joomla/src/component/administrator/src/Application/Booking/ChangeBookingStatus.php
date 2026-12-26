<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Booking;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/** Starts, completes, rejects or cancels a booking. Quotes, payments and assignment have their own services. */
final class ChangeBookingStatus
{
    private const NEEDS_REASON = [BookingStatus::Rejected, BookingStatus::Cancelled, BookingStatus::NoShow];
    private const ALLOWED = [BookingStatus::InProgress, BookingStatus::Completed, ...self::NEEDS_REASON];

    public function __construct(private readonly BookingRepository $bookings, private readonly BookingNotifier $notifier)
    {
    }

    /** @return array<string, mixed> */
    public function execute(int $bookingId, BookingStatus $next, string $reason, int $actorId, ?int $version = null): array
    {
        $reason = trim($reason);
        $needsReason = in_array($next, self::NEEDS_REASON, true);

        if (!in_array($next, self::ALLOWED, true)) {
            throw new \DomainException('This status has its own action.');
        }

        if ($needsReason && $reason === '') {
            throw new \DomainException('Enter a reason.');
        }

        $booking = $this->bookings->transactional(function () use ($bookingId, $next, $reason, $needsReason, $actorId, $version): array {
            $booking = $this->bookings->lock($bookingId, $version);
            $driverId = $this->bookings->resources($bookingId)['driver'] ?? null;
            $ended = in_array($next, [BookingStatus::Rejected, BookingStatus::Cancelled], true);
            $fields = $ended && Balance::of($booking)->kept() > 0
                ? ['attention_code' => 'refund_due', 'attention_details' => 'The customer paid for a booking that will not run. Refund it under Payments. If you keep part of it, mark this as handled and say why.']
                : [];
            $booking = $this->bookings->transition($booking, $next, $actorId, $reason !== '' ? $reason : ($next === BookingStatus::InProgress ? 'Trip started' : 'Trip completed'), $fields);

            if ($needsReason) {
                $this->bookings->closeQuotes($bookingId, 'cancelled');
            }

            // Completed trips keep their vehicle and driver as a record; only live statuses block a new assignment.
            if ($ended) {
                $this->bookings->releaseResources($bookingId);
                $this->notifier->queue($booking, 'booking.cancelled', 'customer');

                if ($driverId !== null) {
                    $this->notifier->queue($booking, 'driver.released', 'driver', $driverId);
                }
            }

            return $booking;
        });
        $this->notifier->sendFor($bookingId);

        return $booking;
    }

    /** Clears a warning after an operator has dealt with it, keeping a record of what was done. */
    public function resolveAttention(int $bookingId, string $note, int $actorId): void
    {
        $note = trim($note);

        if ($note === '') {
            throw new \DomainException('Describe what was done.');
        }

        $this->bookings->transactional(function () use ($bookingId, $note, $actorId): void {
            $booking = $this->bookings->lock($bookingId);

            if (!$booking['attention_code'] || $booking['attention_code'] === 'resource_non_compliant') {
                throw new \DomainException('Change the vehicle or driver to clear this warning.');
            }

            $this->bookings->update($booking, ['attention_code' => null, 'attention_details' => null], $actorId);
            $this->bookings->history($bookingId, (string) $booking['status'], (string) $booking['status'], $actorId, 'Handled: ' . $note);
        });
    }
}
