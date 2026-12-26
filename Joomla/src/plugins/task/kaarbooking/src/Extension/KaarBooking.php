<?php

declare(strict_types=1);

namespace KaarBooking\Plugin\Task\KaarBooking\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;
use KaarBooking\Component\KaarBooking\Administrator\Application\Compliance\ComplianceRecalculationService;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance\ComplianceEvaluator;

final class KaarBooking extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    private const TASKS_MAP = [
        'kaarbooking.compliance' => ['langConstPrefix' => 'PLG_TASK_KAARBOOKING_COMPLIANCE', 'method' => 'runCompliance', 'form' => ''],
        'kaarbooking.notifications' => ['langConstPrefix' => 'PLG_TASK_KAARBOOKING_NOTIFICATIONS', 'method' => 'runNotifications', 'form' => ''],
        'kaarbooking.cleanup' => ['langConstPrefix' => 'PLG_TASK_KAARBOOKING_CLEANUP', 'method' => 'runCleanup', 'form' => ''],
    ];

    public static function getSubscribedEvents(): array
    {
        return ['onTaskOptionsList' => 'advertiseRoutines', 'onExecuteTask' => 'standardRoutineHandler'];
    }

    private function runCompliance(ExecuteTaskEvent $event): int
    {
        try {
            $params = ComponentHelper::getParams('com_kaarbooking');
            $warningDays = max(0, min(365, (int) $params->get('compliance_warning_days', 30)));
            $offsets = array_values(array_unique(array_filter(
                array_map('intval', preg_split('/\s*,\s*/', (string) $params->get('compliance_reminder_offsets', '60,30,15,7,1')) ?: []),
                static fn (int $days): bool => $days >= 0 && $days <= 365
            )));
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            (new ComplianceRecalculationService($db, new ComplianceEvaluator()))->runAll(
                new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
                $warningDays,
                $offsets
            );

            return Status::OK;
        } catch (\Throwable $error) {
            Log::add('Kaar Booking compliance task failed: ' . $error->getMessage(), Log::ERROR, 'kaarbooking');

            return Status::KNOCKOUT;
        }
    }

    /** Sends compliance reminders and retries messages that could not be sent straight away. */
    private function runNotifications(ExecuteTaskEvent $event): int
    {
        try {
            $this->getApplication()->bootComponent('com_kaarbooking')->services()->notifier()->sendDue();

            return Status::OK;
        } catch (\Throwable $error) {
            Log::add('Kaar Booking message task failed: ' . $error->getMessage(), Log::ERROR, 'kaarbooking');

            return Status::KNOCKOUT;
        }
    }

    private function runCleanup(ExecuteTaskEvent $event): int
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $now = Factory::getDate()->toSql();
        $query = $db->getQuery(true)->update($db->quoteName('#__kaar_notifications'))
            ->set($db->quoteName('status') . '=' . $db->quote('failed'))
            ->where($db->quoteName('status') . '=' . $db->quote('queued'))
            ->where($db->quoteName('attempts') . ' >= 10')
            ->where($db->quoteName('available_at') . ' <= ' . $db->quote($now));
        $db->setQuery($query)->execute();

        // Where a driver has been is personal, so it is kept only as long as the option allows.
        $days = max(1, min(365, (int) ComponentHelper::getParams('com_kaarbooking')->get('api_location_retention_days', 30)));
        $db->setQuery('DELETE FROM #__kaar_driver_locations WHERE recorded_at < ' . $db->quote(Factory::getDate('-' . $days . ' days')->toSql()))->execute();
        $db->setQuery('DELETE FROM #__kaar_rate_limits WHERE expires_at < ' . $db->quote($now))->execute();

        return Status::OK;
    }
}
