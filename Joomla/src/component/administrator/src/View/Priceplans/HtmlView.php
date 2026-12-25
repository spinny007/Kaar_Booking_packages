<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Priceplans;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;

final class HtmlView extends RecordListView
{
    public string $record = 'priceplan';
    public array $columns = [
        'title' => 'JGLOBAL_TITLE',
        'type_title' => 'COM_KAARBOOKING_VEHICLE_TYPE',
        'service_type' => 'COM_KAARBOOKING_SERVICE_TYPE',
        'base_fare' => 'COM_KAARBOOKING_PRICE_BASEFARE',
        'per_km' => 'COM_KAARBOOKING_PRICE_PERKM',
        'min_km_per_day' => 'COM_KAARBOOKING_PRICE_MINKMPERDAY',
        'driver_allowance' => 'COM_KAARBOOKING_PRICE_DRIVERALLOWANCE',
        'tax_percent' => 'COM_KAARBOOKING_PRICE_TAXPERCENT',
        'state' => 'COM_KAARBOOKING_IN_USE',
    ];

    protected function query(): string
    {
        return 'SELECT p.*, t.title AS type_title FROM #__kaar_price_plans p LEFT JOIN #__kaar_vehicle_types t ON t.id = p.vehicle_type_id ORDER BY t.title, p.title';
    }
}
