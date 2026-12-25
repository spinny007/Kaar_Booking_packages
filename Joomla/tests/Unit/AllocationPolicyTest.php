<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\AllocationPolicy;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/src/component/administrator/src/Domain/Booking/BookingStatus.php';
require_once dirname(__DIR__, 2) . '/src/component/administrator/src/Domain/Booking/AllocationPolicy.php';

final class AllocationPolicyTest extends TestCase
{
    private AllocationPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new AllocationPolicy();
    }

    public function testCompliantWithDriverAllocationPasses(): void
    {
        $this->policy->assertEligible(
            $this->booking(),
            $this->vehicle(),
            $this->driver(),
            false,
            false
        );

        self::addToAssertionCount(1);
    }

    public function testUnconfirmedBookingIsRejected(): void
    {
        $booking = $this->booking();
        $booking['status'] = 'paid_pending_confirmation';

        $this->expectExceptionMessage('Only a confirmed booking can be allocated.');
        $this->policy->assertEligible($booking, $this->vehicle(), $this->driver(), false, false);
    }

    public function testNonCompliantVehicleIsRejected(): void
    {
        $vehicle = $this->vehicle();
        $vehicle['compliance_status'] = 'expired';

        $this->expectExceptionMessage('vehicle is not compliant');
        $this->policy->assertEligible($this->booking(), $vehicle, $this->driver(), false, false);
    }

    public function testExpiringButCurrentlyValidResourcesPassPolicy(): void
    {
        $vehicle = $this->vehicle();
        $vehicle['compliance_status'] = 'expiring';
        $driver = $this->driver();
        $driver['compliance_status'] = 'expiring';

        $this->policy->assertEligible($this->booking(), $vehicle, $driver, false, false);
        self::addToAssertionCount(1);
    }

    public function testVehicleCapacityIsEnforced(): void
    {
        $booking = $this->booking();
        $booking['passengers'] = 7;

        $this->expectExceptionMessage('passenger capacity');
        $this->policy->assertEligible($booking, $this->vehicle(), $this->driver(), false, false);
    }

    public function testOverlappingVehicleIsRejected(): void
    {
        $this->expectExceptionMessage('overlapping allocation');
        $this->policy->assertEligible($this->booking(), $this->vehicle(), $this->driver(), true, false);
    }

    public function testWithDriverBookingRequiresCompliantDriver(): void
    {
        $this->expectExceptionMessage('compliant driver is required');
        $this->policy->assertEligible($this->booking(), $this->vehicle(), null, false, false);
    }

    public function testSelfDriveBookingPassesWithoutDriver(): void
    {
        $booking = $this->booking();
        $booking['driver_mode'] = 'self_drive';
        $vehicle = $this->vehicle();
        $vehicle['self_drive'] = 1;

        $this->policy->assertEligible($booking, $vehicle, null, false, false);
        self::addToAssertionCount(1);
    }

    public function testSelfDriveBookingRejectsDriverAllocation(): void
    {
        $booking = $this->booking();
        $booking['driver_mode'] = 'self_drive';
        $vehicle = $this->vehicle();
        $vehicle['self_drive'] = 1;

        $this->expectExceptionMessage('must not allocate a driver');
        $this->policy->assertEligible($booking, $vehicle, $this->driver(), false, false);
    }

    /** @return array<string, mixed> */
    private function booking(): array
    {
        return [
            'status' => 'confirmed',
            'vehicle_type_id' => 4,
            'passengers' => 4,
            'driver_mode' => 'with_driver',
        ];
    }

    /** @return array<string, mixed> */
    private function vehicle(): array
    {
        return [
            'state' => 1,
            'operational_status' => 'active',
            'compliance_status' => 'verified',
            'vehicle_type_id' => 4,
            'passenger_capacity' => 6,
            'with_driver' => 1,
            'self_drive' => 0,
        ];
    }

    /** @return array<string, mixed> */
    private function driver(): array
    {
        return ['status' => 'active', 'compliance_status' => 'verified'];
    }
}
