<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Payment;

defined('_JEXEC') or die;

interface PaymentGatewayInterface
{
    public function isConfigured(): bool;

    public function publicKey(): string;

    /** @return array<string, mixed> */
    public function createOrder(string $bookingReference, string $idempotencyKey, int $minorAmount, string $currency): array;

    public function verifyCheckout(string $storedOrderId, string $paymentId, string $signature): bool;

    /** @return array<string, mixed> */
    public function fetchPayment(string $paymentId): array;

    /** @return array<string, mixed> */
    public function verifyWebhook(string $rawBody, array $headers): array;

    /**
     * Asking again with the same key never pays twice.
     *
     * @return array<string, mixed>
     * @throws GatewayRefused When the provider said no. Any other exception leaves the result unknown.
     */
    public function refund(string $paymentReference, int $minorAmount, string $idempotencyKey): array;

    /** @return list<array<string, mixed>> All refunds of one payment */
    public function refunds(string $paymentReference): array;
}
