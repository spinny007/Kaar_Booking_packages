<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Model;

defined('_JEXEC') or die;

use Joomla\Database\QueryInterface;

final class CustomersModel extends RecordListModel
{
    protected const FILTERS = ['approval' => 'a.approval_status', 'kyc' => 'a.kyc_status'];
    protected const SEARCH = ['a.display_name', 'u.email', 'a.city', 'a.state_region'];
    protected const ORDER = 'a.created DESC, a.id DESC';

    protected function select(QueryInterface $query): void
    {
        $query->select(['a.*', 'u.email', '(SELECT COUNT(*) FROM #__kaar_bookings AS b WHERE b.customer_id = a.id) AS booking_count'])
            ->from('#__kaar_customers AS a')
            ->join('INNER', '#__users AS u ON u.id = a.user_id');
    }
}
