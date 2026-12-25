<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Compliance;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance\ComplianceEvaluator;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance\ComplianceResult;

final class ComplianceRecalculationService
{
    private const SUBJECTS = [
        'driver' => ['table' => '#__kaar_drivers', 'label' => 'driver'],
        'vehicle' => ['table' => '#__kaar_vehicles', 'label' => 'vehicle'],
    ];

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly ComplianceEvaluator $evaluator
    ) {
    }

    /** @param list<int> $reminderOffsets */
    public function runAll(\DateTimeImmutable $now, int $warningDays, array $reminderOffsets): array
    {
        $today = $now->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0);
        $this->refreshDocumentStates($today, $warningDays);
        $summary = ['driver' => 0, 'vehicle' => 0, 'blocked' => 0, 'expiring' => 0, 'reminders' => 0];

        foreach (array_keys(self::SUBJECTS) as $subjectType) {
            $ids = $this->db->setQuery(
                $this->db->getQuery(true)->select('id')->from($this->db->quoteName(self::SUBJECTS[$subjectType]['table']))
            )->loadColumn() ?: [];

            foreach ($ids as $id) {
                $result = $this->recalculateSubject($subjectType, (int) $id, $today, $warningDays, 0);
                $summary[$subjectType]++;
                $summary['blocked'] += $result->isBlocked() ? 1 : 0;
                $summary['expiring'] += $result->status === 'expiring' ? 1 : 0;
            }
        }

        $summary['reminders'] = $this->queueReminders($today, $reminderOffsets);
        $this->refreshBookingAttention($now);

        return $summary;
    }

    public function recalculateSubject(
        string $subjectType,
        int $subjectId,
        \DateTimeImmutable $today,
        int $warningDays,
        int $actorId
    ): ComplianceResult {
        if (!isset(self::SUBJECTS[$subjectType]) || $subjectId < 1) {
            throw new \InvalidArgumentException('Unsupported compliance subject.');
        }

        $required = $this->db->setQuery(
            $this->db->getQuery(true)
                ->select('code')
                ->from($this->db->quoteName('#__kaar_document_types'))
                ->where('subject_type = ' . $this->db->quote($subjectType))
                ->where('required_for_compliance = 1')
                ->where('state = 1')
        )->loadColumn() ?: [];
        $documents = $this->db->setQuery(
            $this->db->getQuery(true)
                ->select(['document_type', 'status', 'expiry_date', 'deleted_at'])
                ->from($this->db->quoteName('#__kaar_documents'))
                ->where('subject_type = ' . $this->db->quote($subjectType))
                ->where('subject_id = ' . $subjectId)
        )->loadAssocList() ?: [];
        $result = $this->evaluator->evaluate($required, $documents, $today, $warningDays);
        $table = self::SUBJECTS[$subjectType]['table'];
        $current = $this->db->setQuery(
            $this->db->getQuery(true)
                ->select(['compliance_status', 'compliance_blocked'])
                ->from($this->db->quoteName($table))
                ->where('id = ' . $subjectId),
            0,
            1
        )->loadAssoc();

        if (!$current) {
            throw new \RuntimeException('Compliance subject was not found.');
        }

        $blocked = $result->isBlocked() ? 1 : 0;
        $changed = (string) $current['compliance_status'] !== $result->status || (int) $current['compliance_blocked'] !== $blocked;
        $nowSql = $today->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName($table))
            ->set('compliance_status = ' . $this->db->quote($result->status))
            ->set('compliance_blocked = ' . $blocked)
            ->set('modified = ' . $this->db->quote($nowSql))
            ->where('id = ' . $subjectId);
        $this->db->setQuery($query)->execute();

        if ($changed) {
            $event = (object) [
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'from_status' => (string) $current['compliance_status'],
                'to_status' => $result->status,
                'event_type' => $blocked ? 'automatic_block' : 'recalculated',
                'details_json' => json_encode([
                    'missing' => $result->missing,
                    'expired' => $result->expired,
                    'expiring' => $result->expiring,
                ], JSON_THROW_ON_ERROR),
                'actor_id' => $actorId,
                'created' => $nowSql,
            ];
            $this->db->insertObject('#__kaar_compliance_events', $event);
        }

        return $result;
    }

    public function isCoveredThrough(string $subjectType, int $subjectId, \DateTimeImmutable $through): bool
    {
        if (!isset(self::SUBJECTS[$subjectType]) || $subjectId < 1) {
            return false;
        }

        $required = $this->db->setQuery(
            $this->db->getQuery(true)->select('code')->from('#__kaar_document_types')
                ->where('subject_type = ' . $this->db->quote($subjectType))->where('required_for_compliance = 1')->where('state = 1')
        )->loadColumn() ?: [];
        $documents = $this->db->setQuery(
            $this->db->getQuery(true)->select(['document_type', 'status', 'expiry_date', 'deleted_at'])->from('#__kaar_documents')
                ->where('subject_type = ' . $this->db->quote($subjectType))->where('subject_id = ' . $subjectId)
        )->loadAssocList() ?: [];
        $result = $this->evaluator->evaluate($required, $documents, $through, 0);

        return in_array($result->status, ['verified', 'expiring'], true);
    }

    private function refreshDocumentStates(\DateTimeImmutable $today, int $warningDays): void
    {
        $todaySql = $today->format('Y-m-d');
        $warningSql = $today->modify('+' . max(0, $warningDays) . ' days')->format('Y-m-d');
        $expired = $this->db->getQuery(true)->update('#__kaar_documents')->set("status='expired'")
            ->where('deleted_at IS NULL')->where('expiry_date IS NOT NULL')->where('expiry_date < ' . $this->db->quote($todaySql))
            ->where("status IN ('verified','expiring')");
        $this->db->setQuery($expired)->execute();
        $expiring = $this->db->getQuery(true)->update('#__kaar_documents')->set("status='expiring'")
            ->where('deleted_at IS NULL')->where('expiry_date BETWEEN ' . $this->db->quote($todaySql) . ' AND ' . $this->db->quote($warningSql))
            ->where("status='verified'");
        $this->db->setQuery($expiring)->execute();
    }

    /** @param list<int> $offsets */
    private function queueReminders(\DateTimeImmutable $today, array $offsets): int
    {
        $offsets = array_values(array_unique(array_filter(array_map('intval', $offsets), static fn (int $days): bool => $days >= 0 && $days <= 365)));

        if ($offsets === []) {
            return 0;
        }

        $documents = $this->db->setQuery(
            $this->db->getQuery(true)
                ->select(['d.id', 'd.subject_type', 'd.subject_id', 'd.document_type', 'd.expiry_date', 'dr.user_id'])
                ->from($this->db->quoteName('#__kaar_documents', 'd'))
                ->join('LEFT', '#__kaar_drivers dr ON d.subject_type=' . $this->db->quote('driver') . ' AND dr.id=d.subject_id')
                ->where('d.deleted_at IS NULL')->where("d.status IN ('verified','expiring')")->where('d.expiry_date IS NOT NULL')
        )->loadAssocList() ?: [];
        $queued = 0;

        foreach ($documents as $document) {
            $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $document['expiry_date']);

            if (!$expiry) {
                continue;
            }

            $days = (int) $today->diff($expiry)->format('%r%a');

            if (!in_array($days, $offsets, true)) {
                continue;
            }

            $dedupe = hash('sha256', 'compliance:' . $document['id'] . ':' . $document['expiry_date'] . ':' . $days);
            $exists = (int) $this->db->setQuery(
                $this->db->getQuery(true)->select('COUNT(*)')->from('#__kaar_notifications')->where('dedupe_key=' . $this->db->quote($dedupe))
            )->loadResult();

            if ($exists > 0) {
                continue;
            }

            $notification = (object) [
                'user_id' => $document['user_id'] ? (int) $document['user_id'] : null,
                'channel' => 'email',
                'event_type' => 'compliance.expiry_reminder',
                'subject_type' => (string) $document['subject_type'],
                'subject_id' => (int) $document['subject_id'],
                'payload_json' => json_encode(['documentType' => $document['document_type'], 'expiresOn' => $document['expiry_date'], 'daysRemaining' => $days], JSON_THROW_ON_ERROR),
                'dedupe_key' => $dedupe,
                'status' => 'queued',
                'attempts' => 0,
                'available_at' => $today->format('Y-m-d H:i:s'),
                'sent_at' => null,
                'last_error' => null,
                'created' => $today->format('Y-m-d H:i:s'),
            ];
            $this->db->insertObject('#__kaar_notifications', $notification);
            $queued++;
        }

        return $queued;
    }

    private function refreshBookingAttention(\DateTimeImmutable $now): void
    {
        $nowSql = $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $blocked = "EXISTS (SELECT 1 FROM #__kaar_booking_resources br LEFT JOIN #__kaar_vehicles v ON br.resource_type='vehicle' AND v.id=br.resource_id LEFT JOIN #__kaar_drivers d ON br.resource_type='driver' AND d.id=br.resource_id WHERE br.booking_id=#__kaar_bookings.id AND br.status='allocated' AND ((br.resource_type='vehicle' AND v.compliance_blocked=1) OR (br.resource_type='driver' AND d.compliance_blocked=1)))";
        $flag = $this->db->getQuery(true)->update('#__kaar_bookings')
            ->set("attention_code='resource_non_compliant'")->set('attention_details=' . $this->db->quote('An allocated vehicle or driver requires compliance review. Reassign before dispatch.'))
            ->where("status IN ('confirmed','allocated')")->where("(attention_code IS NULL OR attention_code='resource_non_compliant')")->where('departure_at >= ' . $this->db->quote($nowSql))->where($blocked);
        $this->db->setQuery($flag)->execute();
        $clear = $this->db->getQuery(true)->update('#__kaar_bookings')->set('attention_code=NULL')->set('attention_details=NULL')
            ->where("attention_code='resource_non_compliant'")->where('NOT ' . $blocked);
        $this->db->setQuery($clear)->execute();
    }
}
