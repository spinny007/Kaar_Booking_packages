<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Payment;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** Works out what an invoice says. Tax is shown as one amount; how to split it is for the operator's accountant. */
final class Invoice
{
    /** Indian tax rules allow at most 16 characters. */
    private const NUMBER_LENGTH = 16;

    /** For example INV/26-27: numbers start again at 1 in every business year. */
    public static function series(string $prefix, \DateTimeImmutable $localDate, int $firstMonth): string
    {
        $year = (int) $localDate->format('Y') - ((int) $localDate->format('n') < $firstMonth ? 1 : 0);
        $prefix = strtoupper(trim($prefix));

        if (preg_match('/^[A-Z0-9-]{1,5}\z/', $prefix) !== 1) {
            throw new \DomainException('The invoice prefix must be 1 to 5 letters or digits. Change it in Options.');
        }

        return $prefix . '/' . ($firstMonth === 1 ? (string) $year : sprintf('%02d-%02d', $year % 100, ($year + 1) % 100));
    }

    public static function number(string $series, int $position): string
    {
        $number = $series . '/' . str_pad((string) $position, 4, '0', STR_PAD_LEFT);

        return strlen($number) <= self::NUMBER_LENGTH ? $number : throw new \DomainException('The invoice number is too long. Use a shorter prefix in Options.');
    }

    /**
     * @param array<string, mixed> $snapshot The price the customer agreed to
     * @return array{lines: list<array{code: string, title: string, amountMinor: int}>, taxPercent: float, taxableMinor: int, taxMinor: int, totalMinor: int}
     */
    public static function amounts(array $snapshot, int $totalMinor, int $reductionMinor): array
    {
        $version = (int) ($snapshot['version'] ?? 0);

        if ($version === 2) {
            $taxPercent = (float) ($snapshot['inputs']['taxPercent'] ?? 0);
            $taxable = (int) $snapshot['subtotalMinor'];
            $lines = array_values(array_filter($snapshot['lines'], static fn (array $line): bool => $line['code'] !== 'tax'));
            $lines = array_map(static fn (array $line): array => ['code' => (string) $line['code'], 'title' => '', 'amountMinor' => (int) $line['amountMinor']], $lines);
        } elseif ($version === 1 && isset($snapshot['lines'], $snapshot['subtotal'])) {
            $taxPercent = (float) $snapshot['taxPercent'];
            $taxable = Money::toMinor($snapshot['subtotal']);
            $lines = array_map(static fn (array $line): array => ['code' => 'package', 'title' => $line['title'] . ' × ' . $line['quantity'], 'amountMinor' => Money::toMinor($line['lineTotal'])], $snapshot['lines']);
        } else {
            throw new \DomainException('This booking has no price details, so an invoice cannot be made from it.');
        }

        if ($reductionMinor > 0) {
            // A reduction is money the customer got back, so it includes tax. Both parts go down together.
            $after = (int) round(($totalMinor - $reductionMinor) * 100 / (100 + $taxPercent));
            $lines[] = ['code' => 'price_reduction', 'title' => '', 'amountMinor' => $after - $taxable];
            $taxable = $after;
        }

        $total = $totalMinor - $reductionMinor;

        if ($total <= 0 || array_sum(array_column($lines, 'amountMinor')) !== $taxable || $taxable > $total) {
            throw new \DomainException('The price details do not add up to the price of this booking.');
        }

        return ['lines' => $lines, 'taxPercent' => $taxPercent, 'taxableMinor' => $taxable, 'taxMinor' => $total - $taxable, 'totalMinor' => $total];
    }
}
