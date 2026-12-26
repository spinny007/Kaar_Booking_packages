<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;

/** Every booking change goes through this class so status rules, version and history cannot be skipped. */
final class BookingRepository
{
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transactional(callable $work): mixed
    {
        $this->db->transactionStart();

        try {
            $result = $work();
            $this->db->transactionCommit();

            return $result;
        } catch (\Throwable $error) {
            $this->db->transactionRollback();

            throw $error;
        }
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kaar_bookings') . ' WHERE id = ' . $id)->loadAssoc() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findByReference(string $reference): ?array
    {
        if (preg_match('/^[A-Z0-9-]{8,64}$/', $reference) !== 1) {
            return null;
        }

        return $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kaar_bookings') . ' WHERE reference = ' . $this->db->quote($reference))->loadAssoc() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findByRequestKey(string $hash): ?array
    {
        return $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kaar_bookings') . ' WHERE request_key = ' . $this->db->quote($hash))->loadAssoc() ?: null;
    }

    /**
     * Must be called inside transactional().
     *
     * @return array<string, mixed>
     */
    public function lock(int $id, ?int $expectedVersion = null): array
    {
        $booking = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kaar_bookings') . ' WHERE id = ' . $id . ' FOR UPDATE')->loadAssoc();

        if (!$booking) {
            throw new \DomainException('Booking not found.');
        }

        if ($expectedVersion !== null && $expectedVersion !== (int) $booking['version']) {
            throw new \DomainException('Someone else changed this booking. Check the latest details and try again.');
        }

        return $booking;
    }

    /** @param array<string, mixed> $booking */
    public function insert(array $booking): array
    {
        $row = (object) $booking;
        $this->db->insertObject('#__kaar_bookings', $row, 'id');
        $this->history((int) $row->id, null, (string) $row->status, (int) $row->created_by, 'Created from ' . $row->source);

        return $this->find((int) $row->id) ?? throw new \RuntimeException('The booking could not be saved.');
    }

    /**
     * @param array<string, mixed> $booking A row returned by lock()
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function update(array $booking, array $fields, int $actorId): array
    {
        $fields['modified'] = gmdate('Y-m-d H:i:s');
        $fields['modified_by'] = $actorId;
        $fields['version'] = (int) $booking['version'] + 1;
        $row = (object) ($fields + ['id' => (int) $booking['id']]);
        $this->db->updateObject('#__kaar_bookings', $row, 'id', true);

        return array_merge($booking, $fields);
    }

    /**
     * @param array<string, mixed> $booking A row returned by lock()
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function transition(array $booking, BookingStatus $next, int $actorId, string $reason, array $fields = []): array
    {
        $current = BookingStatus::from((string) $booking['status']);

        if (!$current->canTransitionTo($next)) {
            throw new \DomainException('This action is not available while the booking is ' . str_replace('_', ' ', $current->value) . '.');
        }

        $updated = $this->update($booking, ['status' => $next->value] + $fields, $actorId);
        $this->history((int) $booking['id'], $current->value, $next->value, $actorId, $reason);

        return $updated;
    }

    public function history(int $bookingId, ?string $from, string $to, int $actorId, string $reason): void
    {
        $row = (object) [
            'booking_id' => $bookingId,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actorId,
            'reason' => mb_substr($reason, 0, 1000),
            'correlation_id' => bin2hex(random_bytes(12)),
            'created' => gmdate('Y-m-d H:i:s'),
        ];
        $this->db->insertObject('#__kaar_booking_history', $row);
    }

    /** @param array<string, mixed> $metadata Identifiers only, never personal data */
    public function audit(int $bookingId, int $actorId, string $action, array $metadata = []): void
    {
        $row = (object) [
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => 'booking',
            'subject_id' => $bookingId,
            'correlation_id' => bin2hex(random_bytes(12)),
            'ip_hash' => null,
            'metadata_json' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'created' => gmdate('Y-m-d H:i:s'),
        ];
        $this->db->insertObject('#__kaar_audit_log', $row);
    }

    /** @return array<string, int> Allocated resource ids keyed by vehicle and driver */
    public function resources(int $bookingId): array
    {
        $rows = $this->db->setQuery(
            'SELECT resource_type, resource_id FROM ' . $this->db->quoteName('#__kaar_booking_resources')
            . ' WHERE booking_id = ' . $bookingId . ' AND status = ' . $this->db->quote('allocated')
        )->loadAssocList() ?: [];

        return array_map('intval', array_column($rows, 'resource_id', 'resource_type'));
    }

    public function releaseResources(int $bookingId): void
    {
        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__kaar_booking_resources') . ' SET status = ' . $this->db->quote('released')
            . ' WHERE booking_id = ' . $bookingId . ' AND status = ' . $this->db->quote('allocated')
        )->execute();
    }

    /** @return array<string, mixed>|null The latest quote that was not superseded */
    public function activeQuote(int $bookingId): ?array
    {
        return $this->db->setQuery(
            'SELECT * FROM ' . $this->db->quoteName('#__kaar_quotes') . ' WHERE booking_id = ' . $bookingId
            . ' AND status = ' . $this->db->quote('active') . ' ORDER BY id DESC',
            0,
            1
        )->loadAssoc() ?: null;
    }

    public function closeQuotes(int $bookingId, string $status): void
    {
        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__kaar_quotes') . ' SET status = ' . $this->db->quote($status)
            . ' WHERE booking_id = ' . $bookingId . ' AND status = ' . $this->db->quote('active')
        )->execute();
    }
}
