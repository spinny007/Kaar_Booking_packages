<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\Database\QueryInterface;

final class PriceplansModel extends RecordListModel
{
    protected const FILTERS = ['type' => 'a.vehicle_type_id', 'state' => 'a.state'];
    protected const SEARCH = ['a.title', 't.title'];
    protected const ORDER = 't.ordering, t.title, a.service_type';

    protected function select(QueryInterface $query): void
    {
        $query->select(['a.*', 't.title AS type_title'])
            ->from('#__kaar_price_plans AS a')
            ->join('LEFT', '#__kaar_vehicle_types AS t ON t.id = a.vehicle_type_id');
        $this->withEditor($query);
    }
}
