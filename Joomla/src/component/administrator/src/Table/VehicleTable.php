<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Table;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class VehicleTable extends EntityTable
{
    protected const NULLABLE = ['company_id', 'model_year', 'odometer_km'];

    public function __construct(DatabaseInterface $db)
    {
        parent::__construct('#__kaar_vehicles', 'id', $db);
    }
}
