<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Payment;

defined('_JEXEC') or die;

use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\GatewayRefused;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\PaymentGatewayInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingMoney;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/**
 * Gives money back. An online payment is refunded at the provider; for any other payment the office returns the money itself and records it here.
 *
 * The refund is saved before the provider is asked, so a lost answer can be looked up later and never leads to a second refund.
 * Statuses: created (the provider's answer is not known), pending, processed, failed.
 */
final class RefundPayment
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly BookingRepository $bookings,
        private readonly BookingMoney $money,
        private readonly BookingNotifier $notifier,
        private readonly PaymentGatewayInterface $gateway
    ) {
    }

    /**
     * @param string $reference The bank or UPI reference of money that the office sent itself. Not used for online payments.
     * @param bool $reducePrice The customer does not have to pay this amount again. A booking that ended is not collected anyway.
     */
    public function execute(int $bookingId, int $paymentId, int $minorAmount, string $reason, string $reference, bool $reducePrice, int $actorId, ?int $version = null): void
    {
        $reason = mb_substr(trim($reason), 0, 500);
        $reference = mb_substr(trim($reference), 0, 190);

        if ($reason === '') {
            throw new \DomainException('Enter the reason for the refund.');
        }

        [$refundId, $online] = $this->bookings->transactional(function () use ($bookingId, $paymentId, $minorAmount, $reason, $reference, $reducePrice, $actorId, $version): array {
            $booking = $this->bookings->lock($bookingId, $version);
            $payment = array_column($this->money->payments($bookingId), null, 'id')[$paymentId] ?? throw new \DomainException('Choose a payment of this booking.');
            $online = $payment['provider'] === 'razorpay';
            $currency = (string) $booking['currency'];
            $left = Money::toMinor((string) $payment['refundable']);

            if ($minorAmount < ($online ? Balance::SMALLEST_ONLINE : 1) || $minorAmount > $left) {
                throw new \DomainException($left < 1 ? 'This payment is already refunded.' : 'Enter an amount up to ' . Money::format($left, $currency) . '.');
            }

            if ($online && !$this->gateway->isConfigured()) {
                throw new \DomainException('Razorpay is not set up, so this payment cannot be refunded here.');
            }

            if (!$online && $reference === '') {
                throw new \DomainException('Enter the reference of the money you sent back.');
            }

            $key = $online ? 'refund-' . bin2hex(random_bytes(16)) : 'manual-refund:' . hash('sha256', $reference);

            if (!$online && $this->db->setQuery('SELECT COUNT(*) FROM #__kaar_refunds WHERE idempotency_key = ' . $this->db->quote($key))->loadResult()) {
                throw new \DomainException('This refund reference is already recorded.');
            }

            $before = Balance::of($booking);
            $reduction = $reducePrice && Balance::collects((string) $booking['status']) ? min($before->price(), max(0, $minorAmount - $before->extra())) : 0;
            $refundId = $this->insert($paymentId, $online ? '' : $reference, $key, $minorAmount, $reduction, $currency, $online ? 'created' : 'processed', $reason, $actorId);
            $sums = $this->money->sums($booking);
            $creditNote = $reduction > 0 && $this->money->invoice($bookingId) !== null;
            $fields = $sums + ($online ? [] : $this->settled($booking, Balance::of($sums + $booking)));

            if ($creditNote) {
                $fields = ['attention_code' => 'credit_note_due', 'attention_details' => 'The price was reduced after the invoice was issued. Ask your accountant for a credit note, then mark this as handled.'] + $fields;
            }

            $booking = $this->bookings->update($booking, $fields, $actorId);
            $this->bookings->history($bookingId, (string) $booking['status'], (string) $booking['status'], $actorId, 'Refund of ' . Money::format($minorAmount, $currency) . ': ' . $reason);
            $this->bookings->audit($bookingId, $actorId, 'booking.refund_started', ['refundId' => $refundId, 'paymentId' => $paymentId]);
            $online || $this->notifier->queue($booking, 'booking.refunded', 'customer', null, ['refundId' => $refundId]);

            return [$refundId, $online];
        });

        $online ? $this->send($refundId, $actorId) : $this->notifier->sendFor($bookingId);
    }

    /** Finds out what became of a refund whose answer was lost or is still open. */
    public function check(int $bookingId, int $refundId, int $actorId): void
    {
        $refund = $this->refund($refundId);

        if (!$refund || (int) $refund['booking_id'] !== $bookingId || $refund['provider'] !== 'razorpay' || !in_array($refund['status'], ['created', 'pending'], true)) {
            throw new \DomainException('There is nothing to check for this refund.');
        }

        try {
            foreach ($this->gateway->refunds((string) $refund['provider_payment_id']) as $entity) {
                if ($entity['id'] === $refund['provider_refund_id'] || ($entity['notes']['idempotency_key'] ?? '') === $refund['idempotency_key']) {
                    $this->apply($refundId, $entity, $actorId);

                    return;
                }
            }
        } catch (\RuntimeException $error) {
            Log::add('Kaar Booking refund check failed: ' . $error->getMessage(), Log::WARNING, 'kaarbooking');

            throw new \DomainException('Razorpay did not answer. Try again in a few minutes.');
        }

        $refund['status'] === 'created' ? $this->send($refundId, $actorId) : throw new \DomainException('Razorpay does not list this refund yet. Try again later.');
    }

    /**
     * Takes a refund event. Safe to call any number of times and in any order.
     * A refund made on the Razorpay website is recorded here too, so the balance stays right.
     *
     * @param array<string, mixed> $entity
     */
    public function report(array $entity): void
    {
        $id = (string) ($entity['id'] ?? '');
        $payment = $id === '' ? null : $this->db->setQuery(
            "SELECT id, booking_id, currency FROM #__kaar_payments WHERE provider = 'razorpay' AND status = 'captured' AND provider_payment_id = " . $this->db->quote((string) ($entity['payment_id'] ?? '')) . ' ORDER BY id', 0, 1
        )->loadAssoc();

        if (!$payment) {
            Log::add('Kaar Booking ignored refund ' . mb_substr($id, 0, 60) . ' because its payment is not known here.', Log::WARNING, 'kaarbooking');

            return;
        }

        $bookingId = (int) $payment['booking_id'];
        $refundId = $this->bookings->transactional(function () use ($bookingId, $payment, $entity, $id): int {
            $booking = $this->bookings->lock($bookingId);
            $known = (int) $this->db->setQuery(
                'SELECT id FROM #__kaar_refunds WHERE payment_id = ' . (int) $payment['id'] . ' AND (provider_refund_id = ' . $this->db->quote($id)
                . ' OR idempotency_key = ' . $this->db->quote((string) ($entity['notes']['idempotency_key'] ?? '')) . ')', 0, 1
            )->loadResult();

            if ($known > 0) {
                return $known;
            }

            $minor = (int) ($entity['amount'] ?? 0);

            if ($minor < 1 || strtoupper((string) ($entity['currency'] ?? '')) !== $payment['currency']) {
                throw new \RuntimeException('Refund amount or currency is not valid.');
            }

            $refundId = $this->insert((int) $payment['id'], $id, 'rzp-refund:' . mb_substr($id, 0, 80), $minor, 0, (string) $payment['currency'], 'created', 'Refunded in Razorpay', 0);
            $this->bookings->update($booking, $this->money->sums($booking), 0);
            $this->bookings->history($bookingId, (string) $booking['status'], (string) $booking['status'], 0, 'Refund of ' . Money::format($minor, (string) $payment['currency']) . ' made in Razorpay');

            return $refundId;
        });
        $this->apply($refundId, $entity, 0);
    }

    private function send(int $refundId, int $actorId): void
    {
        $refund = $this->refund($refundId);

        try {
            $entity = $this->gateway->refund((string) $refund['provider_payment_id'], Money::toMinor((string) $refund['amount']), (string) $refund['idempotency_key']);
        } catch (GatewayRefused $error) {
            $this->apply($refundId, ['status' => 'failed', 'reason' => $error->getMessage()], $actorId);

            throw new \DomainException('Razorpay refused the refund: ' . $error->getMessage());
        } catch (\RuntimeException $error) {
            Log::add('Kaar Booking refund has no answer: ' . $error->getMessage(), Log::ERROR, 'kaarbooking');
            $this->bookings->transactional(function () use ($refund, $actorId): void {
                $booking = $this->bookings->lock((int) $refund['booking_id']);

                // An event may have settled the refund in the meantime.
                if ($this->refund((int) $refund['id'])['status'] === 'created') {
                    $this->bookings->update($booking, ['attention_code' => 'refund_unconfirmed', 'attention_details' => 'Razorpay did not answer, so it is not known whether the refund was made. Use "Check refund" under Payments.'], $actorId);
                }
            });

            throw new \DomainException('Razorpay did not answer. The refund is saved. Use "Check refund" in a few minutes; it is never paid twice.');
        }

        $this->apply($refundId, $entity, $actorId);
    }

    /**
     * Moves a refund to the state the provider reports. "Processed" is final whatever arrives later.
     *
     * @param array<string, mixed> $entity
     */
    private function apply(int $refundId, array $entity, int $actorId): void
    {
        $bookingId = (int) $this->refund($refundId)['booking_id'];
        $this->bookings->transactional(function () use ($bookingId, $refundId, $entity, $actorId): void {
            $booking = $this->bookings->lock($bookingId);
            $refund = $this->refund($refundId);
            $status = match ((string) ($entity['status'] ?? '')) {
                'processed' => 'processed',
                'failed', 'reversed' => 'failed',
                default => 'pending',
            };
            $allowed = ['created' => ['pending', 'processed', 'failed'], 'pending' => ['processed', 'failed'], 'failed' => ['processed'], 'processed' => []];

            if (!in_array($status, $allowed[$refund['status']], true)) {
                return;
            }

            $row = (object) ['id' => $refundId, 'status' => $status, 'provider_refund_id' => (string) ($entity['id'] ?? $refund['provider_refund_id']), 'modified' => gmdate('Y-m-d H:i:s')];
            $this->db->updateObject('#__kaar_refunds', $row, 'id');
            $sums = $this->money->sums($booking);
            $amount = Money::format(Money::toMinor((string) $refund['amount']), (string) $refund['currency']);
            $same = (string) $booking['status'];

            if ($status === 'failed') {
                $details = 'The refund of ' . $amount . ' failed' . (isset($entity['reason']) ? ': ' . rtrim((string) $entity['reason'], '.') : '') . '. Send it again or pay the customer another way.';
                $booking = $this->bookings->update($booking, $sums + ['attention_code' => 'refund_failed', 'attention_details' => $details], $actorId);
                $this->bookings->history($bookingId, $same, $same, $actorId, $details);
                $this->notifier->queue($booking, 'booking.payment_attention', 'operator', null, ['refundId' => $refundId]);

                return;
            }

            $booking = $this->bookings->update($booking, $sums + $this->settled($booking, Balance::of($sums + $booking)), $actorId);

            if ($status === 'processed') {
                $this->bookings->history($bookingId, $same, $same, $actorId, 'Refund of ' . $amount . ' completed');
            }

            // The customer hears about it once, when the provider has accepted it.
            if ($refund['status'] !== 'pending') {
                $this->notifier->queue($booking, 'booking.refunded', 'customer', null, ['refundId' => $refundId]);
            }
        });
        $this->notifier->sendFor($bookingId);
    }

    /**
     * Clears the warning that this refund has dealt with.
     *
     * @param array<string, mixed> $booking
     * @return array<string, null>
     */
    private function settled(array $booking, Balance $balance): array
    {
        $done = match ((string) $booking['attention_code']) {
            'refund_due', 'payment_after_close' => $balance->kept() <= 0,
            'duplicate_payment', 'payment_mismatch' => $balance->extra() === 0,
            'refund_unconfirmed', 'refund_failed' => true,
            default => false,
        };

        return $done ? ['attention_code' => null, 'attention_details' => null] : [];
    }

    /** @return array<string, mixed>|null With the payment it belongs to */
    private function refund(int $id): ?array
    {
        return $this->db->setQuery(
            'SELECT r.*, p.booking_id, p.provider, p.provider_payment_id FROM #__kaar_refunds r INNER JOIN #__kaar_payments p ON p.id = r.payment_id WHERE r.id = ' . $id
        )->loadAssoc() ?: null;
    }

    private function insert(int $paymentId, string $providerId, string $key, int $minor, int $reduction, string $currency, string $status, string $reason, int $actorId): int
    {
        $row = (object) [
            'payment_id' => $paymentId, 'provider_refund_id' => $providerId, 'idempotency_key' => $key, 'amount' => Money::toDecimal($minor), 'price_reduction' => Money::toDecimal($reduction),
            'currency' => $currency, 'status' => $status, 'reason' => $reason, 'created_by' => $actorId, 'created' => gmdate('Y-m-d H:i:s'), 'modified' => null,
        ];
        $this->db->insertObject('#__kaar_refunds', $row, 'id');

        return (int) $row->id;
    }
}
