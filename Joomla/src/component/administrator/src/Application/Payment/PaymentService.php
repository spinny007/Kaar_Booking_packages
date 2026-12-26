<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Payment;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\PaymentGatewayInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingMoney;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/** Records money for the website, API, webhook and operator. A payment never confirms a booking. */
final class PaymentService
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly BookingRepository $bookings,
        private readonly BookingMoney $money,
        private readonly BookingNotifier $notifier,
        private readonly PaymentGatewayInterface $gateway,
        private readonly Registry $params
    ) {
    }

    public function onlineAvailable(): bool
    {
        return $this->params->get('payment_provider', 'razorpay') === 'razorpay' && $this->gateway->isConfigured();
    }

    /**
     * @param array<string, mixed> $booking
     * @param string $choice One of the amounts in Balance::choices(), or empty for the usual one
     * @return array{keyId: string, orderId: string, amount: int, currency: string, bookingReference: string}
     */
    public function startOnline(array $booking, string $choice = ''): array
    {
        if (!$this->onlineAvailable()) {
            throw new \DomainException('Online payment is not available. Contact us to pay another way.');
        }

        $quote = $this->bookings->activeQuote((int) $booking['id']);
        $choices = Balance::choices($booking, $quote, gmdate('Y-m-d H:i:s'));

        if (!$choices) {
            throw new \DomainException($booking['status'] === BookingStatus::PendingPayment->value && $quote
                ? 'This quote has expired. Contact us for a new one.'
                : 'This booking is not waiting for a payment.');
        }

        $minor = $choice === '' ? reset($choices) : ($choices[$choice] ?? throw new \DomainException('This amount can no longer be paid. Check the booking and try again.'));
        $balance = Balance::of($booking);

        // The key includes the quote and amount, so a new price can never reuse an order for the old price.
        // What was paid before is part of it too: a deposit of half the price must not share its order with the other half.
        $key = 'rzp-order:' . (int) $booking['id'] . ':' . (int) ($quote['id'] ?? 0) . ':' . $minor . ($balance->paid > 0 ? ':' . $balance->paid . ':' . $balance->refunded : '');
        $orderId = $this->orderId($key);

        if ($orderId === '') {
            $orderId = (string) ($this->gateway->createOrder((string) $booking['reference'], $key, $minor, (string) $booking['currency'])['id'] ?? '');

            if ($orderId === '') {
                throw new \RuntimeException('The payment provider did not create an order.');
            }

            try {
                $this->insert((int) $booking['id'], 'razorpay', $orderId, '', $key, Money::toDecimal($minor), (string) $booking['currency'], 'created');
            } catch (\Throwable $error) {
                // Two clicks can race. The first saved order wins and the unused one expires at Razorpay.
                $orderId = $this->orderId($key) ?: throw $error;
            }
        }

        return [
            'keyId' => $this->gateway->publicKey(),
            'orderId' => $orderId,
            'amount' => $minor,
            'currency' => (string) $booking['currency'],
            'bookingReference' => (string) $booking['reference'],
        ];
    }

    /** Checks the signed browser response against Razorpay before recording it. */
    public function completeCheckout(int $bookingId, string $orderId, string $paymentId, string $signature, int $actorId): void
    {
        $payment = $this->paymentByOrder($orderId);

        if (!$payment || (int) $payment['booking_id'] !== $bookingId) {
            throw new \DomainException('Payment order not found.');
        }

        if (!$this->gateway->verifyCheckout($orderId, $paymentId, $signature)) {
            throw new \DomainException('The payment could not be verified.');
        }

        $remote = $this->gateway->fetchPayment($paymentId);

        if (($remote['order_id'] ?? '') !== $orderId || ($remote['status'] ?? '') !== 'captured') {
            throw new \DomainException('The payment is still being processed. This page updates when it completes.');
        }

        $this->recordCapture($orderId, $paymentId, (int) ($remote['amount'] ?? 0), (string) ($remote['currency'] ?? ''), $actorId);
    }

    /** Empty when the order is not known. */
    public function bookingReference(string $orderId): string
    {
        $payment = $this->paymentByOrder($orderId);

        return $payment ? (string) ($this->bookings->find((int) $payment['booking_id'])['reference'] ?? '') : '';
    }

    public function knowsOrder(string $orderId): bool
    {
        return $this->paymentByOrder($orderId) !== null;
    }

    /** Safe to call any number of times for the same payment, in any order. */
    public function recordCapture(string $orderId, string $paymentId, int $minorAmount, string $currency, int $actorId = 0): void
    {
        $known = $this->paymentByOrder($orderId);

        if (!$known || $paymentId === '') {
            throw new \RuntimeException('Captured payment does not match a known order.');
        }

        $bookingId = (int) $known['booking_id'];
        $this->bookings->transactional(function () use ($bookingId, $orderId, $paymentId, $minorAmount, $currency, $actorId): void {
            $booking = $this->bookings->lock($bookingId);
            $payment = $this->paymentByOrder($orderId, true);

            if ($minorAmount !== Money::toMinor($payment['amount']) || strtoupper($currency) !== strtoupper((string) $payment['currency'])) {
                throw new \RuntimeException('Captured payment amount or currency does not match.');
            }

            if ($payment['provider_payment_id'] === $paymentId) {
                return;
            }

            $now = gmdate('Y-m-d H:i:s');

            $rowId = (int) $payment['id'];
            $again = $payment['status'] === 'captured';

            if ($again) {
                $key = 'rzp-extra:' . mb_substr($paymentId, 0, 80);

                if ($this->db->setQuery('SELECT COUNT(*) FROM #__kaar_payments WHERE idempotency_key = ' . $this->db->quote($key))->loadResult()) {
                    return;
                }

                // The order id stays on the first payment only, so a lookup by order is unambiguous.
                $rowId = $this->insert($bookingId, 'razorpay', '', $paymentId, $key, $payment['amount'], (string) $payment['currency'], 'captured');
            } else {
                $row = (object) ['id' => $rowId, 'provider_payment_id' => $paymentId, 'status' => 'captured', 'verified_at' => $now, 'modified' => $now];
                $this->db->updateObject('#__kaar_payments', $row, 'id');
            }

            $this->receive($booking, $minorAmount, $rowId, 'Online payment received', $actorId, true, $again);
        });
        $this->notifier->sendFor($bookingId);
    }

    /**
     * Records money that an operator has checked, such as a UPI or bank transfer or cash.
     *
     * @param int|null $minorAmount Null for the amount that is due now
     */
    public function recordManual(int $bookingId, string $reference, int $actorId, ?int $version = null, ?int $minorAmount = null): void
    {
        $reference = mb_substr(trim($reference), 0, 190);

        if ($reference === '') {
            throw new \DomainException('Enter the payment reference.');
        }

        $this->bookings->transactional(function () use ($bookingId, $reference, $actorId, $version, $minorAmount): void {
            $booking = $this->bookings->lock($bookingId, $version);
            $balance = Balance::of($booking);

            if (!Balance::collects((string) $booking['status']) || $balance->due() < 1) {
                throw new \DomainException('This booking is not waiting for a payment.');
            }

            $minorAmount ??= $booking['status'] === BookingStatus::PendingPayment->value && $balance->dueToConfirm() > 0 ? $balance->dueToConfirm() : $balance->due();

            if ($minorAmount < 1 || $minorAmount > $balance->due()) {
                throw new \DomainException('Enter an amount up to ' . Money::format($balance->due(), (string) $booking['currency']) . '.');
            }

            $used = $this->db->setQuery(
                'SELECT b.reference FROM #__kaar_payments p INNER JOIN #__kaar_bookings b ON b.id = p.booking_id WHERE p.provider = ' . $this->db->quote('manual')
                . ' AND p.provider_payment_id = ' . $this->db->quote($reference)
            )->loadResult();

            if ($used) {
                throw new \DomainException('This payment reference is already recorded on booking ' . $used . '.');
            }

            $rowId = $this->insert($bookingId, 'manual', '', $reference, 'manual:' . hash('sha256', $reference), Money::toDecimal($minorAmount), (string) $booking['currency'], 'verified');
            $this->receive($booking, $minorAmount, $rowId, 'Payment recorded: ' . $reference, $actorId, false, false);
            $this->bookings->audit($bookingId, $actorId, 'booking.manual_payment_recorded', ['paymentId' => $rowId]);
        });
        $this->notifier->sendFor($bookingId);
    }

    /**
     * Decides what a payment that was just saved means for the booking.
     *
     * @param array<string, mixed> $booking The booking as it was before the payment
     * @param bool $again The customer had already paid the same order
     */
    private function receive(array $booking, int $minorAmount, int $paymentRowId, string $reason, int $actorId, bool $online, bool $again): void
    {
        $before = Balance::of($booking);
        $sums = $this->money->sums($booking);
        $after = Balance::of($sums + $booking);
        $reason .= ' (' . Money::format($minorAmount, (string) $booking['currency']) . ')';
        $ids = ['paymentId' => $paymentRowId];
        $waiting = $booking['status'] === BookingStatus::PendingPayment->value;
        $enough = $waiting && $after->dueToConfirm() === 0;
        $problem = match (true) {
            !Balance::collects((string) $booking['status']) => ['payment_after_close', 'A payment arrived after this booking was closed. Refund it, then mark this as handled.'],
            $again || ($minorAmount > $before->due() && $before->kept() > 0) => ['duplicate_payment', 'The customer paid more than once. Refund the extra payment, then mark this as handled.'],
            $minorAmount > $before->due() || ($online && $waiting && !$enough) => ['payment_mismatch', 'The customer paid an earlier price. Agree the difference or refund it, then mark this as handled.'],
            default => null,
        };
        $fields = $sums + ($problem ? ['attention_code' => $problem[0], 'attention_details' => $problem[1]] : []);

        if ($enough) {
            $booking = $this->bookings->transition($booking, BookingStatus::PaidPendingConfirmation, $actorId, $reason, $fields);
            $this->notifier->queue($booking, 'booking.paid', 'customer', null, $ids);
        } else {
            $booking = $this->bookings->update($booking, $fields, $actorId);
            $this->bookings->history((int) $booking['id'], (string) $booking['status'], (string) $booking['status'], $actorId, $reason);
            $problem || $this->notifier->queue($booking, 'booking.payment_received', 'customer', null, $ids);
        }

        if ($problem) {
            $this->bookings->history((int) $booking['id'], (string) $booking['status'], (string) $booking['status'], $actorId, $problem[1]);
            $this->notifier->queue($booking, 'booking.payment_attention', 'operator', null, $ids);
        } elseif ($enough || $online) {
            $this->notifier->queue($booking, $enough ? 'booking.paid' : 'booking.payment_received', 'operator', null, $ids);
        }
    }

    private function orderId(string $key): string
    {
        return (string) $this->db->setQuery('SELECT provider_order_id FROM #__kaar_payments WHERE idempotency_key = ' . $this->db->quote($key))->loadResult();
    }

    /** @return array<string, mixed>|null */
    private function paymentByOrder(string $orderId, bool $lock = false): ?array
    {
        if ($orderId === '') {
            return null;
        }

        return $this->db->setQuery(
            'SELECT * FROM #__kaar_payments WHERE provider = ' . $this->db->quote('razorpay') . ' AND provider_order_id = ' . $this->db->quote($orderId) . ($lock ? ' FOR UPDATE' : '')
        )->loadAssoc() ?: null;
    }

    private function insert(int $bookingId, string $provider, string $orderId, string $paymentId, string $key, string $amount, string $currency, string $status): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $row = (object) [
            'booking_id' => $bookingId, 'provider' => $provider, 'provider_order_id' => $orderId, 'provider_payment_id' => $paymentId,
            'idempotency_key' => $key, 'amount' => $amount, 'currency' => $currency, 'status' => $status,
            'verified_at' => $status === 'created' ? null : $now, 'created' => $now, 'modified' => null,
        ];
        $this->db->insertObject('#__kaar_payments', $row, 'id');

        return (int) $row->id;
    }
}
