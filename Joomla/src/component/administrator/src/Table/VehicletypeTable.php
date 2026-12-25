<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class VehicletypeTable extends EntityTable
{
    protected const NULLABLE = [];

    public function __construct(DatabaseInterface $db)
    {
        parent::__construct('#__kaar_vehicle_types', 'id', $db);
    }
}
