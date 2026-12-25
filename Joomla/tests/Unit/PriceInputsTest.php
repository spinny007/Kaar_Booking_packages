<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceCalculator;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceInputs;
use PHPUnit\Framework\TestCase;

final class PriceInputsTest extends TestCase
{
    private const PLAN = ['id' => 1, 'vehicle_type_id' => 3, 'service_type' => '', 'per_km' => '20.00', 'min_km_per_day' => '250.00', 'driver_allowance' => '500.00', 'base_fare' => '0.00', 'tax_percent' => '5.00'];

    public function testThePlanForThisTripWinsThenTheNewest(): void
    {
        $plans = [self::PLAN, ['id' => 2, 'service_type' => 'airport'] + self::PLAN, ['id' => 4] + self::PLAN, ['id' => 9, 'vehicle_type_id' => 8] + self::PLAN];

        self::assertSame(2, PriceInputs::choose($plans, 3, 'airport')['id']);
        self::assertSame(4, PriceInputs::choose($plans, 3, 'hourly')['id']);
        self::assertNull(PriceInputs::choose($plans, 5, 'hourly'));
    }

    public function testSelfDriveHasNoDriverAllowance(): void
    {
        $total = static fn (string $mode): int => (new PriceCalculator())->calculate(PriceInputs::fromPlan(self::PLAN, 2, $mode))['totalMinor'];

        self::assertSame(1155000, $total('with_driver'));
        self::assertSame(1050000, $total('self_drive'));
    }

    public function testOnlyPerSeatPackagesCountPeople(): void
    {
        $total = static fn (string $mode): int => (new PriceCalculator())->calculate(PriceInputs::fromPackage(['base_price' => '4500.00', 'booking_mode' => $mode], 3, 1, 5.0))['totalMinor'];

        self::assertSame(1417500, $total('per_seat'));
        self::assertSame(472500, $total('whole_vehicle'));
    }
}
