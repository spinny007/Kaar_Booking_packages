<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\QueryInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingQueue;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;

final class BookingsModel extends RecordListModel
{
    protected const FILTERS = [
        'status' => 'a.status', 'payment' => 'a.payment_status', 'source' => 'a.source', 'service' => 'a.service_type', 'vehicle_type' => 'a.vehicle_type_id',
    ];
    protected const SEARCH = ['a.reference', 'a.customer_name', 'a.customer_phone', 'a.customer_email'];

    public function __construct($config = [], $factory = null)
    {
        $config['filter_fields'] = [...array_keys(self::FILTERS), 'assignment', 'from', 'to'];
        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = null, $direction = null): void
    {
        $queue = $this->getUserStateFromRequest($this->context . '.queue', 'queue', BookingQueue::Action->value, 'cmd');
        parent::populateState($ordering, $direction);

        // Someone who searches or filters by status wants the booking wherever it is.
        $everywhere = trim((string) $this->state->get('filter.search', '')) !== '' || (string) $this->state->get('filter.status', '') !== '';
        $this->setState('queue', ($everywhere ? null : BookingQueue::tryFrom((string) $queue)) ?? BookingQueue::All);
    }

    protected function getStoreId($id = ''): string
    {
        return parent::getStoreId($id . ':' . $this->getState('queue')?->value);
    }

    protected function select(QueryInterface $query): void
    {
        $assigned = static fn (string $type, string $table, string $column): string => '(SELECT r.' . $column . ' FROM #__kaar_booking_resources AS br INNER JOIN ' . $table . ' AS r ON r.id = br.resource_id'
            . " WHERE br.booking_id = a.id AND br.resource_type = '" . $type . "' AND br.status = 'allocated' LIMIT 1) AS " . $type;
        $query->select([
            'a.id', 'a.reference', 'a.source', 'a.service_type', 'a.customer_name', 'a.customer_phone', 'a.origin_text', 'a.destination_text', 'a.departure_at',
            'a.driver_mode', 'a.status', 'a.payment_status', 'a.total_amount', 'a.currency', 'a.attention_code',
            $assigned('vehicle', '#__kaar_vehicles', 'registration_number'), $assigned('driver', '#__kaar_drivers', 'display_name'),
        ])->from('#__kaar_bookings AS a');
    }

    protected function getListQuery(): QueryInterface
    {
        $db = $this->getDatabase();
        $time = $this->time();
        $query = parent::getListQuery();
        $queue = $this->getState('queue');

        if ($queue !== BookingQueue::All) {
            $query->where($queue->condition('a'));
        }

        // A link from the customer screen, for example customer:12.
        if (preg_match('/^customer:(\d+)$/', $this->filter('search'), $match)) {
            $query->clear('where')->where('a.customer_id = ' . (int) $match[1]);
        }

        if (in_array($this->filter('assignment'), ['assigned', 'unassigned'], true)) {
            $query->where(($this->filter('assignment') === 'unassigned' ? 'NOT ' : '') . "EXISTS (SELECT 1 FROM #__kaar_booking_resources AS ar WHERE ar.booking_id = a.id AND ar.status = 'allocated')");
        }

        foreach (['from' => ['>=', '+0 day'], 'to' => ['<', '+1 day']] as $name => [$operator, $shift]) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->filter($name))) {
                $day = $time->local($time->parse($this->filter($name))->format(TripTime::SQL))->modify($shift)->setTimezone(new \DateTimeZone('UTC'));
                $query->where('a.departure_at ' . $operator . ' ' . $db->quote($day->format(TripTime::SQL)));
            }
        }

        // Closed bookings read best newest first; everything else is worked through by departure.
        return $query->clear('order')->order($queue === BookingQueue::All ? 'a.departure_at DESC, a.id DESC' : 'a.departure_at, a.id');
    }

    /** @return array<string, int> Number of bookings in each queue */
    public function getQueueCounts(): array
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)->from('#__kaar_bookings AS a')->select('COUNT(*) AS ' . $db->quoteName(BookingQueue::All->value));

        foreach (BookingQueue::cases() as $queue) {
            if ($queue !== BookingQueue::All) {
                $query->select('COALESCE(SUM(' . $queue->condition('a') . '), 0) AS ' . $db->quoteName($queue->value));
            }
        }

        return array_map('intval', $db->setQuery($query)->loadAssoc() ?: []);
    }

    /** @return array{blocked: int, expiring: int} Vehicles and drivers in use that need new papers */
    public function getPaperWarnings(): array
    {
        $count = static fn (string $status): string => "(SELECT COUNT(*) FROM #__kaar_vehicles WHERE state = 1 AND compliance_status = '{$status}')"
            . " + (SELECT COUNT(*) FROM #__kaar_drivers WHERE status = 'active' AND compliance_status = '{$status}')";

        return array_map('intval', $this->getDatabase()->setQuery('SELECT ' . $count('non_compliant') . ' AS blocked, ' . $count('expiring') . ' AS expiring')->loadAssoc());
    }

    /** Demo data is only offered while nothing real has been entered. */
    public function isNewSite(): bool
    {
        $tables = ['companies', 'vehicles', 'drivers', 'customers', 'packages', 'bookings'];

        return !(int) $this->getDatabase()->setQuery('SELECT ' . implode(' OR ', array_map(static fn (string $table): string => 'EXISTS (SELECT 1 FROM #__kaar_' . $table . ')', $tables)))->loadResult();
    }

    private function time(): TripTime
    {
        return Factory::getApplication()->bootComponent('com_kaarbooking')->services()->time();
    }
}