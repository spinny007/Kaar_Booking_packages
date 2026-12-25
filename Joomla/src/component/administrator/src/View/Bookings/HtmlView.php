<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Bookings;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;

final class HtmlView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> */
    public array $items = [];
    /** @var list<array<string, mixed>> */
    public array $packages = [];
    /** @var list<array<string, mixed>> */
    public array $types = [];
    /** @var array<int, array<string, array<string, mixed>>> */
    public array $allocations = [];
    /** @var array<string, int> */
    public array $stats = [];
    /** @var array<string, string> */
    public array $filters = [];
    public TripTime $time;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();

        if (!$app->getIdentity()->authorise('core.manage', 'com_kaarbooking')) {
            throw new \RuntimeException('Not authorised', 403);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $this->time = $app->bootComponent('com_kaarbooking')->services()->time();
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
            $query->where('b.departure_at >= ' . $db->quote($this->time->parse($this->filters['from'])->format(TripTime::SQL)));
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->filters['to'])) {
            $query->where('b.departure_at < ' . $db->quote($this->time->parse($this->filters['to'])->modify('+1 day')->format(TripTime::SQL)));
        }

        // Bookings waiting for the operator come first, soonest departure at the top.
        $query->order("CASE WHEN b.attention_code IS NOT NULL OR b.status IN ('pending_admin_review','paid_pending_confirmation','confirmed') THEN 0 WHEN b.status IN ('quoted','pending_payment','allocated','in_progress') THEN 1 ELSE 2 END, b.departure_at");
        $this->items = $db->setQuery($query, 0, 500)->loadAssocList() ?: [];
        $this->packages = $db->setQuery('SELECT id,title FROM #__kaar_packages WHERE state=1 ORDER BY title')->loadAssocList() ?: [];
        $this->types = $db->setQuery('SELECT id,title FROM #__kaar_vehicle_types WHERE state=1 ORDER BY ordering,title')->loadAssocList() ?: [];

        $this->loadAllocations($db);
        $today = $this->time->local(gmdate(TripTime::SQL))->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'));
        $this->stats = [
            'total' => (int) $db->setQuery('SELECT COUNT(*) FROM #__kaar_bookings')->loadResult(),
            'awaiting_action' => (int) $db->setQuery("SELECT COUNT(*) FROM #__kaar_bookings WHERE status IN ('pending_admin_review','paid_pending_confirmation')")->loadResult(),
            'unassigned_confirmed' => (int) $db->setQuery("SELECT COUNT(*) FROM #__kaar_bookings b WHERE b.status='confirmed' AND NOT EXISTS (SELECT 1 FROM #__kaar_booking_resources br WHERE br.booking_id=b.id AND br.status='allocated')")->loadResult(),
            'today' => (int) $db->setQuery('SELECT COUNT(*) FROM #__kaar_bookings WHERE departure_at >= ' . $db->quote($today->format(TripTime::SQL)) . ' AND departure_at < ' . $db->quote($today->modify('+1 day')->format(TripTime::SQL)))->loadResult(),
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
