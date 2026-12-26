<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Booking;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\DriverTripPolicy;

/** The scheduled trips of the driver who is signed in. */
final class DriverTrips
{
    private const LIMIT = 100;

    public function __construct(private readonly DatabaseInterface $db, private readonly ChangeBookingStatus $status)
    {
    }

    public function isDriver(int $userId): bool
    {
        return $userId > 0 && (int) $this->db->setQuery("SELECT COUNT(*) FROM #__kaar_drivers WHERE status = 'active' AND user_id = " . $userId)->loadResult() === 1;
    }

    /** @return list<array<string, mixed>> Assigned and running trips, soonest first */
    public function current(int $userId): array
    {
        return $this->load($userId, "b.status IN ('allocated', 'in_progress')");
    }

    /** @return array<string, mixed>|null Null when the trip does not exist or belongs to another driver */
    public function find(int $userId, string $reference): ?array
    {
        return $this->load($userId, "b.status IN ('allocated', 'in_progress', 'completed') AND b.reference = " . $this->db->quote($reference))[0] ?? null;
    }

    /**
     * Sending this again after it worked changes nothing.
     *
     * @param array<string, mixed> $trip A row from find()
     */
    public function start(array $trip, int $userId): void
    {
        if (in_array($trip['status'], ['in_progress', 'completed'], true)) {
            return;
        }

        $problem = DriverTripPolicy::startProblem($trip, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        if ($problem !== '') {
            throw new \DomainException($problem);
        }

        // The version stops this when the office changed the driver in the meantime.
        $this->status->execute((int) $trip['id'], BookingStatus::InProgress, 'Trip started by the driver', $userId, (int) $trip['version']);
    }

    /**
     * Sending this again after it worked changes nothing.
     *
     * @param array<string, mixed> $trip A row from find()
     */
    public function complete(array $trip, int $userId): void
    {
        if ($trip['status'] === 'completed') {
            return;
        }

        if ($trip['status'] !== 'in_progress') {
            throw new \DomainException('Start the trip before you complete it.');
        }

        $this->status->execute((int) $trip['id'], BookingStatus::Completed, 'Trip completed by the driver', $userId, (int) $trip['version']);
    }

    /** @return list<array<string, mixed>> */
    private function load(int $userId, string $condition): array
    {
        if ($userId < 1) {
            return [];
        }

        return $this->db->setQuery(
            'SELECT b.id, b.reference, b.status, b.version, b.attention_code, b.customer_name, b.customer_phone, b.origin_text, b.destination_text, b.stops_json,'
            . ' b.departure_at, b.return_at, b.passengers, v.registration_number, v.make, v.model,'
            . " (d.status = 'active' AND d.compliance_blocked = 0 AND COALESCE(v.compliance_blocked, 1) = 0 AND v.operational_status = 'active') AS resources_ready"
            . ' FROM #__kaar_drivers AS d'
            . " INNER JOIN #__kaar_booking_resources AS dr ON dr.resource_type = 'driver' AND dr.resource_id = d.id AND dr.status = 'allocated'"
            . ' INNER JOIN #__kaar_bookings AS b ON b.id = dr.booking_id'
            . " LEFT JOIN #__kaar_booking_resources AS vr ON vr.booking_id = b.id AND vr.resource_type = 'vehicle' AND vr.status = 'allocated'"
            . ' LEFT JOIN #__kaar_vehicles AS v ON v.id = vr.resource_id'
            . ' WHERE d.user_id = ' . $userId . ' AND ' . $condition . ' ORDER BY b.departure_at, b.id',
            0,
            self::LIMIT
        )->loadAssocList() ?: [];
    }
}
