<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing;

defined('_JEXEC') or die;

/** The single place where a trip price is calculated. All arithmetic uses integer minor units. */
final class PriceCalculator
{
    private const FIELDS = ['distanceKm', 'days', 'perKm', 'minKmPerDay', 'driverAllowance', 'baseFare', 'tolls', 'discount', 'taxPercent'];

    /**
     * @param array<string, mixed> $input
     *
     * @return array{inputs: array<string, float|int>, billableKm: float, lines: list<array{code: string, amountMinor: int}>, subtotalMinor: int, taxMinor: int, totalMinor: int}
     */
    public function calculate(array $input): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $raw = $input[$field] ?? 0;
            $value = $raw === '' || $raw === null ? 0.0 : (is_numeric($raw) ? (float) $raw : -1.0);

            if ($value < 0 || $value > 10000000) {
                throw new \DomainException('Price details must be positive numbers.');
            }

            $values[$field] = $value;
        }

        $values['days'] = max(1, (int) $values['days']);

        if ($values['taxPercent'] > 100) {
            throw new \DomainException('Tax cannot be more than 100 percent.');
        }

        $billableKm = $values['perKm'] > 0 ? max($values['distanceKm'], $values['minKmPerDay'] * $values['days']) : 0.0;
        $lines = [
            ['code' => 'base_fare', 'amountMinor' => Money::toMinor($values['baseFare'])],
            ['code' => 'distance', 'amountMinor' => (int) round($billableKm * Money::toMinor($values['perKm']))],
            ['code' => 'driver_allowance', 'amountMinor' => $values['days'] * Money::toMinor($values['driverAllowance'])],
            ['code' => 'tolls', 'amountMinor' => Money::toMinor($values['tolls'])],
            ['code' => 'discount', 'amountMinor' => -Money::toMinor($values['discount'])],
        ];
        $lines = array_values(array_filter($lines, static fn (array $line): bool => $line['amountMinor'] !== 0));
        $subtotal = array_sum(array_column($lines, 'amountMinor'));

        if ($subtotal < 0) {
            throw new \DomainException('The discount is larger than the price.');
        }

        $tax = (int) round($subtotal * $values['taxPercent'] / 100);

        if ($tax > 0) {
            $lines[] = ['code' => 'tax', 'amountMinor' => $tax];
        }

        return [
            'inputs' => $values,
            'billableKm' => $billableKm,
            'lines' => $lines,
            'subtotalMinor' => $subtotal,
            'taxMinor' => $tax,
            'totalMinor' => $subtotal + $tax,
        ];
    }
}
