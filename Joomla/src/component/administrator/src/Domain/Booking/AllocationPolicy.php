<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

final class AllocationPolicy
{
    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $vehicle
     * @param array<string, mixed>|null $driver
     */
    public function assertEligible(
        array $booking,
        array $vehicle,
        ?array $driver,
        bool $vehicleHasConflict,
        bool $driverHasConflict
    ): void {
        if (($booking['status'] ?? '') !== BookingStatus::Confirmed->value) {
            throw new \DomainException('Only a confirmed booking can be allocated.');
        }

        $this->assertVehicle($booking, $vehicle, $vehicleHasConflict);
        $this->assertDriver($booking, $driver, $driverHasConflict);
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $vehicle
     */
    public function assertVehicle(array $booking, array $vehicle, bool $hasConflict): void
    {
        if ((int) ($vehicle['state'] ?? 0) !== 1 || ($vehicle['operational_status'] ?? '') !== 'active') {
            throw new \DomainException('The selected vehicle is not operational.');
        }

        if (!in_array((string) ($vehicle['compliance_status'] ?? ''), ['verified', 'expiring'], true)) {
            throw new \DomainException('The selected vehicle is not compliant.');
        }

        $requestedType = (int) ($booking['vehicle_type_id'] ?? 0);

        if ($requestedType > 0 && $requestedType !== (int) ($vehicle['vehicle_type_id'] ?? 0)) {
            throw new \DomainException('The selected vehicle does not match the requested vehicle type.');
        }

        if ((int) ($vehicle['passenger_capacity'] ?? 0) < max(1, (int) ($booking['passengers'] ?? 1))) {
            throw new \DomainException('The selected vehicle does not have enough passenger capacity.');
        }

        if ($hasConflict) {
            throw new \DomainException('The selected vehicle already has an overlapping allocation.');
        }

        if ($this->isSelfDrive($booking)) {
            if ((int) ($vehicle['self_drive'] ?? 0) !== 1) {
                throw new \DomainException('The selected vehicle is not enabled for self-drive bookings.');
            }
        } elseif ((int) ($vehicle['with_driver'] ?? 0) !== 1) {
            throw new \DomainException('The selected vehicle is not enabled for with-driver bookings.');
        }
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed>|null $driver
     */
    public function assertDriver(array $booking, ?array $driver, bool $hasConflict): void
    {
        if ($this->isSelfDrive($booking)) {
            if ($driver !== null) {
                throw new \DomainException('A self-drive booking must not allocate a driver.');
            }

            return;
        }

        if ($driver === null) {
            throw new \DomainException('A compliant driver is required for this booking.');
        }

        if (($driver['status'] ?? '') !== 'active' || !in_array((string) ($driver['compliance_status'] ?? ''), ['verified', 'expiring'], true)) {
            throw new \DomainException('The selected driver is not active and compliant.');
        }

        if ($hasConflict) {
            throw new \DomainException('The selected driver already has an overlapping allocation.');
        }
    }

    /** @param array<string, mixed> $booking */
    private function isSelfDrive(array $booking): bool
    {
        return (string) ($booking['driver_mode'] ?? 'with_driver') === 'self_drive';
    }
}
