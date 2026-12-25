<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Customers;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

final class HtmlView extends RecordListView
{
    public array $columns = [
        'display_name' => 'COM_KAARBOOKING_CUSTOMER',
        'email' => 'JGLOBAL_EMAIL',
        'city' => 'COM_KAARBOOKING_PLACE',
        'booking_count' => 'COM_KAARBOOKING_BOOKINGS',
        'kyc_status' => 'COM_KAARBOOKING_IDENTITY',
        'approval_status' => 'COM_KAARBOOKING_APPROVAL',
    ];

    public function cell(string $column, array $item): string
    {
        return match ($column) {
            'display_name' => Ui::link('view=customer&id=' . (int) $item['id'], (string) $item[$column]),
            'city' => Ui::text(implode(', ', array_filter([$item['city'], $item['state_region']]))),
            'kyc_status' => Ui::badge(Ui::label('IDENTITY_', (string) $item[$column]), $item[$column] === 'verified' ? 'good' : ''),
            'approval_status' => Ui::badge(Ui::label('APPROVAL_', (string) $item[$column]), match ($item[$column]) {
                'approved' => 'good',
                'rejected', 'suspended' => 'bad',
                default => '',
            }),
            default => parent::cell($column, $item),
        };
    }
}
