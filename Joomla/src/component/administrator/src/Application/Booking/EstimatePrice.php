<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Booking;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceCalculator;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceInputs;

/**
 * Prices shown on the website before a request is sent. They come from the same plans and calculator as the quote,
 * without the distance, which only the office can judge.
 */
final class EstimatePrice
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly PriceCalculator $calculator,
        private readonly TripTime $time,
        private readonly Registry $params
    ) {
    }

    /**
     * Each vehicle type with its lowest price for the trip. Price fields are null without a price plan.
     *
     * @param array<string, mixed> $trip service_type, departure_at, return_at and driver_mode as typed in the form
     * @return list<array{id: int, title: string, capacity: int, luggage: int, days: int, totalMinor: int|null, includedKm: float, perKmMinor: int, offered: bool}>
     */
    public function vehicles(array $trip): array
    {
        $types = $this->db->setQuery('SELECT id, title, passenger_capacity, luggage_capacity, with_driver, self_drive FROM #__kaar_vehicle_types WHERE state = 1 ORDER BY ordering, title')->loadAssocList() ?: [];
        $plans = $this->db->setQuery('SELECT * FROM #__kaar_price_plans WHERE state = 1')->loadAssocList() ?: [];
        $service = (string) ($trip['service_type'] ?? '');
        $mode = ($trip['driver_mode'] ?? '') === 'self_drive' ? 'self_drive' : 'with_driver';
        $days = $this->days((string) ($trip['departure_at'] ?? ''), $service === 'outstation_round_trip' ? (string) ($trip['return_at'] ?? '') : '');
        $result = [];

        foreach ($types as $type) {
            $plan = PriceInputs::choose($plans, (int) $type['id'], $service);
            $price = $plan ? $this->calculator->calculate(PriceInputs::fromPlan($plan, $days, $mode)) : null;
            $result[] = [
                'id' => (int) $type['id'], 'title' => (string) $type['title'], 'capacity' => (int) $type['passenger_capacity'], 'luggage' => (int) $type['luggage_capacity'],
                'days' => $days, 'totalMinor' => $price['totalMinor'] ?? null, 'includedKm' => $price['billableKm'] ?? 0.0,
                'perKmMinor' => $plan ? (int) round(Money::toMinor((string) $plan['per_km']) * (100 + (float) $plan['tax_percent']) / 100) : 0,
                'offered' => (int) $type[$mode] === 1,
            ];
        }

        return $result;
    }

    /** @param array<string, mixed> $package A row with base_price and booking_mode */
    public function package(array $package, int $passengers): int
    {
        $inputs = PriceInputs::fromPackage($package, max(1, min(100, $passengers)), 1, (float) $this->params->get('tax_percent', 0));

        return $this->calculator->calculate($inputs)['totalMinor'];
    }

    /** @return array<string, mixed>|null A package that can be booked now */
    public function publishedPackage(int $id): ?array
    {
        $now = $this->db->quote(gmdate(TripTime::SQL));

        return $this->db->setQuery(
            'SELECT id, title, base_price, booking_mode, currency, capacity FROM #__kaar_packages WHERE state = 1 AND id = ' . $id
            . ' AND (sale_start IS NULL OR sale_start <= ' . $now . ') AND (sale_end IS NULL OR sale_end >= ' . $now . ')'
        )->loadAssoc() ?: null;
    }

    /** Unfinished or impossible dates count as one day; the form explains them when it is sent. */
    private function days(string $departure, string $return): int
    {
        try {
            $from = $this->time->parse($departure);
            $to = $this->time->parse($return);

            return $to > $from && $to < $from->modify('+90 days') ? $this->time->days($from->format(TripTime::SQL), $to->format(TripTime::SQL)) : 1;
        } catch (\DomainException) {
            return 1;
        }
    }
}