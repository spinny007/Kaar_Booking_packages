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
            'SELECT b.id, b.reference, b.origin_text, b.destination_text, b.departure_at, b.return_at, b.status, b.payment_status, b.total_amount, b.currency, b.attention_code, '
            . $assigned('vehicle', '#__kaar_vehicles', "TRIM(CONCAT(r.make, ' ', r.model, ', ', r.registration_number))") . ', ' . $assigned('driver', '#__kaar_drivers', 'r.display_name')
            . ' FROM #__kaar_bookings AS b WHERE ' . $this->owned($userId)
            . ' ORDER BY ' . $closed . ', IF(' . $closed . ', NULL, b.departure_at), b.departure_at DESC, b.id DESC',
            $start,
            $limit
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