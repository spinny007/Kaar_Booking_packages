<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

/** The bookings that belong to one signed-in customer. */
final class CustomerBookings
{
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public function count(int $userId): int
    {
        return $userId < 1 ? 0 : (int) $this->db->setQuery('SELECT COUNT(*) FROM #__kaar_bookings AS b WHERE ' . $this->owned($userId))->loadResult();
    }

    /** @return list<array<string, mixed>> Trips still to come first, soonest at the top, then past ones */
    public function page(int $userId, int $start, int $limit): array
    {
        if ($userId < 1) {
            return [];
        }

        $assigned = static fn (string $type, string $table, string $label): string => "IF(b.status IN ('allocated', 'in_progress', 'completed'), (SELECT " . $label . ' FROM #__kaar_booking_resources AS br INNER JOIN ' . $table
            . " AS r ON r.id = br.resource_id WHERE br.booking_id = b.id AND br.resource_type = '" . $type . "' AND br.status = 'allocated' LIMIT 1), NULL) AS " . $type;
        $closed = "b.status IN ('completed', 'cancelled', 'rejected', 'no_show')";

        return $this->db->setQuery(
            'SELECT b.id, b.reference, b.origin_text, b.destination_text, b.departure_at, b.return_at, b.status, b.payment_status, b.total_amount, b.deposit_amount, b.amount_paid, b.amount_refunded, b.price_reduction, b.currency, b.attention_code, '
            . $assigned('vehicle', '#__kaar_vehicles', "TRIM(CONCAT(r.make, ' ', r.model, ', ', r.registration_number))") . ', ' . $assigned('driver', '#__kaar_drivers', 'r.display_name')
            . ' FROM #__kaar_bookings AS b WHERE ' . $this->owned($userId)
            . ' ORDER BY ' . $closed . ', IF(' . $closed . ', NULL, b.departure_at), b.departure_at DESC, b.id DESC',
            $start,
            $limit
        )->loadAssocList() ?: [];
    }

    /**
     * Newest request first. An id makes a safe place to continue from, because new bookings never move older ones.
     *
     * @param list<string> $statuses Empty for all
     * @return list<array<string, mixed>>
     */
    public function before(int $userId, array $statuses, ?int $beforeId, int $limit): array
    {
        if ($userId < 1) {
            return [];
        }

        return $this->db->setQuery(
            'SELECT b.* FROM #__kaar_bookings AS b WHERE ' . $this->owned($userId)
            . ($statuses ? ' AND b.status IN (' . implode(', ', array_map($this->db->quote(...), $statuses)) . ')' : '')
            . ($beforeId !== null ? ' AND b.id < ' . $beforeId : '') . ' ORDER BY b.id DESC',
            0,
            $limit
        )->loadAssocList() ?: [];
    }

    /**
     * The vehicle and driver, once the office has assigned them.
     *
     * @param array<string, mixed> $booking
     * @return array{vehicle: array<string, mixed>|null, driver: array<string, mixed>|null}
     */
    public function assignment(array $booking): array
    {
        $load = fn (string $type, string $table, string $columns): ?array => in_array($booking['status'], ['allocated', 'in_progress', 'completed'], true)
            ? ($this->db->setQuery(
                'SELECT ' . $columns . ' FROM ' . $table . ' AS r INNER JOIN #__kaar_booking_resources AS br ON br.resource_id = r.id WHERE br.booking_id = ' . (int) $booking['id']
                . " AND br.status = 'allocated' AND br.resource_type = '" . $type . "'"
            )->loadAssoc() ?: null)
            : null;

        return ['vehicle' => $load('vehicle', '#__kaar_vehicles', 'r.registration_number, r.make, r.model'), 'driver' => $load('driver', '#__kaar_drivers', 'r.display_name, r.phone')];
    }

    /** @return list<array<string, mixed>> Money received, online or recorded by the office */
    public function payments(int $bookingId): array
    {
        return $this->db->setQuery(
            "SELECT provider, provider_payment_id, amount, currency, verified_at FROM #__kaar_payments WHERE status IN ('captured', 'verified') AND booking_id = " . $bookingId . ' ORDER BY id'
        )->loadAssocList() ?: [];
    }

    /** @return list<array<string, mixed>> Money given back or on its way */
    public function refunds(int $bookingId): array
    {
        return $this->db->setQuery(
            "SELECT r.amount, r.currency, r.status, r.created FROM #__kaar_refunds r INNER JOIN #__kaar_payments p ON p.id = r.payment_id WHERE r.status IN ('pending', 'processed') AND p.booking_id = " . $bookingId . ' ORDER BY r.id'
        )->loadAssocList() ?: [];
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, string $reference): ?array
    {
        if ($userId < 1 || $reference === '') {
            return null;
        }

        return $this->db->setQuery('SELECT b.* FROM #__kaar_bookings AS b WHERE b.reference = ' . $this->db->quote($reference) . ' AND ' . $this->owned($userId))->loadAssoc() ?: null;
    }

    /** Phone bookings carry the operator who typed them as creator, so they never count as that person's own trip. */
    private function owned(int $userId): string
    {
        return '((b.created_by = ' . $userId . " AND b.source <> 'phone') OR b.customer_id = (SELECT c.id FROM #__kaar_customers AS c WHERE c.user_id = " . $userId . '))';
    }
}