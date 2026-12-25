<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class CompanyTable extends EntityTable
{
    protected const NULLABLE = ['registration_number'];

    public function __construct(DatabaseInterface $db)
    {
        parent::__construct('#__kaar_companies', 'id', $db);
    }
}
