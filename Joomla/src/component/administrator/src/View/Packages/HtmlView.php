<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Packages;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

final class HtmlView extends RecordListView
{
    public string $record = 'package';
    public array $columns = [
        'title' => 'JGLOBAL_TITLE',
        'duration_days' => 'COM_KAARBOOKING_DURATION',
        'booking_mode' => 'COM_KAARBOOKING_BOOKING_MODE',
        'type_title' => 'COM_KAARBOOKING_VEHICLE_TYPE',
        'base_price' => 'COM_KAARBOOKING_PRICE_PACKAGE',
        'state' => 'JSTATUS',
    ];

    public function cell(string $column, array $item): string
    {
        return match ($column) {
            'title' => $this->editLink($item, (string) $item[$column]),
            'duration_days' => Ui::text(Text::plural('COM_KAARBOOKING_N_DAYS', (int) $item['duration_days']) . ', ' . Text::plural('COM_KAARBOOKING_N_NIGHTS', (int) $item['duration_nights'])),
            'booking_mode' => Ui::text(Ui::label('MODE_', (string) $item[$column])),
            'type_title' => Ui::text($item[$column] ?? Ui::label('', 'ANY_VEHICLE_TYPE')),
            'base_price' => Ui::text(Money::format(Money::toMinor((string) $item[$column]), (string) $item['currency'])),
            'state' => Ui::badge(Ui::label('', (int) $item[$column] === 1 ? 'STATE_SHOWN' : 'STATE_HIDDEN'), (int) $item[$column] === 1 ? 'good' : ''),
            default => parent::cell($column, $item),
        };
    }
}
