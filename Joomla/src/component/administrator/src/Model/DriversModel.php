<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\Database\QueryInterface;

final class DriversModel extends RecordListModel
{
    protected const FILTERS = ['company' => 'a.company_id', 'status' => 'a.status', 'papers' => 'a.compliance_status'];
    protected const SEARCH = ['a.display_name', 'a.phone', 'a.email'];
    protected const ORDER = 'a.display_name, a.id';

    protected function select(QueryInterface $query): void
    {
        $query->select(['a.*', 'c.name AS company_name'])
            ->from('#__kaar_drivers AS a')
            ->join('LEFT', '#__kaar_companies AS c ON c.id = a.company_id');
        $this->withEditor($query);
    }
}
