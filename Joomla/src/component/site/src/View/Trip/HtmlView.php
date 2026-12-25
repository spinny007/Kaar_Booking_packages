<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\View\Trip;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Uri\Uri;
use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\CancelByCustomer;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;

final class HtmlView extends BaseHtmlView
{
    /** @var array<string, mixed> */
    public array $booking = [];
    /** @var array{ref: string, e: int, s: string} */
    public array $access;
    /** @var list<array{code: string, amountMinor: int}> */
    public array $lines = [];
    /** @var array<string, mixed>|null */
    public ?array $quote = null;
    /** @var array<string, mixed>|null */
    public ?array $vehicle = null;
    /** @var array<string, mixed>|null */
    public ?array $driver = null;
    /** @var array<string, string> */
    public array $manual = [];
    /** @var list<array<string, mixed>> Payments received */
    public array $payments = [];
    public bool $owner = false;
    /** "cancel", "request" or empty. Only the signed-in owner can cancel, because a link can be forwarded. */
    public string $cancel = '';
    public bool $payable = false;
    public bool $online = false;
    public bool $openCheckout = false;
    public TripTime $time;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $input = $app->getInput();
        $services = $app->bootComponent('com_kaarbooking')->services();
        $this->access = ['ref' => $input->getString('ref', ''), 'e' => $input->getInt('e', 0), 's' => $input->getCmd('s', '')];
        $owned = $services->customerBookings()->find((int) $app->getIdentity()->id, $this->access['ref']);
        $this->booking = $services->links()->open($this->access['ref'], $this->access['e'], $this->access['s']) ?? $owned
            ?? throw new \RuntimeException(Text::_('COM_KAARBOOKING_LINK_INVALID'), 404);
        $id = (int) $this->booking['id'];

        if ($owned) {
            // The owner came from My bookings, so the forms on this page need the key of this booking.
            $this->access = $this->booking['access_nonce'] ? $services->links()->query($this->booking) : $this->access;
            $this->owner = true;
            $this->cancel = CancelByCustomer::option($this->booking, gmdate(TripTime::SQL));
        }

        $this->time = $services->time();

        // The address contains the key to this booking, so keep it out of caches, search results and referrers.
        $app->allowCache(false);
        $app->setHeader('Cache-Control', 'no-store, private', true);
        $app->setHeader('Referrer-Policy', 'strict-origin', true);
        $document = $this->getDocument();
        $document->setMetaData('robots', 'noindex, nofollow');
        $document->setTitle(Text::_('COM_KAARBOOKING_TRIP_TITLE'));
        $assets = $document->getWebAssetManager();
        $assets->useStyle('com_kaarbooking.site');

        $snapshot = json_decode((string) $this->booking['pricing_snapshot'], true);
        $this->lines = is_array($snapshot) && ($snapshot['version'] ?? 0) === 2 ? $snapshot['lines'] : [];
        $this->quote = $services->bookings()->activeQuote($id);
        $this->payable = $this->booking['status'] === 'pending_payment' && (!$this->quote || $this->quote['expires_at'] >= gmdate('Y-m-d H:i:s'));

        if ($this->payable) {
            $this->online = $services->payments()->onlineAvailable();
            $this->manual = $this->manualPayment($services->params());
        }

        $this->payments = $services->db()->setQuery(
            "SELECT provider, provider_payment_id, amount, currency, verified_at FROM #__kaar_payments WHERE status = 'captured' AND booking_id = " . $id . ' ORDER BY id'
        )->loadAssocList() ?: [];
        $assets->useScript('com_kaarbooking.booking');

        if (in_array($this->booking['status'], ['allocated', 'in_progress', 'completed'], true)) {
            $resources = $services->bookings()->resources($id);
            $db = $services->db();
            $this->vehicle = $db->setQuery('SELECT registration_number, make, model FROM #__kaar_vehicles WHERE id = ' . ($resources['vehicle'] ?? 0))->loadAssoc() ?: null;
            $this->driver = $db->setQuery('SELECT display_name, phone FROM #__kaar_drivers WHERE id = ' . ($resources['driver'] ?? 0))->loadAssoc() ?: null;
        }

        $order = (array) $app->getUserState('com_kaarbooking.trip.razorpay', []);

        if ($this->payable && ($order['bookingReference'] ?? '') === $this->booking['reference']) {
            // One attempt per click, so refreshing the page does not reopen the payment window.
            $app->setUserState('com_kaarbooking.trip.razorpay', null);
            $this->openCheckout = true;
            $document->addScriptOptions('com_kaarbooking.razorpay', $order + [
                'siteName' => (string) $app->get('sitename'),
                'name' => $this->booking['customer_name'], 'email' => $this->booking['customer_email'], 'phone' => $this->booking['customer_phone'],
            ]);
            $assets->registerAndUseScript('com_kaarbooking.razorpay-sdk', 'https://checkout.razorpay.com/v1/checkout.js', [], ['defer' => true]);
            $assets->useScript('com_kaarbooking.razorpay-checkout');
        }

        parent::display($tpl);
    }

    /** @return array<string, string> */
    private function manualPayment(\Joomla\Registry\Registry $params): array
    {
        if (!(int) $params->get('manual_payment_enabled', 0)) {
            return [];
        }

        $qr = trim((string) $params->get('manual_payment_qr_url', ''));

        return [
            'upi' => trim((string) $params->get('manual_payment_upi_id', '')),
            'payee' => trim((string) $params->get('manual_payment_payee', '')),
            'qr' => $qr !== '' && !preg_match('~^https://~i', $qr) ? Uri::root() . ltrim($qr, '/') : $qr,
            'instructions' => trim((string) $params->get('manual_payment_instructions', '')),
        ];
    }
}
