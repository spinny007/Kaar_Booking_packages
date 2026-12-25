<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

/** Lays trips out by day for each vehicle or driver and finds the ones that overlap. */
final class Schedule
{
    /** Only trips in these states hold their vehicle and driver. AssignBooking uses the same rule. */
    private const HOLDING = ['confirmed', 'allocated', 'in_progress'];

    public function __construct(private readonly TripTime $time)
    {
    }

    /** A trip without a return time holds its vehicle for one day, as it does when a booking is assigned. */
    public static function endsAt(string $departureUtc, ?string $returnUtc): string
    {
        return $returnUtc ?: (new \DateTimeImmutable($departureUtc, new \DateTimeZone('UTC')))->modify('+1 day')->format(TripTime::SQL);
    }

    /**
     * @param list<array<string, mixed>> $trips Each has id, departure_at, return_at and status, for one vehicle or driver
     * @param \DateTimeImmutable $from First day, at midnight in business time
     * @return array{days: list<list<array{trip: array<string, mixed>, continues: bool}>>, conflicts: list<int>}
     */
    public function lay(array $trips, \DateTimeImmutable $from, int $dayCount): array
    {
        usort($trips, static fn (array $a, array $b): int => $a['departure_at'] <=> $b['departure_at']);
        $days = array_fill(0, $dayCount, []);

        foreach ($trips as $trip) {
            $start = $this->time->local((string) $trip['departure_at']);
            $end = $this->time->local(self::endsAt((string) $trip['departure_at'], $trip['return_at']));

            for ($index = 0; $index < $dayCount; $index++) {
                $day = $from->modify('+' . $index . ' days');

                if ($start < $day->modify('+1 day') && $end > $day) {
                    $days[$index][] = ['trip' => $trip, 'continues' => $start < $day];
                }
            }
        }

        return ['days' => $days, 'conflicts' => $this->conflicts($trips)];
    }

    /**
     * @param list<array<string, mixed>> $trips
     * @return list<int> Ids of trips that overlap another one
     */
    private function conflicts(array $trips): array
    {
        $trips = array_values(array_filter($trips, static fn (array $trip): bool => in_array($trip['status'], self::HOLDING, true)));
        $ids = [];

        foreach ($trips as $index => $trip) {
            $end = self::endsAt((string) $trip['departure_at'], $trip['return_at']);

            foreach (array_slice($trips, $index + 1) as $other) {
                if ($other['departure_at'] < $end) {
                    $ids[] = (int) $trip['id'];
                    $ids[] = (int) $other['id'];
                }
            }
        }

        return array_values(array_unique($ids));
    }
}