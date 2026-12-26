<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Payment;

defined('_JEXEC') or die;

use Joomla\CMS\Http\HttpFactory;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\GatewayRefused;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\PaymentGatewayInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\RazorpaySignature;

final class RazorpayGateway implements PaymentGatewayInterface
{
    private const API_BASE = 'https://api.razorpay.com/v1/';

    public function __construct(
        private readonly string $keyId,
        private readonly string $keySecret,
        private readonly string $webhookSecret,
        private readonly string $apiBase = self::API_BASE
    ) {
    }

    /** KAAR_RAZORPAY_API_BASE exists for automated tests and is honoured only for a loopback address. */
    public static function fromEnvironment(string $keyId): self
    {
        $override = (string) getenv('KAAR_RAZORPAY_API_BASE');
        $base = preg_match('~^http://127\.0\.0\.1:\d+/$~', $override) === 1 ? $override : self::API_BASE;

        return new self($keyId, (string) getenv('KAAR_RAZORPAY_KEY_SECRET'), (string) getenv('KAAR_RAZORPAY_WEBHOOK_SECRET'), $base);
    }

    public function isConfigured(): bool
    {
        return $this->keyId !== '' && $this->keySecret !== '';
    }

    public function publicKey(): string
    {
        return $this->keyId;
    }

    public function createOrder(string $bookingReference, string $idempotencyKey, int $minorAmount, string $currency): array
    {
        if ($minorAmount < 100 || strtoupper($currency) !== 'INR') {
            throw new \DomainException('Razorpay orders require a valid INR amount.');
        }

        return $this->request('POST', 'orders', [
            'amount' => $minorAmount,
            'currency' => 'INR',
            'receipt' => mb_substr($bookingReference, 0, 40),
            'notes' => ['booking_reference' => $bookingReference, 'idempotency_key' => $idempotencyKey],
        ]);
    }

    public function verifyCheckout(string $storedOrderId, string $paymentId, string $signature): bool
    {
        return RazorpaySignature::checkout($storedOrderId, $paymentId, $this->keySecret, $signature);
    }

    public function fetchPayment(string $paymentId): array
    {
        return $this->request('GET', 'payments/' . rawurlencode($paymentId));
    }

    public function verifyWebhook(string $rawBody, array $headers): array
    {
        $signature = (string) ($headers['X-Razorpay-Signature'] ?? $headers['x-razorpay-signature'] ?? '');

        if (!RazorpaySignature::webhook($rawBody, $this->webhookSecret, $signature)) {
            throw new \RuntimeException('Invalid Razorpay webhook signature.', 401);
        }

        $payload = json_decode($rawBody, true, 64, JSON_THROW_ON_ERROR);

        if (!is_array($payload) || empty($payload['event'])) {
            throw new \UnexpectedValueException('Invalid Razorpay webhook payload.');
        }

        return $payload;
    }

    public function refund(string $paymentReference, int $minorAmount, string $idempotencyKey): array
    {
        if ($minorAmount < 1) {
            throw new \DomainException('Refund amount must be positive.');
        }

        return $this->request('POST', 'payments/' . rawurlencode($paymentReference) . '/refund', ['amount' => $minorAmount, 'notes' => ['idempotency_key' => $idempotencyKey]], ['X-Refund-Idempotency' => $idempotencyKey]);
    }

    public function refunds(string $paymentReference): array
    {
        return array_values((array) ($this->request('GET', 'payments/' . rawurlencode($paymentReference) . '/refunds?count=100')['items'] ?? []));
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Razorpay server credentials are not configured.');
        }

        $headers += ['Authorization' => 'Basic ' . base64_encode($this->keyId . ':' . $this->keySecret), 'Accept' => 'application/json'];
        $data = null;

        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $data = json_encode($body, JSON_THROW_ON_ERROR);
        }

        $http = HttpFactory::getHttp();
        $response = $method === 'GET' ? $http->get($this->apiBase . $path, $headers, 20) : $http->post($this->apiBase . $path, $data, $headers, 20);
        $status = $response->getStatusCode();
        $decoded = json_decode((string) $response->getBody(), true);

        // 408, 409 and 429 mean "ask again", not "no".
        if ($status >= 400 && $status < 500 && !in_array($status, [408, 409, 429], true)) {
            throw new GatewayRefused(mb_substr((string) ($decoded['error']['description'] ?? 'HTTP ' . $status), 0, 300));
        }

        if ($status < 200 || $status >= 300 || !is_array($decoded)) {
            throw new \RuntimeException('Razorpay request failed with HTTP ' . $status . '.');
        }

        return $decoded;
    }
}
