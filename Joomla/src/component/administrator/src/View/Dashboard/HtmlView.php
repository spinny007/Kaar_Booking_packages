<?php
namespace KaarBooking\Component\KaarBooking\Administrator\View\Dashboard;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

final class HtmlView extends BaseHtmlView
{
    public array $metrics = [];
    public array $queue = [];
    public array $liveDrivers = [];
    public string $version = '';
    public bool $canInstallDemo = false;

    public function display($tpl = null): void
    {
        $user = Factory::getApplication()->getIdentity();
        if (!$user->authorise('core.manage', 'com_kaarbooking')) {
            throw new \RuntimeException('Not authorised', 403);
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $manifestJson=(string)$db->setQuery($db->getQuery(true)->select('manifest_cache')->from('#__extensions')->where("type='component'")->where("element='com_kaarbooking'"),0,1)->loadResult();$manifest=json_decode($manifestJson,true);$this->version=(string)($manifest['version']??'');
        $this->metrics = $this->loadMetrics($db);
        $this->canInstallDemo = $user->authorise('core.admin', 'com_kaarbooking') && $this->operationalTablesAreEmpty($db);
        $query = $db->getQuery(true)
            ->select(['id', 'reference', 'product_type', 'customer_name', 'departure_at', 'status', 'payment_status', 'total_amount', 'attention_code'])
            ->from($db->quoteName('#__kaar_bookings'))
            ->where('(' . $db->quoteName('status') . ' IN (' . implode(',', array_map([$db, 'quote'], ['pending_admin_review', 'paid_pending_confirmation'])) . ') OR ' . $db->quoteName('attention_code') . ' IS NOT NULL)')
            ->order($db->quoteName('created') . ' ASC');
        $this->queue = $db->setQuery($query, 0, 20)->loadAssocList() ?: [];
        $latest=$db->getQuery(true)->select('driver_id, MAX(id) location_id')->from('#__kaar_driver_locations')->group('driver_id');$query=$db->getQuery(true)->select(['d.display_name','l.latitude','l.longitude','l.recorded_at','r.dispatch_status','b.reference'])->from('#__kaar_drivers d')->join('LEFT','('.$latest.') x ON x.driver_id=d.id')->join('LEFT','#__kaar_driver_locations l ON l.id=x.location_id')->join('LEFT','#__kaar_rides r ON r.id=l.ride_id')->join('LEFT','#__kaar_bookings b ON b.id=r.booking_id')->where("d.online_state='online'")->order('l.recorded_at DESC');$this->liveDrivers=$db->setQuery($query,0,10)->loadAssocList()?:[];
        parent::display($tpl);
    }

    private function operationalTablesAreEmpty($db): bool
    {
        foreach (['#__kaar_companies', '#__kaar_vehicles', '#__kaar_drivers', '#__kaar_customers', '#__kaar_packages', '#__kaar_bookings'] as $table) {
            if ((int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table))->loadResult() > 0) {
                return false;
            }
        }

        return true;
    }

    private function loadMetrics($db): array
    {
        $metrics = [];
        foreach (['pending_admin_review', 'paid_pending_confirmation', 'confirmed', 'completed', 'cancelled'] as $status) {
            $query = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__kaar_bookings'))
                ->where($db->quoteName('status') . ' = ' . $db->quote($status));
            $metrics[$status] = (int) $db->setQuery($query)->loadResult();
        }
        $query = $db->getQuery(true)->select('COALESCE(SUM(' . $db->quoteName('total_amount') . '), 0)')
            ->from($db->quoteName('#__kaar_bookings'))->where($db->quoteName('payment_status') . ' = ' . $db->quote('paid'));
        $metrics['captured_value'] = (float) $db->setQuery($query)->loadResult();
        $metrics['vehicles']=(int)$db->setQuery('SELECT COUNT(*) FROM #__kaar_vehicles')->loadResult();$metrics['drivers_online']=(int)$db->setQuery("SELECT COUNT(*) FROM #__kaar_drivers WHERE online_state='online'")->loadResult();$metrics['packages']=(int)$db->setQuery('SELECT COUNT(*) FROM #__kaar_packages WHERE state=1')->loadResult();
        $metrics['compliance_blocked']=(int)$db->setQuery('SELECT (SELECT COUNT(*) FROM #__kaar_vehicles WHERE compliance_blocked=1) + (SELECT COUNT(*) FROM #__kaar_drivers WHERE compliance_blocked=1)')->loadResult();
        $metrics['documents_expiring']=(int)$db->setQuery("SELECT COUNT(*) FROM #__kaar_documents WHERE status='expiring' AND deleted_at IS NULL")->loadResult();
        $metrics['bookings_attention']=(int)$db->setQuery('SELECT COUNT(*) FROM #__kaar_bookings WHERE attention_code IS NOT NULL')->loadResult();
        return $metrics;
    }
}
