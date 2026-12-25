<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Priceplans;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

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
        'state' => 'COM_KAARBOOKING_IN_USE',
    ];

    public function cell(string $column, array $item): string
    {
        return match ($column) {
            'title' => $this->editLink($item, (string) $item[$column]),
            'service_type' => Ui::text(Ui::label('SERVICE_', $item[$column] ?: 'ANY')),
            'base_fare', 'per_km' => Ui::text(Money::format(Money::toMinor((string) $item[$column]))),
            'min_km_per_day' => Ui::text((float) $item[$column]),
            'state' => Ui::badge(Ui::label('', (int) $item[$column] === 1 ? 'YES' : 'NO'), (int) $item[$column] === 1 ? 'good' : ''),
            default => parent::cell($column, $item),
        };
    }
}
