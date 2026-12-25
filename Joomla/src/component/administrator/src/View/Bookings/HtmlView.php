<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Bookings;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingQueue;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** The office's home screen: what needs doing, soonest departure first, with one next step for each booking. */
final class HtmlView extends RecordListView
{
    private const NEXT = [
        'draft' => 'SET_PRICE', 'pending_admin_review' => 'SET_PRICE', 'quoted' => 'SET_PRICE', 'pending_payment' => 'NEXT_PAYMENT',
        'paid_pending_confirmation' => 'CONFIRM_ASSIGN', 'confirmed' => 'CONFIRM_ASSIGN', 'allocated' => 'START_TRIP', 'in_progress' => 'COMPLETE_TRIP',
    ];

    public array $columns = [
        'departure_at' => 'COM_KAARBOOKING_DEPARTURE',
        'customer' => 'COM_KAARBOOKING_CUSTOMER',
        'trip' => 'COM_KAARBOOKING_TRIP',
        'resources' => 'COM_KAARBOOKING_RESOURCES',
        'status' => 'JSTATUS',
        'total_amount' => 'COM_KAARBOOKING_PAYMENT',
        'next' => 'COM_KAARBOOKING_NEXT_ACTION',
    ];
    public BookingQueue $queue;
    /** @var array<string, int> */
    public array $counts = [];
    /** @var array{blocked: int, expiring: int} */
    public array $papers = ['blocked' => 0, 'expiring' => 0];
    public bool $canInstallDemo = false;
    public string $version = '';
    private TripTime $time;

    public function cell(string $column, array $item): string
    {
        return match ($column) {
            'departure_at' => Ui::link('view=booking&id=' . (int) $item['id'], $this->time->display((string) $item['departure_at'], 'D j M, g:i a')) . '<small>' . Ui::text($item['reference']) . '</small>',
            'customer' => Ui::text($item['customer_name']) . '<small>' . Ui::text($item['customer_phone']) . '</small>',
            'trip' => Ui::text($item['origin_text'] . ($item['destination_text'] !== '' ? ' ' . Text::_('COM_KAARBOOKING_ROUTE_TO') . ' ' . $item['destination_text'] : ''))
                . '<small>' . Ui::text(Ui::label('SERVICE_', (string) $item['service_type'])) . '</small>',
            'resources' => Ui::text($item['vehicle'] ?? Text::_('COM_KAARBOOKING_UNASSIGNED')) . '<small>' . Ui::text($item['driver'] ?? ($item['driver_mode'] === 'self_drive' ? Text::_('COM_KAARBOOKING_SELF_DRIVE') : '')) . '</small>',
            'status' => $item['attention_code']
                ? Ui::badge(Ui::label('ATTENTION_', (string) $item['attention_code']), 'warning') . '<small>' . Ui::text(Ui::label('STATUS_', (string) $item['status'])) . '</small>'
                : Ui::badge(Ui::label('STATUS_', (string) $item['status'])),
            'total_amount' => (Money::toMinor((string) $item['total_amount']) > 0 ? Ui::text(Money::format(Money::toMinor((string) $item['total_amount']), (string) $item['currency'])) : '–')
                . '<small>' . Ui::text(Ui::label('PAYMENT_', (string) $item['payment_status'])) . '</small>',
            'next' => $this->nextStep($item),
            default => parent::cell($column, $item),
        };
    }

    protected function title(): string
    {
        return Text::plural('COM_KAARBOOKING_N_NEED_YOU', $this->counts[BookingQueue::Action->value]);
    }

    protected function prepare(): void
    {
        $model = $this->getModel();
        $this->time = Factory::getApplication()->bootComponent('com_kaarbooking')->services()->time();
        $this->queue = $model->getState('queue');
        $this->counts = $model->getQueueCounts();
        $this->papers = $model->getPaperWarnings();
        $manifest = json_decode((string) Factory::getApplication()->bootComponent('com_kaarbooking')->services()->db()
            ->setQuery("SELECT manifest_cache FROM #__extensions WHERE type = 'component' AND element = 'com_kaarbooking'")->loadResult(), true);
        $this->version = (string) ($manifest['version'] ?? '');
        $this->canInstallDemo = $this->counts[BookingQueue::All->value] === 0 && $this->user->authorise('core.admin', 'com_kaarbooking') && $model->isNewSite();
    }

    protected function toolbar(): void
    {
        if ($this->user->authorise('core.create', 'com_kaarbooking')) {
            $this->getDocument()->getToolbar()->linkButton('new', 'COM_KAARBOOKING_NEW_PHONE_BOOKING')
                ->url(Route::_('index.php?option=com_kaarbooking&view=phonebooking'))->icon('icon-phone')->buttonClass('btn btn-success');
        }

        if ($this->user->authorise('core.admin', 'com_kaarbooking') || $this->user->authorise('core.options', 'com_kaarbooking')) {
            ToolbarHelper::preferences('com_kaarbooking');
        }
    }

    /** @param array<string, mixed> $item */
    private function nextStep(array $item): string
    {
        $status = (string) $item['status'];
        $urgent = $item['attention_code'] || in_array($status, ['pending_admin_review', 'quoted', 'paid_pending_confirmation', 'confirmed'], true);
        $label = Text::_('COM_KAARBOOKING_' . ($item['attention_code'] ? 'NEXT_ATTENTION' : (self::NEXT[$status] ?? 'VIEW_BOOKING')));

        return '<a class="btn btn-sm ' . ($urgent ? 'btn-primary' : 'btn-secondary') . '" href="' . Route::_('index.php?option=com_kaarbooking&view=booking&id=' . (int) $item['id']) . '">'
            . $label . '<span class="visually-hidden">, ' . Ui::text($item['customer_name']) . '</span></a>';
    }
}