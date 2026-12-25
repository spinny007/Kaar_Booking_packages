<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Drivers;

defined('_JEXEC') or die;

use Joomla\CMS\Toolbar\ToolbarHelper;
use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

final class HtmlView extends RecordListView
{
    public string $record = 'driver';
    public array $columns = [
        'display_name' => 'COM_KAARBOOKING_DRIVER_NAME',
        'phone' => 'COM_KAARBOOKING_PHONE',
        'company_name' => 'COM_KAARBOOKING_COMPANY',
        'compliance_status' => 'COM_KAARBOOKING_PAPERS',
        'status' => 'JSTATUS',
    ];

    public function cell(string $column, array $item): string
    {
        return match ($column) {
            'display_name' => $this->editLink($item, (string) $item[$column]),
            'company_name' => Ui::text($item[$column] ?? Ui::label('', 'OPERATOR_OWNED')),
            'compliance_status' => Ui::papers((string) $item[$column]),
            'status' => Ui::badge(Ui::label('DRIVER_STATUS_', (string) $item[$column]), $item[$column] === 'active' ? 'good' : ''),
            default => parent::cell($column, $item),
        };
    }

    protected function toolbar(): void
    {
        parent::toolbar();

        if ($this->user->authorise('core.edit.state', 'com_kaarbooking')) {
            $this->selectable = true;
            ToolbarHelper::custom('drivers.activate', 'publish', '', 'COM_KAARBOOKING_ACTIVATE', true);
            ToolbarHelper::custom('drivers.deactivate', 'unpublish', '', 'COM_KAARBOOKING_DEACTIVATE', true);
        }
    }
}
