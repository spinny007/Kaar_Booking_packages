<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\Database\QueryInterface;

final class InspectionsModel extends RecordListModel
{
    protected const FILTERS = ['result' => 'a.result', 'type' => 'v.vehicle_type_id', 'company' => 'v.company_id'];
    protected const SEARCH = ['v.registration_number', 'v.make', 'v.model', 'd.display_name'];
    protected const ORDER = 'a.inspection_date DESC, a.id DESC';

    protected function select(QueryInterface $query): void
    {
        $query->select(['a.*', 'v.registration_number', 'v.make', 'v.model', 'd.display_name AS driver_name', 'u.name AS inspector_name'])
            ->from('#__kaar_vehicle_inspections AS a')
            ->join('INNER', '#__kaar_vehicles AS v ON v.id = a.vehicle_id')
            ->join('LEFT', '#__kaar_drivers AS d ON d.id = a.driver_id')
            ->join('LEFT', '#__users AS u ON u.id = a.inspector_id');
    }
}
