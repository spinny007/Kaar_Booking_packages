<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Vehicletypes;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;

final class HtmlView extends RecordListView
{
    public string $record = 'vehicletype';
    public array $columns = [
        'title' => 'JGLOBAL_TITLE',
        'passenger_capacity' => 'COM_KAARBOOKING_PASSENGERS',
        'luggage_capacity' => 'COM_KAARBOOKING_LUGGAGE',
        'with_driver' => 'COM_KAARBOOKING_WITH_DRIVER',
        'self_drive' => 'COM_KAARBOOKING_SELF_DRIVE',
        'state' => 'COM_KAARBOOKING_BOOKABLE',
    ];

    protected function query(): string
    {
        return 'SELECT * FROM #__kaar_vehicle_types ORDER BY ordering, title';
    }
}
