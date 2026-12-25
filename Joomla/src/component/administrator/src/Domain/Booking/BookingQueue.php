<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

/** Groups bookings by who has to act next. */
enum BookingQueue: string
{
    case Action = 'action';
    case Waiting = 'waiting';
    case Ready = 'ready';
    case All = 'all';

    /** @return list<BookingStatus> */
    public function statuses(): array
    {
        return match ($this) {
            self::Action => [BookingStatus::PendingAdminReview, BookingStatus::Quoted, BookingStatus::PaidPendingConfirmation, BookingStatus::Confirmed],
            self::Waiting => [BookingStatus::PendingPayment],
            self::Ready => [BookingStatus::Allocated, BookingStatus::InProgress],
            self::All => BookingStatus::cases(),
        };
    }

    /** SQL condition for one table alias. A booking with a warning always needs the office, whatever its status. */
    public function condition(string $alias): string
    {
        $statuses = $alias . ".status IN ('" . implode("', '", array_map(static fn (BookingStatus $status): string => $status->value, $this->statuses())) . "')";

        return $this === self::Action
            ? '(' . $alias . '.attention_code IS NOT NULL OR ' . $statuses . ')'
            : '(' . $alias . '.attention_code IS NULL AND ' . $statuses . ')';
    }
}