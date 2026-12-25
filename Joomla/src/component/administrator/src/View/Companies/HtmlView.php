<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Companies;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

final class HtmlView extends RecordListView
{
    public string $record = 'company';
    public array $columns = [
        'name' => 'COM_KAARBOOKING_ORGANISATION_NAME',
        'organisation_type' => 'COM_KAARBOOKING_ORGANISATION_TYPE',
        'owner_name' => 'COM_KAARBOOKING_OWNER_NAME',
        'phone' => 'COM_KAARBOOKING_PHONE',
        'status' => 'JSTATUS',
    ];

    public function cell(string $column, array $item): string
    {
        return match ($column) {
            'name' => $this->editLink($item, (string) $item[$column]),
            'organisation_type' => Ui::text(Ui::label('ORGANISATION_', (string) $item[$column])),
            'status' => Ui::badge(Ui::label('COMPANY_STATUS_', (string) $item[$column]), $item[$column] === 'active' ? 'good' : ''),
            default => parent::cell($column, $item),
        };
    }
}
