<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Fleet;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance\ComplianceEvaluator;

/** Lists what still stops each vehicle and driver from being assigned to a trip. Always runs five queries. */
final class FleetReadiness
{
    public function __construct(private readonly DatabaseInterface $db, private readonly ComplianceEvaluator $evaluator)
    {
    }

    /**
     * @return list<array{type: string, id: int, label: string, ready: bool, problems: list<array{code: string, paper: string, title: string}>}>
     *         Those with problems come first. "paper" is a document type code, or empty.
     */
    public function report(\DateTimeImmutable $today, int $warningDays): array
    {
        $required = $titles = $papers = $inspections = [];

        foreach ($this->db->setQuery("SELECT subject_type, code, title FROM #__kaar_document_types WHERE state = 1 AND required_for_compliance = 1 AND subject_type IN ('vehicle', 'driver') ORDER BY ordering")->loadAssocList() ?: [] as $type) {
            $required[$type['subject_type']][] = $type['code'];
            $titles[$type['subject_type']][$type['code']] = $type['title'];
        }

        foreach ($this->db->setQuery("SELECT subject_type, subject_id, document_type, status, expiry_date, deleted_at FROM #__kaar_documents WHERE deleted_at IS NULL AND subject_type IN ('vehicle', 'driver')")->loadAssocList() ?: [] as $paper) {
            $papers[$paper['subject_type']][(int) $paper['subject_id']][] = $paper;
        }

        foreach ($this->db->setQuery('SELECT vehicle_id, next_due_date FROM #__kaar_vehicle_inspections ORDER BY inspection_date, id')->loadAssocList() ?: [] as $inspection) {
            $inspections[(int) $inspection['vehicle_id']] = $inspection['next_due_date'];
        }

        $subjects = [
            'vehicle' => $this->db->setQuery('SELECT id, registration_number AS label, operational_status AS status FROM #__kaar_vehicles WHERE state = 1 ORDER BY registration_number')->loadAssocList() ?: [],
            'driver' => $this->db->setQuery("SELECT id, display_name AS label, status FROM #__kaar_drivers WHERE status <> 'inactive' ORDER BY display_name")->loadAssocList() ?: [],
        ];
        $rows = [];

        foreach ($subjects as $type => $items) {
            foreach ($items as $item) {
                $id = (int) $item['id'];
                $result = $this->evaluator->evaluate($required[$type] ?? [], $papers[$type][$id] ?? [], $today, $warningDays);
                $problems = [];

                foreach (['missing' => $result->missing, 'expired' => $result->expired, 'expiring' => $result->expiring] as $code => $list) {
                    foreach ($list as $paper) {
                        $problems[] = ['code' => 'paper_' . $code, 'paper' => $paper, 'title' => (string) ($titles[$type][$paper] ?? $paper)];
                    }
                }

                $blocked = $result->missing !== [] || $result->expired !== [];

                if ($item['status'] !== 'active') {
                    $problems[] = ['code' => $type . '_' . $item['status'], 'paper' => '', 'title' => ''];
                    $blocked = true;
                }

                if ($type === 'vehicle' && !empty($inspections[$id]) && $inspections[$id] < $today->format('Y-m-d')) {
                    $problems[] = ['code' => 'inspection_overdue', 'paper' => '', 'title' => ''];
                }

                $rows[] = ['type' => $type, 'id' => $id, 'label' => (string) $item['label'], 'ready' => !$blocked, 'problems' => $problems];
            }
        }

        // A stable sort keeps vehicles before drivers and both in name order.
        usort($rows, static fn (array $a, array $b): int => [$a['ready'], $a['problems'] === []] <=> [$b['ready'], $b['problems'] === []]);

        return $rows;
    }
}