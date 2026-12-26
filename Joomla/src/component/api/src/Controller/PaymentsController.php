<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Controller;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Application\Payment\ReceiveWebhook;

final class PaymentsController extends BaseJsonController
{
    public function create(): never
    {
        $this->requireAuthenticated();
        $body = $this->jsonBody();
        $booking = $this->ownBooking($this->text($body, 'bookingReference'));

        try {
            $order = $this->services()->payments()->startOnline($booking, $this->text($body, 'choice'));
        } catch (\DomainException $error) {
            $this->fail(409, 'not_payable', $error->getMessage());
        } catch (\RuntimeException) {
            $this->fail(502, 'provider_error', 'Payment order was not created.');
        }

        $this->respond(['data' => $order], 201);
    }

    public function verify(): never
    {
        $this->requireAuthenticated();
        $body = $this->jsonBody();
        $orderId = $this->text($body, 'razorpay_order_id');
        $booking = $this->ownBooking($this->services()->payments()->bookingReference($orderId));

        try {
            $this->services()->payments()->completeCheckout((int) $booking['id'], $orderId, $this->text($body, 'razorpay_payment_id'), $this->text($body, 'razorpay_signature'), (int) $this->app->getIdentity()->id);
        } catch (\DomainException $error) {
            $this->fail(409, 'payment_not_verified', $error->getMessage());
        } catch (\RuntimeException) {
            $this->fail(502, 'payment_mismatch', 'The payment could not be checked. Do not pay again; contact us.');
        }

        $this->respond(['data' => ['verified' => true, 'bookingStatus' => $this->services()->bookings()->find((int) $booking['id'])['status']]]);
    }

    public function webhook(): never
    {
        $raw = file_get_contents('php://input') ?: '';
        $headers = $this->requestHeaders();

        try {
            $payload = $this->services()->gateway()->verifyWebhook($raw, $headers);
        } catch (\Throwable) {
            $this->fail(401, 'invalid_signature', 'The webhook could not be verified.');
        }

        $hash = hash('sha256', $raw);

        try {
            $result = $this->services()->webhook()->execute(mb_substr($headers['x-razorpay-event-id'] ?? $hash, 0, 190), $hash, $payload);
        } catch (\DomainException $error) {
            $this->fail(409, 'event_conflict', $error->getMessage());
        }

        match ($result) {
            ReceiveWebhook::BUSY => $this->fail(409, 'event_in_progress', 'This event is being handled now.', [], 60),
            ReceiveWebhook::DUPLICATE => $this->respond(['accepted' => true, 'duplicate' => true]),
            default => $this->respond(['accepted' => true]),
        };
    }

    /** @return array<string, mixed> */
    private function ownBooking(string $reference): array
    {
        return $this->services()->customerBookings()->find((int) $this->app->getIdentity()->id, $reference) ?? $this->fail(404, 'not_found', 'Booking not found.');
    }

    /** @param array<string, mixed> $body */
    private function text(array $body, string $name): string
    {
        return is_string($body[$name] ?? null) ? $body[$name] : '';
    }

    /** @return array<string, string> */
    private function requestHeaders(): array
    {
        $headers = [];

        foreach (function_exists('getallheaders') ? getallheaders() : [] as $name => $value) {
            $headers[strtolower((string) $name)] = (string) $value;
        }

        foreach (['x-razorpay-signature' => 'HTTP_X_RAZORPAY_SIGNATURE', 'x-razorpay-event-id' => 'HTTP_X_RAZORPAY_EVENT_ID'] as $name => $serverKey) {
            $value = $this->input->server->getString($serverKey, '');

            if ($value !== '' && !isset($headers[$name])) {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }
}
