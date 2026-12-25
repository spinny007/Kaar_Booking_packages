<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Bookings;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;

final class HtmlView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> */
    public array $items = [];
    /** @var list<array<string, mixed>> */
    public array $packages = [];
    /** @var list<array<string, mixed>> */
    public array $types = [];
    /** @var list<array<string, mixed>> */
    public array $vehicles = [];
    /** @var list<array<string, mixed>> */
    public array $drivers = [];
    /** @var array<int, array<string, array<string, mixed>>> */
    public array $allocations = [];
    /** @var array<string, int> */
    public array $stats = [];
    /** @var array<string, string> */
    public array $filters = [];

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();

        if (!$app->getIdentity()->authorise('core.manage', 'com_kaarbooking')) {
            throw new \RuntimeException('Not authorised', 403);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $this->filters = [
            'search' => trim((string) $app->input->getString('filter_search', '')),
            'status' => $app->input->getCmd('filter_status', ''),
            'payment' => $app->input->getCmd('filter_payment', ''),
            'source' => $app->input->getCmd('filter_source', ''),
            'product' => $app->input->getCmd('filter_product', ''),
            'service' => $app->input->getCmd('filter_service', ''),
            'vehicle_type' => (string) $app->input->getInt('filter_vehicle_type'),
            'assignment' => $app->input->getCmd('filter_assignment', ''),
            'from' => (string) $app->input->getString('filter_from', ''),
            'to' => (string) $app->input->getString('filter_to', ''),
        ];

        $query = $db->getQuery(true)->select('b.*')->from($db->quoteName('#__kaar_bookings', 'b'));

        if ($this->filters['search'] !== '') {
            $needle = $db->quote('%' . $this->filters['search'] . '%');
            $query->where('(b.reference LIKE ' . $needle . ' OR b.customer_name LIKE ' . $needle . ' OR b.customer_phone LIKE ' . $needle . ')');
        }

        $columnFilters = [
            'status' => 'status',
            'payment_status' => 'payment',
            'source' => 'source',
            'product_type' => 'product',
            'service_type' => 'service',
        ];

        foreach ($columnFilters as $column => $filter) {
            if ($this->filters[$filter] !== '') {
                $query->where('b.' . $db->quoteName($column) . ' = ' . $db->quote($this->filters[$filter]));
            }
        }

        if ((int) $this->filters['vehicle_type'] > 0) {
            $query->where('b.vehicle_type_id = ' . (int) $this->filters['vehicle_type']);
        }

        if ($this->filters['assignment'] === 'unassigned') {
            $query->where('NOT EXISTS (SELECT 1 FROM #__kaar_booking_resources br WHERE br.booking_id = b.id AND br.status = ' . $db->quote('allocated') . ')');
        } elseif ($this->filters['assignment'] === 'assigned') {
            $query->where('EXISTS (SELECT 1 FROM #__kaar_booking_resources br WHERE br.booking_id = b.id AND br.status = ' . $db->quote('allocated') . ')');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->filters['from'])) {
            $query->where('b.departure_at >= ' . $db->quote($this->filters['from'] . ' 00:00:00'));
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->filters['to'])) {
            $query->where('b.departure_at <= ' . $db->quote($this->filters['to'] . ' 23:59:59'));
        }

        $query->order('b.created DESC');
        $this->items = $db->setQuery($query, 0, 500)->loadAssocList() ?: [];
        $this->packages = $db->setQuery('SELECT id,title FROM #__kaar_packages WHERE state=1 ORDER BY title')->loadAssocList() ?: [];
        $this->types = $db->setQuery('SELECT id,title FROM #__kaar_vehicle_types WHERE state=1 ORDER BY ordering,title')->loadAssocList() ?: [];
        $this->vehicles = $db->setQuery(
            'SELECT v.id,v.registration_number,v.vehicle_type_id,v.compliance_status,v.operational_status,vt.title AS type_title '
            . 'FROM #__kaar_vehicles v INNER JOIN #__kaar_vehicle_types vt ON vt.id=v.vehicle_type_id '
            . 'WHERE v.state=1 ORDER BY v.registration_number'
        )->loadAssocList() ?: [];
        $this->drivers = $db->setQuery(
            'SELECT id,display_name,status,compliance_status FROM #__kaar_drivers ORDER BY display_name'
        )->loadAssocList() ?: [];

        $this->loadAllocations($db);
        $this->stats = [
            'total' => (int) $db->setQuery('SELECT COUNT(*) FROM #__kaar_bookings')->loadResult(),
            'awaiting_action' => (int) $db->setQuery("SELECT COUNT(*) FROM #__kaar_bookings WHERE status IN ('pending_admin_review','paid_pending_confirmation')")->loadResult(),
            'unassigned_confirmed' => (int) $db->setQuery("SELECT COUNT(*) FROM #__kaar_bookings b WHERE b.status='confirmed' AND NOT EXISTS (SELECT 1 FROM #__kaar_booking_resources br WHERE br.booking_id=b.id AND br.status='allocated')")->loadResult(),
            'today' => (int) $db->setQuery('SELECT COUNT(*) FROM #__kaar_bookings WHERE DATE(departure_at)=CURDATE()')->loadResult(),
        ];

        parent::display($tpl);
    }

    private function loadAllocations(DatabaseInterface $db): void
    {
        $bookingIds = array_map(static fn (array $item): int => (int) $item['id'], $this->items);

        if ($bookingIds === []) {
            return;
        }

        $query = $db->getQuery(true)
            ->select([
                'br.booking_id', 'br.resource_type', 'br.resource_id',
                "CASE WHEN br.resource_type='vehicle' THEN v.registration_number ELSE d.display_name END AS resource_label",
            ])
            ->from($db->quoteName('#__kaar_booking_resources', 'br'))
            ->join('LEFT', $db->quoteName('#__kaar_vehicles', 'v') . " ON br.resource_type='vehicle' AND v.id=br.resource_id")
            ->join('LEFT', $db->quoteName('#__kaar_drivers', 'd') . " ON br.resource_type='driver' AND d.id=br.resource_id")
            ->where('br.status = ' . $db->quote('allocated'))
            ->where('br.booking_id IN (' . implode(',', $bookingIds) . ')');

        foreach ($db->setQuery($query)->loadAssocList() ?: [] as $allocation) {
            $this->allocations[(int) $allocation['booking_id']][(string) $allocation['resource_type']] = $allocation;
        }
    }
}
