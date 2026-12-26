<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;

/** Payments and refunds are the record. The sums on the booking are a copy that this class makes from them. */
final class BookingMoney
{
    /** A refund counts from the moment it is saved, so the same money cannot be promised twice. */
    private const RECEIVED = "status IN ('captured', 'verified')";
    private const GIVEN_BACK = "status <> 'failed'";

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * The booking with its sums made again. Call it with the booking locked, after every change to a payment or refund.
     *
     * @param array<string, mixed> $booking
     * @return array{amount_paid: string, amount_refunded: string, price_reduction: string, payment_status: string}
     */
    public function sums(array $booking): array
    {
        $id = (int) $booking['id'];
        $paid = $this->db->setQuery('SELECT COALESCE(SUM(amount), 0) FROM #__kaar_payments WHERE ' . self::RECEIVED . ' AND booking_id = ' . $id)->loadResult();
        $refunds = $this->db->setQuery(
            'SELECT COALESCE(SUM(r.amount), 0) AS amount, COALESCE(SUM(r.price_reduction), 0) AS reduction FROM #__kaar_refunds r INNER JOIN #__kaar_payments p ON p.id = r.payment_id WHERE r.'
            . self::GIVEN_BACK . ' AND p.booking_id = ' . $id
        )->loadAssoc();
        $sums = ['amount_paid' => (string) $paid, 'amount_refunded' => (string) $refunds['amount'], 'price_reduction' => (string) $refunds['reduction']];

        return $sums + ['payment_status' => Balance::of($sums + $booking)->status()];
    }

    /** @return list<array<string, mixed>> Money received, with what is left of each payment to give back */
    public function payments(int $bookingId): array
    {
        return $this->db->setQuery(
            'SELECT p.id, p.provider, p.provider_payment_id, p.amount, p.currency, p.verified_at, p.amount - COALESCE((SELECT SUM(r.amount) FROM #__kaar_refunds r WHERE r.payment_id = p.id AND r.' . self::GIVEN_BACK
            . '), 0) AS refundable FROM #__kaar_payments p WHERE p.' . self::RECEIVED . ' AND p.booking_id = ' . $bookingId . ' ORDER BY p.id'
        )->loadAssocList() ?: [];
    }

    /** @return list<array<string, mixed>> */
    public function refunds(int $bookingId): array
    {
        return $this->db->setQuery(
            'SELECT r.*, p.provider FROM #__kaar_refunds r INNER JOIN #__kaar_payments p ON p.id = r.payment_id WHERE p.booking_id = ' . $bookingId . ' ORDER BY r.id'
        )->loadAssocList() ?: [];
    }

    /** @return array<string, mixed>|null */
    public function invoice(int $bookingId): ?array
    {
        return $this->db->setQuery('SELECT * FROM #__kaar_invoices WHERE booking_id = ' . $bookingId)->loadAssoc() ?: null;
    }
}
