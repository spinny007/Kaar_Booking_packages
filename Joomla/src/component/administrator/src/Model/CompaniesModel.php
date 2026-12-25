<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\Database\QueryInterface;

final class CompaniesModel extends RecordListModel
{
    protected const FILTERS = ['type' => 'a.organisation_type', 'status' => 'a.status'];
    protected const SEARCH = ['a.name', 'a.owner_name', 'a.registration_number', 'a.phone'];
    protected const ORDER = 'a.name, a.id';

    protected function select(QueryInterface $query): void
    {
        $query->select('a.*')->from('#__kaar_companies AS a');
        $this->withEditor($query);
    }
}
