<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class PackageTable extends EntityTable
{
    protected const NULLABLE = ['vehicle_type_id', 'capacity', 'sale_start', 'sale_end'];

    public function __construct(DatabaseInterface $db)
    {
        parent::__construct('#__kaar_packages', 'id', $db);
    }
}
