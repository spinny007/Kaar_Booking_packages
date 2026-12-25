<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing;

defined('_JEXEC') or die;

/** Turns a price plan or a package into the values PriceCalculator needs. Quotes and website estimates share it. */
final class PriceInputs
{
    /** @return array<string, float|int> */
    public static function blank(int $days, float $taxPercent): array
    {
        return ['distanceKm' => 0, 'perKm' => 0, 'minKmPerDay' => 0, 'driverAllowance' => 0, 'baseFare' => 0, 'tolls' => 0, 'discount' => 0, 'days' => $days, 'taxPercent' => $taxPercent];
    }

    /**
     * @param array<string, mixed> $plan
     * @return array<string, float|int>
     */
    public static function fromPlan(array $plan, int $days, string $driverMode): array
    {
        return [
            'perKm' => (float) $plan['per_km'], 'minKmPerDay' => (float) $plan['min_km_per_day'], 'baseFare' => (float) $plan['base_fare'],
            'driverAllowance' => $driverMode === 'self_drive' ? 0 : (float) $plan['driver_allowance'],
        ] + self::blank($days, (float) $plan['tax_percent']);
    }

    /**
     * @param array<string, mixed> $package
     * @return array<string, float|int>
     */
    public static function fromPackage(array $package, int $passengers, int $days, float $taxPercent): array
    {
        return ['baseFare' => (float) $package['base_price'] * ($package['booking_mode'] === 'per_seat' ? $passengers : 1)] + self::blank($days, $taxPercent);
    }

    /**
     * The plan for this kind of trip wins over a plan for any trip; the newest wins within each.
     *
     * @param list<array<string, mixed>> $plans
     * @return array<string, mixed>|null
     */
    public static function choose(array $plans, int $vehicleTypeId, string $service): ?array
    {
        $plans = array_filter($plans, static fn (array $plan): bool => (int) $plan['vehicle_type_id'] === $vehicleTypeId && in_array($plan['service_type'], ['', $service], true));
        usort($plans, static fn (array $a, array $b): int => [$b['service_type'], (int) $b['id']] <=> [$a['service_type'], (int) $a['id']]);

        return $plans[0] ?? null;
    }
}