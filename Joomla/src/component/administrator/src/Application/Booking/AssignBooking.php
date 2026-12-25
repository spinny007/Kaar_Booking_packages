<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Booking;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Application\Compliance\ComplianceRecalculationService;
use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\AllocationPolicy;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/** Confirms a paid booking with a vehicle and driver, or changes them later. */
final class AssignBooking
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly BookingRepository $bookings,
        private readonly BookingNotifier $notifier,
        private readonly AllocationPolicy $policy,
        private readonly ComplianceRecalculationService $compliance
    ) {
    }

    /** @return array<string, mixed> */
    public function confirm(int $bookingId, int $vehicleId, ?int $driverId, int $actorId, ?int $version = null): array
    {
        $booking = $this->bookings->transactional(function () use ($bookingId, $vehicleId, $driverId, $actorId, $version): array {
            $booking = $this->bookings->lock($bookingId, $version);

            if ($booking['status'] === BookingStatus::PaidPendingConfirmation->value) {
                $booking = $this->bookings->transition($booking, BookingStatus::Confirmed, $actorId, 'Confirmed by operator');
            }

            if ($booking['status'] !== BookingStatus::Confirmed->value) {
                throw new \DomainException('Only a paid booking can be confirmed.');
            }

            $this->allocate($booking, $vehicleId, $driverId);
            $booking = $this->bookings->transition($booking, BookingStatus::Allocated, $actorId, 'Vehicle and driver assigned');
            $this->bookings->audit($bookingId, $actorId, 'booking.resources_allocated', ['vehicleId' => $vehicleId, 'driverId' => $driverId]);
            $this->notifier->queue($booking, 'booking.confirmed', 'customer');

            if ($driverId !== null) {
                $this->notifier->queue($booking, 'driver.assigned', 'driver', $driverId);
            }

            return $booking;
        });
        $this->notifier->sendFor($bookingId);

        return $booking;
    }

    /** @return array<string, mixed> */
    public function change(int $bookingId, int $vehicleId, ?int $driverId, string $reason, int $actorId, ?int $version = null): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new \DomainException('Enter the reason for the change.');
        }

        $booking = $this->bookings->transactional(function () use ($bookingId, $vehicleId, $driverId, $reason, $actorId, $version): array {
            $booking = $this->bookings->lock($bookingId, $version);

            if (!in_array($booking['status'], [BookingStatus::Allocated->value, BookingStatus::InProgress->value], true)) {
                throw new \DomainException('The vehicle and driver can only be changed after the booking is confirmed.');
            }

            $before = $this->bookings->resources($bookingId);
            $previousDriver = $before['driver'] ?? null;

            if (($before['vehicle'] ?? null) === $vehicleId && $previousDriver === $driverId) {
                throw new \DomainException('Choose a different vehicle or driver.');
            }

            $this->bookings->releaseResources($bookingId);
            $this->allocate($booking, $vehicleId, $driverId);
            $fields = $booking['attention_code'] === 'resource_non_compliant' ? ['attention_code' => null, 'attention_details' => null] : [];
            $booking = $this->bookings->update($booking, $fields, $actorId);
            $this->bookings->history($bookingId, (string) $booking['status'], (string) $booking['status'], $actorId, 'Vehicle or driver changed: ' . $reason);
            $this->bookings->audit($bookingId, $actorId, 'booking.resources_changed', ['from' => $before, 'vehicleId' => $vehicleId, 'driverId' => $driverId]);
            $this->notifier->queue($booking, 'booking.reassigned', 'customer');

            if ($previousDriver !== null && $previousDriver !== $driverId) {
                $this->notifier->queue($booking, 'driver.released', 'driver', $previousDriver);
            }

            if ($driverId !== null) {
                $this->notifier->queue($booking, 'driver.assigned', 'driver', $driverId);
            }

            return $booking;
        });
        $this->notifier->sendFor($bookingId);

        return $booking;
    }

    /**
     * Lists vehicles and drivers with the reason each unavailable one cannot be chosen.
     *
     * @param array<string, mixed> $booking
     * @return array{vehicles: list<array<string, mixed>>, drivers: list<array<string, mixed>>}
     */
    public function options(array $booking): array
    {
        $typeId = (int) $booking['vehicle_type_id'];
        $vehicles = $this->db->setQuery($this->vehicleSql() . ($typeId > 0 ? ' WHERE v.vehicle_type_id = ' . $typeId : '') . ' ORDER BY v.registration_number', 0, 200)->loadAssocList() ?: [];
        $drivers = $booking['driver_mode'] === 'self_drive' ? [] : ($this->db->setQuery($this->driverSql() . ' ORDER BY display_name', 0, 200)->loadAssocList() ?: []);

        foreach ($vehicles as &$vehicle) {
            $vehicle['blocked_reason'] = $this->reason(fn () => $this->assertVehicle($booking, $vehicle));
        }

        unset($vehicle);

        foreach ($drivers as &$driver) {
            $driver['blocked_reason'] = $this->reason(fn () => $this->assertDriver($booking, $driver));
        }

        unset($driver);
        $available = static fn (array $a, array $b): int => ($a['blocked_reason'] !== '') <=> ($b['blocked_reason'] !== '');
        usort($vehicles, $available);
        usort($drivers, $available);

        return ['vehicles' => $vehicles, 'drivers' => $drivers];
    }

    /** @param array<string, mixed> $booking */
    private function allocate(array $booking, int $vehicleId, ?int $driverId): void
    {
        // Locking the vehicle and driver rows makes two operators assigning the same one wait for each other.
        $vehicle = $this->db->setQuery($this->vehicleSql() . ' WHERE v.id = ' . $vehicleId . ' FOR UPDATE')->loadAssoc();
        $driver = $driverId === null ? null : $this->db->setQuery($this->driverSql() . ' WHERE id = ' . $driverId . ' FOR UPDATE')->loadAssoc();

        if (!$vehicle) {
            throw new \DomainException('Choose a vehicle.');
        }

        $this->assertVehicle($booking, $vehicle);
        $this->assertDriver($booking, $driver ?: null);

        foreach (array_filter(['vehicle' => $vehicleId, 'driver' => $driverId]) as $type => $id) {
            $row = (object) [
                'booking_id' => (int) $booking['id'], 'resource_type' => $type, 'resource_id' => $id,
                'status' => 'allocated', 'hold_expires_at' => null, 'created' => gmdate('Y-m-d H:i:s'),
            ];
            $this->db->insertObject('#__kaar_booking_resources', $row, 'id');
        }
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $vehicle
     */
    private function assertVehicle(array $booking, array $vehicle): void
    {
        $this->policy->assertVehicle($booking, $vehicle, $this->hasConflict($booking, 'vehicle', (int) $vehicle['id']));

        if (!$this->compliance->isCoveredThrough('vehicle', (int) $vehicle['id'], $this->endsAt($booking))) {
            throw new \DomainException('Vehicle documents expire before the trip ends.');
        }
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed>|null $driver
     */
    private function assertDriver(array $booking, ?array $driver): void
    {
        $this->policy->assertDriver($booking, $driver, $driver !== null && $this->hasConflict($booking, 'driver', (int) $driver['id']));

        if ($driver !== null && !$this->compliance->isCoveredThrough('driver', (int) $driver['id'], $this->endsAt($booking))) {
            throw new \DomainException('Driver documents expire before the trip ends.');
        }
    }

    private function reason(callable $check): string
    {
        try {
            $check();

            return '';
        } catch (\DomainException $error) {
            return $error->getMessage();
        }
    }

    private function vehicleSql(): string
    {
        return 'SELECT v.id, v.registration_number, v.make, v.model, v.vehicle_type_id, v.operational_status, v.compliance_status, v.state,'
            . ' vt.title AS type_title, vt.passenger_capacity, vt.with_driver, vt.self_drive'
            . ' FROM #__kaar_vehicles v INNER JOIN #__kaar_vehicle_types vt ON vt.id = v.vehicle_type_id';
    }

    private function driverSql(): string
    {
        return 'SELECT id, display_name, status, compliance_status FROM #__kaar_drivers';
    }

    /** @param array<string, mixed> $booking */
    private function endsAt(array $booking): \DateTimeImmutable
    {
        $utc = new \DateTimeZone('UTC');

        return $booking['return_at']
            ? new \DateTimeImmutable((string) $booking['return_at'], $utc)
            : (new \DateTimeImmutable((string) $booking['departure_at'], $utc))->modify('+1 day');
    }

    /** @param array<string, mixed> $booking */
    private function hasConflict(array $booking, string $type, int $resourceId): bool
    {
        $query = 'SELECT COUNT(*) FROM #__kaar_booking_resources br INNER JOIN #__kaar_bookings b ON b.id = br.booking_id'
            . ' WHERE br.resource_type = ' . $this->db->quote($type) . ' AND br.resource_id = ' . $resourceId
            . ' AND br.status = ' . $this->db->quote('allocated') . ' AND br.booking_id <> ' . (int) $booking['id']
            . " AND b.status IN ('confirmed', 'allocated', 'in_progress')"
            . ' AND b.departure_at < ' . $this->db->quote($this->endsAt($booking)->format('Y-m-d H:i:s'))
            . ' AND COALESCE(b.return_at, DATE_ADD(b.departure_at, INTERVAL 1 DAY)) > ' . $this->db->quote((string) $booking['departure_at']);

        return (int) $this->db->setQuery($query)->loadResult() > 0;
    }
}
