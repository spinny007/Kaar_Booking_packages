<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

/** Decides what a driver may do with an assigned trip. The office can still act on every trip. */
final class DriverTripPolicy
{
    public const START_HOURS_BEFORE = 6;

    public static function startableFrom(string $departureUtc): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($departureUtc, new \DateTimeZone('UTC')))->modify('-' . self::START_HOURS_BEFORE . ' hours');
    }

    /**
     * Why the driver cannot start this trip now, or an empty string.
     *
     * @param array<string, mixed> $trip status, departure_at, attention_code and resources_ready
     */
    public static function startProblem(array $trip, \DateTimeImmutable $now): string
    {
        return match (true) {
            $trip['status'] !== BookingStatus::Allocated->value => 'This trip cannot be started.',
            (string) $trip['attention_code'] !== '' => 'The office is checking this booking. Call the office before you start.',
            !(int) $trip['resources_ready'] => 'The vehicle or driver papers are not valid. Call the office before you start.',
            $now < self::startableFrom((string) $trip['departure_at']) => 'You can start this trip from ' . self::START_HOURS_BEFORE . ' hours before departure.',
            default => '',
        };
    }

    /**
     * @param array<string, mixed> $trip
     * @return string "start", "complete" or empty
     */
    public static function action(array $trip, \DateTimeImmutable $now): string
    {
        return $trip['status'] === BookingStatus::InProgress->value ? 'complete' : (self::startProblem($trip, $now) === '' ? 'start' : '');
    }
}
