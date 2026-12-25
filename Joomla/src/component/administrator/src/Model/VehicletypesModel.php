<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\Database\QueryInterface;

final class VehicletypesModel extends RecordListModel
{
    protected const FILTERS = ['state' => 'a.state'];
    protected const SEARCH = ['a.title'];
    protected const ORDER = 'a.ordering, a.title';

    protected function select(QueryInterface $query): void
    {
        $query->select('a.*')->from('#__kaar_vehicle_types AS a');
        $this->withEditor($query);
    }
}
