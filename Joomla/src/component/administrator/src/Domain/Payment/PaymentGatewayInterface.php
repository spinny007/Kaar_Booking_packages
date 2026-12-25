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

    /** @return array<string, mixed> */
    public function refund(string $paymentReference, int $minorAmount, string $idempotencyKey): array;
}
