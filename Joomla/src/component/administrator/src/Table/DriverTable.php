<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class DriverTable extends EntityTable
{
    protected const NULLABLE = ['company_id', 'user_id', 'date_of_birth'];

    public function __construct(DatabaseInterface $db)
    {
        parent::__construct('#__kaar_drivers', 'id', $db);
    }
}
