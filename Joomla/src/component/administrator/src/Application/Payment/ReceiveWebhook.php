<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Payment;

defined('_JEXEC') or die;

use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

/** Handles each payment event once, whether it arrives twice, late, out of order or after a crash. */
final class ReceiveWebhook
{
    public const PROCESSED = 'processed';
    public const DUPLICATE = 'duplicate';
    public const BUSY = 'busy';

    /** A run that has not finished by now has died. Repeating it is safe because recordCapture() and report() are. */
    private const STALE_SECONDS = 120;

    public function __construct(private readonly DatabaseInterface $db, private readonly PaymentService $payments, private readonly RefundPayment $refunds)
    {
    }

    /**
     * @param array<string, mixed> $payload The body, after its signature was checked
     * @return string One of the constants above
     */
    public function execute(string $eventId, string $payloadHash, array $payload): string
    {
        $event = ' WHERE provider = ' . $this->db->quote('razorpay') . ' AND event_id = ' . $this->db->quote($eventId);

        try {
            $row = (object) [
                'provider' => 'razorpay', 'event_id' => $eventId, 'event_type' => mb_substr((string) ($payload['event'] ?? ''), 0, 100),
                'payload_hash' => $payloadHash, 'status' => 'received', 'created' => gmdate('Y-m-d H:i:s'),
            ];
            $this->db->insertObject('#__kaar_webhook_events', $row, 'id');
        } catch (\Throwable $error) {
            $known = $this->db->setQuery('SELECT status, payload_hash FROM #__kaar_webhook_events' . $event)->loadAssoc() ?: throw $error;

            if (!hash_equals((string) $known['payload_hash'], $payloadHash)) {
                throw new \DomainException('This event id was already used for a different event.');
            }

            if ($known['status'] === 'processed') {
                return self::DUPLICATE;
            }
        }

        $this->db->setQuery(
            "UPDATE #__kaar_webhook_events SET status = 'processing', claimed_at = " . $this->db->quote(gmdate('Y-m-d H:i:s')) . $event
            . " AND (status IN ('received', 'failed') OR (status = 'processing' AND (claimed_at IS NULL OR claimed_at < " . $this->db->quote(gmdate('Y-m-d H:i:s', time() - self::STALE_SECONDS)) . ')))'
        )->execute();

        if ($this->db->getAffectedRows() !== 1) {
            return self::BUSY;
        }

        try {
            // Other events, such as a failed attempt, change nothing: the customer can still pay the same order.
            if (($payload['event'] ?? '') === 'payment.captured') {
                $this->captured($payload['payload']['payment']['entity'] ?? []);
            } elseif (str_starts_with((string) ($payload['event'] ?? ''), 'refund.')) {
                $this->refunds->report((array) ($payload['payload']['refund']['entity'] ?? []));
            }
        } catch (\Throwable $error) {
            $this->finish($event, 'failed');

            throw $error;
        }

        $this->finish($event, 'processed');

        return self::PROCESSED;
    }

    /** @param array<string, mixed> $payment */
    private function captured(array $payment): void
    {
        $orderId = (string) ($payment['order_id'] ?? '');
        $paymentId = (string) ($payment['id'] ?? '');

        if ($paymentId === '') {
            throw new \RuntimeException('Captured payment webhook has no payment id.');
        }

        // Customers get an order id only after it is saved, so an unknown one belongs to another shop on the same account.
        // Refusing it would make Razorpay retry and finally switch the webhook off.
        if (!$this->payments->knowsOrder($orderId)) {
            Log::add('Kaar Booking ignored payment ' . mb_substr($paymentId, 0, 60) . ' because its order was not created here.', Log::WARNING, 'kaarbooking');

            return;
        }

        $this->payments->recordCapture($orderId, $paymentId, (int) ($payment['amount'] ?? -1), (string) ($payment['currency'] ?? ''));
    }

    private function finish(string $event, string $status): void
    {
        $this->db->setQuery(
            'UPDATE #__kaar_webhook_events SET status = ' . $this->db->quote($status) . ($status === 'processed' ? ', processed_at = ' . $this->db->quote(gmdate('Y-m-d H:i:s')) : '')
            . $event . " AND status = 'processing'"
        )->execute();
    }
}
