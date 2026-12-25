<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Vehicles;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

final class HtmlView extends RecordListView
{
    public string $record = 'vehicle';
    public array $columns = [
        'registration_number' => 'COM_KAARBOOKING_REGISTRATION_NUMBER',
        'type_title' => 'COM_KAARBOOKING_VEHICLE_TYPE',
        'model' => 'COM_KAARBOOKING_MODEL',
        'company_name' => 'COM_KAARBOOKING_OWNER',
        'compliance_status' => 'COM_KAARBOOKING_PAPERS',
        'operational_status' => 'JSTATUS',
    ];

    public function cell(string $column, array $item): string
    {
        return match ($column) {
            'registration_number' => $this->editLink($item, (string) $item[$column]),
            'model' => Ui::text(trim($item['make'] . ' ' . $item['model'] . ' ' . ($item['model_year'] ?: ''))),
            'company_name' => Ui::text($item[$column] ?? Ui::label('', 'OPERATOR_OWNED')),
            'compliance_status' => Ui::papers((string) $item[$column]),
            'operational_status' => Ui::badge(
                (int) $item['state'] === 1 ? Ui::label('OPERATIONAL_', (string) $item[$column]) : Ui::label('', 'NOT_IN_USE'),
                (int) $item['state'] === 1 && $item[$column] === 'active' ? 'good' : 'bad'
            ),
            default => parent::cell($column, $item),
        };
    }
}
