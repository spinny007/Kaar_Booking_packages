<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\Database\QueryInterface;

final class VehiclesModel extends RecordListModel
{
    protected const FILTERS = ['type' => 'a.vehicle_type_id', 'company' => 'a.company_id', 'status' => 'a.operational_status', 'papers' => 'a.compliance_status'];
    protected const SEARCH = ['a.registration_number', 'a.make', 'a.model'];
    protected const ORDER = 'a.registration_number';

    protected function select(QueryInterface $query): void
    {
        $query->select(['a.*', 't.title AS type_title', 'c.name AS company_name'])
            ->from('#__kaar_vehicles AS a')
            ->join('LEFT', '#__kaar_vehicle_types AS t ON t.id = a.vehicle_type_id')
            ->join('LEFT', '#__kaar_companies AS c ON c.id = a.company_id');
        $this->withEditor($query);
    }
}
