<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\Database\QueryInterface;

final class PackagesModel extends RecordListModel
{
    protected const FILTERS = ['mode' => 'a.booking_mode', 'state' => 'a.state'];
    protected const SEARCH = ['a.title'];
    protected const ORDER = 'a.ordering, a.title';

    protected function select(QueryInterface $query): void
    {
        $query->select(['a.*', 't.title AS type_title'])
            ->from('#__kaar_packages AS a')
            ->join('LEFT', '#__kaar_vehicle_types AS t ON t.id = a.vehicle_type_id');
        $this->withEditor($query);
    }
}
