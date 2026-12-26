<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingAccess;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingReference;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

final class CheckoutController extends BaseController
{
    public function place(): void
    {
        Session::checkToken('post') or jexit('Invalid token');
        $cart = (array) $this->app->getSession()->get('kaar.cart', []);

        if ($cart === []) {
            throw new \DomainException('Cart is empty.');
        }

        $name = trim($this->input->post->getString('customer_name', ''));
        $email = trim($this->input->post->getString('customer_email', ''));
        $phone = trim($this->input->post->getString('customer_phone', ''));
        $dob = $this->input->post->getString('date_of_birth', '');
        $birth = \DateTimeImmutable::createFromFormat('!Y-m-d', $dob);

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$birth || $birth->format('Y-m-d') !== $dob || $birth > (new \DateTimeImmutable('today'))->modify('-18 years')) {
            throw new \DomainException('A valid adult customer name, email and date of birth are required.');
        }

        if (!$this->input->post->getBool('accept_terms')) {
            throw new \DomainException('Terms and cancellation policy must be accepted.');
        }

        $billing = [
            'address' => mb_substr(trim($this->input->post->getString('billing_address', '')), 0, 500),
            'city' => mb_substr(trim($this->input->post->getString('billing_city', '')), 0, 100),
            'state' => mb_substr(trim($this->input->post->getString('billing_state', '')), 0, 100),
            'postalCode' => mb_substr(trim($this->input->post->getString('billing_postal_code', '')), 0, 20),
            'gstin' => strtoupper(mb_substr(trim($this->input->post->getString('gstin', '')), 0, 15)),
        ];

        if (in_array('', array_slice(array_values($billing), 0, 4), true)) {
            throw new \DomainException('Complete billing address is required.');
        }

        $manifest = $this->parsePassengers($this->input->post->getString('passenger_details', ''));

        $services = $this->app->bootComponent('com_kaarbooking')->services();
        $departure = $services->time()->parse($this->input->post->getString('departure_at', ''));

        if ($departure <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
            throw new \DomainException('Departure must be in the future.');
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $ids = array_values(array_filter(array_map('intval', array_keys($cart))));
        $rows = $db->setQuery(
            $db->getQuery(true)->select(['id', 'title', 'booking_mode', 'base_price'])->from('#__kaar_packages')
                ->where('id IN (' . implode(',', $ids) . ')')->where('state=1')
        )->loadAssocList() ?: [];

        if (count($rows) !== count($ids)) {
            throw new \DomainException('A cart item is no longer available.');
        }

        $lines = [];
        $subtotal = 0.0;

        foreach ($rows as $package) {
            $quantity = $package['booking_mode'] === 'whole_vehicle' ? 1 : max(1, min(50, (int) $cart[(string) $package['id']]));
            $lineTotal = round($quantity * (float) $package['base_price'], 2);
            $subtotal += $lineTotal;
            $lines[] = ['packageId' => (int) $package['id'], 'title' => $package['title'], 'mode' => $package['booking_mode'], 'quantity' => $quantity, 'unitPrice' => (float) $package['base_price'], 'lineTotal' => $lineTotal];
        }

        $params = ComponentHelper::getParams('com_kaarbooking');
        $taxPercent = max(0, min(100, (float) $params->get('tax_percent', 0)));
        $tax = round($subtotal * $taxPercent / 100, 2);
        $grandTotal = round($subtotal + $tax, 2);
        $deposit = Money::toDecimal(Balance::depositFor(Money::toMinor($grandTotal), (float) $params->get('deposit_percent', 0)));
        $snapshot = ['version' => 1, 'lines' => $lines, 'subtotal' => $subtotal, 'taxPercent' => $taxPercent, 'tax' => $tax, 'grandTotal' => $grandTotal, 'currency' => 'INR', 'billing' => $billing, 'passengers' => $manifest, 'termsAcceptedAt' => Factory::getDate()->toSql()];
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $reference = BookingReference::generate($now);
        $booking = (object) ['reference' => $reference, 'source' => 'website', 'product_type' => 'package_cart', 'service_type' => 'tour_package', 'customer_id' => null, 'customer_name' => mb_substr($name, 0, 190), 'customer_email' => mb_substr($email, 0, 190), 'customer_phone' => mb_substr($phone, 0, 40), 'package_id' => (int) $rows[0]['id'], 'departure_id' => null, 'vehicle_type_id' => null, 'origin_text' => trim($this->input->post->getString('pickup_point', '')), 'destination_text' => '', 'stops_json' => '[]', 'departure_at' => $departure->format('Y-m-d H:i:s'), 'return_at' => null, 'passengers' => count($manifest), 'driver_mode' => 'with_driver', 'status' => 'pending_payment', 'payment_status' => 'unpaid', 'pricing_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'total_amount' => $grandTotal, 'deposit_amount' => $deposit, 'currency' => 'INR', 'access_nonce' => BookingAccess::newNonce(), 'admin_notes' => 'DOB verified as adult during checkout: ' . $dob, 'attention_code' => null, 'attention_details' => null, 'created_by' => (int) $this->app->getIdentity()->id, 'created' => $now->format('Y-m-d H:i:s'), 'modified_by' => 0, 'modified' => null, 'version' => 1];
        $db->transactionStart();

        try {
            $db->insertObject('#__kaar_bookings', $booking, 'id');

            foreach ($manifest as $person) {
                $passenger = (object) ['booking_id' => (int) $booking->id, 'full_name' => $person['name'], 'date_of_birth' => $person['dateOfBirth'], 'passenger_type' => $person['type'], 'created' => $now->format('Y-m-d H:i:s')];
                $db->insertObject('#__kaar_booking_passengers', $passenger, 'id');
            }

            $quote = (object) ['booking_id' => (int) $booking->id, 'public_token' => $this->uuid(), 'customer_id' => null, 'product_type' => 'package_cart', 'pricing_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'total_amount' => $grandTotal, 'deposit_amount' => $deposit, 'currency' => 'INR', 'expires_at' => $now->modify('+' . max(1, (int) $params->get('quote_valid_hours', 48)) . ' hours')->format('Y-m-d H:i:s'), 'created' => $now->format('Y-m-d H:i:s')];
            $db->insertObject('#__kaar_quotes', $quote, 'id');
            $history = (object) ['booking_id' => $booking->id, 'from_status' => null, 'to_status' => 'pending_payment', 'actor_id' => (int) $this->app->getIdentity()->id, 'reason' => 'Checkout created with immutable pricing snapshot', 'correlation_id' => bin2hex(random_bytes(12)), 'created' => $now->format('Y-m-d H:i:s')];
            $db->insertObject('#__kaar_booking_history', $history);
            $saved = $services->bookings()->find((int) $booking->id);
            $services->notifier()->queue($saved, 'booking.quoted', 'customer');
            $db->transactionCommit();
        } catch (\Throwable $error) {
            $db->transactionRollback();
            throw $error;
        }

        $services->notifier()->sendFor((int) $booking->id);
        $this->app->getSession()->clear('kaar.cart');
        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=trip&' . http_build_query($services->links()->query($saved)), false));
    }

    /** @return list<array{name:string,dateOfBirth:string,type:string}> */
    private function parsePassengers(string $value): array
    {
        $manifest = [];

        foreach (preg_split('/\R/', trim($value)) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $parts = array_map('trim', explode('|', $line, 2));
            $dateValue = $parts[1] ?? '';
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue);

            if (($parts[0] ?? '') === '' || !$date || $date->format('Y-m-d') !== $dateValue || $date > new \DateTimeImmutable('today')) {
                throw new \DomainException('Each passenger must use Name | YYYY-MM-DD.');
            }

            $manifest[] = ['name' => mb_substr($parts[0], 0, 190), 'dateOfBirth' => $dateValue, 'type' => $date > (new \DateTimeImmutable('today'))->modify('-18 years') ? 'child' : 'adult'];
        }

        if ($manifest === []) {
            throw new \DomainException('At least one passenger is required.');
        }

        return $manifest;
    }

    private function uuid(): string
    {
        $hex = bin2hex(random_bytes(16));

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-4' . substr($hex, 13, 3) . '-' . dechex((hexdec($hex[16]) & 3) | 8) . substr($hex, 17, 3) . '-' . substr($hex, 20, 12);
    }
}
