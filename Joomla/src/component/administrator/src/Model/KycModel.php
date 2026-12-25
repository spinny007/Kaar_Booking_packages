<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\QueryInterface;

/** Papers of drivers and vehicles, or the identity checks of customers when the address says so. */
final class KycModel extends RecordListModel
{
    protected const FILTERS = ['owner' => 'a.subject_type', 'status' => 'a.status'];
    protected const SEARCH = ['c.display_name', 'd.display_name', 'v.registration_number', 'dt.title'];
    protected const ORDER = "CASE WHEN a.status IN ('uploaded', 'under_review', 'needs_review') THEN 0 ELSE 1 END, a.created DESC, a.id DESC";

    protected function populateState($ordering = null, $direction = null): void
    {
        $customers = Factory::getApplication()->getInput()->getCmd('subject', '') === 'customer';
        $this->context .= $customers ? '.customer' : '';
        parent::populateState($ordering, $direction);
        $this->setState('customers', $customers);
    }

    protected function select(QueryInterface $query): void
    {
        $query->select([
            'a.id', 'a.subject_type', 'a.subject_id', 'a.document_type', 'a.masked_reference', 'a.expiry_date', 'a.status', 'a.created', 'a.file_key',
            'COALESCE(c.display_name, d.display_name, v.registration_number) AS owner', 'dt.title AS type_title',
        ])
            ->from('#__kaar_documents AS a')
            ->join('LEFT', "#__kaar_customers AS c ON a.subject_type = 'customer' AND c.id = a.subject_id")
            ->join('LEFT', "#__kaar_drivers AS d ON a.subject_type = 'driver' AND d.id = a.subject_id")
            ->join('LEFT', "#__kaar_vehicles AS v ON a.subject_type = 'vehicle' AND v.id = a.subject_id")
            ->join('LEFT', '#__kaar_document_types AS dt ON dt.subject_type = a.subject_type AND dt.code = a.document_type')
            ->where('a.deleted_at IS NULL')
            ->where($this->getState('customers') ? "a.subject_type = 'customer'" : "a.subject_type IN ('driver', 'vehicle')");
    }
}