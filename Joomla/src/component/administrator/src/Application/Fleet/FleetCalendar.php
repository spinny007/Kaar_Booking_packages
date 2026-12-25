<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Fleet;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\Schedule;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;

/** Reads one week of trips for the calendar. Always runs three queries. */
final class FleetCalendar
{
    public const DAYS = 7;
    /** The same limit as the choices on the booking screen. */
    public const LIMIT = 200;

    public function __construct(private readonly DatabaseInterface $db, private readonly Schedule $schedule)
    {
    }

    /**
     * @param \DateTimeImmutable $from First day, at midnight in business time
     * @return array{unassigned: array<string, mixed>, vehicle: list<array<string, mixed>>, driver: list<array<string, mixed>>, conflicts: int}
     */
    public function week(\DateTimeImmutable $from): array
    {
        $utc = static fn (\DateTimeImmutable $date): string => $date->setTimezone(new \DateTimeZone('UTC'))->format(TripTime::SQL);
        $resource = static fn (string $type): string => "(SELECT br.resource_id FROM #__kaar_booking_resources AS br WHERE br.booking_id = b.id AND br.resource_type = '" . $type . "' AND br.status = 'allocated' LIMIT 1) AS " . $type . '_id';
        $trips = $this->db->setQuery(
            'SELECT b.id, b.reference, b.customer_name, b.origin_text, b.destination_text, b.departure_at, b.return_at, b.status, b.driver_mode, ' . $resource('vehicle') . ', ' . $resource('driver')
            . " FROM #__kaar_bookings AS b WHERE b.status IN ('paid_pending_confirmation', 'confirmed', 'allocated', 'in_progress', 'completed')"
            . ' AND b.departure_at < ' . $this->db->quote($utc($from->modify('+' . self::DAYS . ' days')))
            . ' AND COALESCE(b.return_at, DATE_ADD(b.departure_at, INTERVAL 1 DAY)) > ' . $this->db->quote($utc($from))
        )->loadAssocList() ?: [];
        $grouped = ['vehicle' => [], 'driver' => []];
        $unassigned = [];

        foreach ($trips as $trip) {
            foreach (['vehicle', 'driver'] as $type) {
                if ($trip[$type . '_id'] !== null) {
                    $grouped[$type][(int) $trip[$type . '_id']][] = $trip;
                }
            }

            if ($trip['vehicle_id'] === null && $trip['status'] !== 'completed') {
                $unassigned[] = $trip;
            }
        }

        $subjects = [
            'vehicle' => "SELECT id, registration_number AS label, compliance_status, IF(state = 1, operational_status, 'not_in_use') AS status FROM #__kaar_vehicles WHERE state = 1",
            'driver' => "SELECT id, display_name AS label, compliance_status, status FROM #__kaar_drivers WHERE status = 'active'",
        ];
        $result = ['unassigned' => $this->schedule->lay($unassigned, $from, self::DAYS), 'vehicle' => [], 'driver' => [], 'conflicts' => 0];
        $conflicts = [];

        foreach ($subjects as $type => $sql) {
            // Somebody taken out of use still shows while a trip depends on them.
            $busy = array_keys($grouped[$type]);
            $items = $this->db->setQuery($sql . ($busy ? ' OR id IN (' . implode(',', $busy) . ')' : '') . ' ORDER BY label', 0, self::LIMIT)->loadAssocList() ?: [];

            foreach ($items as $item) {
                $row = $item + $this->schedule->lay($grouped[$type][(int) $item['id']] ?? [], $from, self::DAYS);
                $conflicts = [...$conflicts, ...$row['conflicts']];
                $result[$type][] = $row;
            }
        }

        $result['conflicts'] = count(array_unique($conflicts));

        return $result;
    }
}