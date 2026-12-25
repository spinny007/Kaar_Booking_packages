<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Vehicletypes;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

final class HtmlView extends RecordListView
{
    public string $record = 'vehicletype';
    public array $columns = [
        'title' => 'JGLOBAL_TITLE',
        'passenger_capacity' => 'COM_KAARBOOKING_PASSENGERS',
        'luggage_capacity' => 'COM_KAARBOOKING_LUGGAGE',
        'driver' => 'COM_KAARBOOKING_DRIVER_MODE',
        'state' => 'JSTATUS',
    ];

    public function cell(string $column, array $item): string
    {
        return match ($column) {
            'title' => $this->editLink($item, (string) $item[$column]),
            'driver' => Ui::text(implode(', ', array_filter([
                (int) $item['with_driver'] ? Ui::label('', 'WITH_DRIVER') : '', (int) $item['self_drive'] ? Ui::label('', 'SELF_DRIVE') : '',
            ]))),
            'state' => Ui::badge(Ui::label('', (int) $item[$column] === 1 ? 'STATE_SHOWN' : 'STATE_HIDDEN'), (int) $item[$column] === 1 ? 'good' : ''),
            default => parent::cell($column, $item),
        };
    }
}
