<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Booking;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;

final class HtmlView extends BaseHtmlView
{
    /** @var array<string, mixed> */
    public array $booking = [];
    /** @var array<string, mixed> */
    public array $price = [];
    /** @var array<string, mixed>|null */
    public ?array $quote = null;
    /** @var array{vehicles: list<array<string, mixed>>, drivers: list<array<string, mixed>>} */
    public array $options = ['vehicles' => [], 'drivers' => []];
    /** @var array<string, int> */
    public array $resources = [];
    /** @var array{vehicle: string, driver: string} */
    public array $assigned = ['vehicle' => '', 'driver' => ''];
    /** @var list<array<string, mixed>> */
    public array $history = [];
    /** @var list<array<string, mixed>> */
    public array $messages = [];
    public Balance $balance;
    public float $depositPercent = 0;
    /** @var list<array<string, mixed>> */
    public array $payments = [];
    /** @var list<array<string, mixed>> */
    public array $refunds = [];
    /** @var array<string, mixed>|null */
    public ?array $invoice = null;
    public bool $canInvoice = false;
    public bool $canRefund = false;
    public string $typeTitle = '';
    public string $link = '';
    public int $validHours = 48;
    public TripTime $time;
    public bool $canDecide = false;
    public bool $canAllocate = false;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $user = $app->getIdentity();

        if (!$user->authorise('core.manage', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $services = $app->bootComponent('com_kaarbooking')->services();
        $id = $app->getInput()->getInt('id', 0);
        $this->booking = $services->bookings()->find($id) ?? throw new \RuntimeException(Text::_('COM_KAARBOOKING_BOOKING_NOT_FOUND'), 404);
        $this->time = $services->time();
        $this->canDecide = $user->authorise('kaarbooking.booking.confirm', 'com_kaarbooking');
        $this->canAllocate = $user->authorise('kaarbooking.booking.allocate', 'com_kaarbooking');
        $this->validHours = (int) $services->params()->get('quote_valid_hours', 48);
        $this->quote = $services->bookings()->activeQuote($id);
        $this->resources = $services->bookings()->resources($id);
        $status = (string) $this->booking['status'];

        if (in_array($status, ['pending_admin_review', 'quoted', 'pending_payment'], true)) {
            $this->price = $services->quote()->suggest($this->booking);
            $this->depositPercent = $services->quote()->suggestDeposit($this->booking);
        }

        if (in_array($status, ['paid_pending_confirmation', 'confirmed', 'allocated', 'in_progress'], true)) {
            $this->options = $services->assign()->options($this->booking);
        }

        $this->balance = Balance::of($this->booking);
        $this->canRefund = $user->authorise('kaarbooking.payment.refund', 'com_kaarbooking');
        $this->payments = $services->money()->payments($id);
        $this->refunds = $services->money()->refunds($id);
        $this->invoice = $services->money()->invoice($id);
        $this->canInvoice = $services->invoices()->isConfigured();

        if ($this->canDecide && $this->booking['access_nonce'] && Balance::collects($status) && $this->balance->due() > 0) {
            $this->link = $services->links()->url($this->booking);
        }

        $db = $services->db();
        $this->typeTitle = (string) $db->setQuery('SELECT title FROM #__kaar_vehicle_types WHERE id = ' . (int) $this->booking['vehicle_type_id'])->loadResult();

        if (isset($this->resources['vehicle'])) {
            $vehicle = $db->setQuery('SELECT registration_number, make, model FROM #__kaar_vehicles WHERE id = ' . $this->resources['vehicle'])->loadAssoc();
            $this->assigned['vehicle'] = $vehicle ? trim($vehicle['make'] . ' ' . $vehicle['model'] . ', ' . $vehicle['registration_number'], ' ,') : '';
        }

        if (isset($this->resources['driver'])) {
            $driver = $db->setQuery('SELECT display_name, phone FROM #__kaar_drivers WHERE id = ' . $this->resources['driver'])->loadAssoc();
            $this->assigned['driver'] = $driver ? trim($driver['display_name'] . ', ' . $driver['phone'], ' ,') : '';
        }

        $this->history = $db->setQuery(
            'SELECT h.to_status, h.reason, h.created, u.name AS actor FROM #__kaar_booking_history h LEFT JOIN #__users u ON u.id = h.actor_id WHERE h.booking_id = ' . $id . ' ORDER BY h.id DESC'
        )->loadAssocList() ?: [];
        $this->messages = $db->setQuery(
            "SELECT event_type, payload_json, status, last_error, sent_at FROM #__kaar_notifications WHERE subject_type = 'booking' AND subject_id = " . $id . ' ORDER BY id DESC'
        )->loadAssocList() ?: [];
        ToolbarHelper::title(Text::_('COM_KAARBOOKING_BOOKING'), 'calendar');
        ToolbarHelper::back('COM_KAARBOOKING_ALL_BOOKINGS', 'index.php?option=com_kaarbooking&view=bookings');
        $app->getInput()->set('hidemainmenu', false);
        $this->getDocument()->getWebAssetManager()->useScript('com_kaarbooking.admin-booking');
        parent::display($tpl);
    }
}
