<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceCalculator;
use PHPUnit\Framework\TestCase;

final class PriceCalculatorTest extends TestCase
{
    public function testMoneyConvertsAndFormats(): void
    {
        self::assertSame(1999, Money::toMinor('19.99'));
        self::assertSame('-0.05', Money::toDecimal(-5));
        self::assertSame('₹999.00', Money::format(99900));
        self::assertSame('₹12,34,567.50', Money::format(123456750));
        self::assertSame('USD 1,234.00', Money::format(123400, 'USD'));
    }

    public function testMinimumDistanceAllowanceDiscountAndTax(): void
    {
        $price = (new PriceCalculator())->calculate([
            'distanceKm' => 180, 'days' => 2, 'perKm' => 14, 'minKmPerDay' => 250, 'driverAllowance' => 400, 'tolls' => 350, 'discount' => 150, 'taxPercent' => 5,
        ]);

        self::assertSame(500.0, $price['billableKm']);
        self::assertSame(800000, $price['subtotalMinor']);
        self::assertSame(40000, $price['taxMinor']);
        self::assertSame(840000, $price['totalMinor']);
        self::assertSame(['distance', 'driver_allowance', 'tolls', 'discount', 'tax'], array_column($price['lines'], 'code'));
        self::assertSame($price['totalMinor'], array_sum(array_column($price['lines'], 'amountMinor')));
    }

    /** @param array<string, mixed> $input */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function testRejectsInvalidInput(array $input): void
    {
        $this->expectException(\DomainException::class);
        (new PriceCalculator())->calculate($input);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalid(): array
    {
        return [
            'negative' => [['baseFare' => -1]],
            'text' => [['perKm' => 'abc']],
            'discount above price' => [['baseFare' => 100, 'discount' => 101]],
            'tax above 100' => [['baseFare' => 100, 'taxPercent' => 101]],
        ];
    }
}
