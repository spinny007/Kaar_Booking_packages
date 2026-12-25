<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Application\Compliance\ComplianceRecalculationService;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance\ComplianceEvaluator;

final class ComplianceController extends BaseController
{
    public function recalculate(): void
    {
        Session::checkToken('post') or jexit(Text::_('JINVALID_TOKEN'));
        $user = $this->app->getIdentity();

        if (!$user->authorise('kaarbooking.compliance.run', 'com_kaarbooking') && !$user->authorise('core.admin', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $params = ComponentHelper::getParams('com_kaarbooking');
        $warningDays = max(0, min(365, (int) $params->get('compliance_warning_days', 30)));
        $offsets = $this->parseOffsets((string) $params->get('compliance_reminder_offsets', '60,30,15,7,1'));
        $summary = (new ComplianceRecalculationService($db, new ComplianceEvaluator()))->runAll(
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            $warningDays,
            $offsets
        );
        $audit = (object) [
            'actor_id' => (int) $user->id,
            'action' => 'compliance.recalculated',
            'subject_type' => 'system',
            'subject_id' => null,
            'correlation_id' => bin2hex(random_bytes(12)),
            'ip_hash' => null,
            'metadata_json' => json_encode($summary, JSON_THROW_ON_ERROR),
            'created' => Factory::getDate()->toSql(),
        ];
        $db->insertObject('#__kaar_audit_log', $audit);

        $this->app->enqueueMessage(
            Text::sprintf('COM_KAARBOOKING_COMPLIANCE_RECALCULATED', $summary['driver'], $summary['vehicle'], $summary['blocked'], $summary['expiring'], $summary['reminders']),
            'success'
        );
        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=dashboard', false));
    }

    /** @return list<int> */
    private function parseOffsets(string $value): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', preg_split('/\s*,\s*/', trim($value)) ?: []),
            static fn (int $days): bool => $days >= 0 && $days <= 365
        )));
    }
}
