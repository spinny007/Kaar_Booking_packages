<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Onboarding;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Readiness: which vehicles and drivers cannot be assigned yet, and what to do about each. */
final class HtmlView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> */
    public array $rows = [];
    public int $ready = 0;
    public bool $canVerify = false;
    public bool $canInspect = false;
    /** Fixed driver and vehicle pairs are only used by instant rides. */
    public bool $pairs = false;
    /** @var list<array<string, mixed>> */
    public array $pairList = [];

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $user = $app->getIdentity();

        if (!$user->authorise('core.manage', 'com_kaarbooking') && !$user->authorise('kaarbooking.assignment.manage', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $services = $app->bootComponent('com_kaarbooking')->services();
        $this->rows = $services->readiness()->report(new \DateTimeImmutable('today', new \DateTimeZone('UTC')), max(0, min(365, (int) $services->params()->get('compliance_warning_days', 30))));
        $this->ready = count(array_filter($this->rows, static fn (array $row): bool => $row['ready']));
        $this->canVerify = $user->authorise('kaarbooking.kyc.verify', 'com_kaarbooking');
        $this->canInspect = $user->authorise('kaarbooking.vehicle.inspect', 'com_kaarbooking');
        $this->pairs = (bool) $services->params()->get('api_realtime_enabled', 0)
            && ($user->authorise('kaarbooking.assignment.manage', 'com_kaarbooking') || $user->authorise('core.admin', 'com_kaarbooking'));

        if ($this->pairs) {
            $this->pairList = $services->db()->setQuery(
                "SELECT d.display_name, v.registration_number FROM #__kaar_driver_vehicle_assignments a INNER JOIN #__kaar_drivers d ON d.id = a.driver_id INNER JOIN #__kaar_vehicles v ON v.id = a.vehicle_id WHERE a.status = 'active' ORDER BY d.display_name"
            )->loadAssocList() ?: [];
        }

        ToolbarHelper::title(Text::_('COM_KAARBOOKING_TAB_READINESS'), 'list');
        parent::display($tpl);
    }

    /** @param array{code: string, paper: string, title: string} $problem */
    public function fixUrl(array $row, array $problem): string
    {
        return match (true) {
            $problem['paper'] !== '' => $this->canVerify ? 'view=kyc&layout=upload&subject=' . $row['type'] . '&subject_id=' . $row['id'] . '&document_type=' . $problem['paper'] : '',
            $row['type'] === 'driver' => 'view=drivers',
            default => $this->canInspect ? 'view=inspections&layout=record&vehicle_id=' . $row['id'] : '',
        };
    }
}