<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Payment;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use KaarBooking\Component\KaarBooking\Administrator\Application\Notification\BookingNotifier;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Invoice;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingMoney;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/** Issues one numbered invoice for a completed trip. Everything on it is copied, so later changes never alter it. */
final class IssueInvoice
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly BookingRepository $bookings,
        private readonly BookingMoney $money,
        private readonly BookingNotifier $notifier,
        private readonly TripTime $time,
        private readonly Registry $params
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->text('invoice_seller_name') !== '' && $this->text('invoice_seller_address') !== '';
    }

    /** @param array{name?: string, address?: string, taxId?: string} $buyer */
    public function execute(int $bookingId, array $buyer, int $actorId, ?int $version = null): void
    {
        if (!$this->isConfigured()) {
            throw new \DomainException('Enter your business name and address in Options, Invoices.');
        }

        $buyer = ['name' => mb_substr(trim($buyer['name'] ?? ''), 0, 190), 'address' => mb_substr(trim($buyer['address'] ?? ''), 0, 500), 'taxId' => strtoupper(mb_substr(trim($buyer['taxId'] ?? ''), 0, 30))];

        if ($buyer['name'] === '') {
            throw new \DomainException('Enter the name for the invoice.');
        }

        $this->bookings->transactional(function () use ($bookingId, $buyer, $actorId, $version): void {
            $booking = $this->bookings->lock($bookingId, $version);

            if ($booking['status'] !== 'completed') {
                throw new \DomainException('An invoice can be issued after the trip is completed.');
            }

            if ($this->money->invoice($bookingId)) {
                throw new \DomainException('This booking already has an invoice.');
            }

            $balance = Balance::of($booking);
            $amounts = Invoice::amounts(json_decode((string) $booking['pricing_snapshot'], true) ?: [], $balance->total, $balance->reduction);
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $local = $this->time->local($now->format(TripTime::SQL));
            $number = $this->nextNumber(Invoice::series($this->text('invoice_prefix') ?: 'INV', $local, max(1, min(12, (int) $this->params->get('invoice_first_month', 4)))));
            $snapshot = [
                'version' => 1, 'number' => $number, 'issuedOn' => $local->format('Y-m-d'), 'currency' => (string) $booking['currency'],
                'seller' => ['name' => $this->text('invoice_seller_name'), 'address' => $this->text('invoice_seller_address'), 'taxId' => $this->text('invoice_seller_tax_id')],
                'buyer' => $buyer, 'serviceCode' => $this->text('invoice_service_code'), 'note' => $this->text('invoice_note'),
                'trip' => [
                    'reference' => (string) $booking['reference'], 'origin' => (string) $booking['origin_text'], 'destination' => (string) $booking['destination_text'],
                    'departure' => $this->time->local((string) $booking['departure_at'])->format('Y-m-d'),
                ],
            ] + $amounts;
            $row = (object) [
                'booking_id' => $bookingId, 'invoice_number' => $number, 'snapshot_json' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'total_amount' => Money::toDecimal($amounts['totalMinor']), 'currency' => $booking['currency'], 'issued_at' => $now->format(TripTime::SQL), 'created' => $now->format(TripTime::SQL),
            ];
            $this->db->insertObject('#__kaar_invoices', $row, 'id');
            $booking = $this->bookings->update($booking, [], $actorId);
            $this->bookings->history($bookingId, 'completed', 'completed', $actorId, 'Invoice ' . $number . ' issued');
            $this->bookings->audit($bookingId, $actorId, 'booking.invoice_issued', ['invoiceId' => (int) $row->id]);
            $this->notifier->queue($booking, 'booking.invoiced', 'customer');
        });
        $this->notifier->sendFor($bookingId);
    }

    /** Runs in the transaction that saves the invoice, so a number is never used twice and none is skipped. */
    private function nextNumber(string $series): string
    {
        $key = $this->db->quote($series);
        $this->db->setQuery('INSERT INTO #__kaar_invoice_counters (series, last_number) VALUES (' . $key . ', 1) ON DUPLICATE KEY UPDATE last_number = last_number + 1')->execute();

        return Invoice::number($series, (int) $this->db->setQuery('SELECT last_number FROM #__kaar_invoice_counters WHERE series = ' . $key)->loadResult());
    }

    private function text(string $name): string
    {
        return trim((string) $this->params->get($name, ''));
    }
}
