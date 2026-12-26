<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Notification;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Language;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

/**
 * Queues messages in the same transaction as the booking change, then sends them after it commits.
 * The queue holds identifiers only. Names, addresses and links are read when the message is sent.
 */
final class BookingNotifier
{
    private const MAX_ATTEMPTS = 8;

    /** @param \Closure(): MailerFactoryInterface $mailers */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly BookingRepository $bookings,
        private readonly TripLink $links,
        private readonly TripTime $time,
        private readonly Registry $params,
        private readonly Language $language,
        private readonly \Closure $mailers,
        private readonly string $defaultOperatorEmail
    ) {
    }

    /**
     * @param array<string, mixed> $booking
     * @param array{paymentId?: int, refundId?: int} $about The payment or refund whose amount the message names
     */
    public function queue(array $booking, string $event, string $audience, ?int $driverId = null, array $about = []): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $row = (object) [
            'user_id' => null, 'channel' => 'email', 'event_type' => $event, 'subject_type' => 'booking', 'subject_id' => (int) $booking['id'],
            'payload_json' => json_encode(['audience' => $audience, 'driverId' => $driverId] + $about, JSON_THROW_ON_ERROR),
            'dedupe_key' => null, 'status' => 'queued', 'attempts' => 0, 'available_at' => $now, 'sent_at' => null, 'last_error' => null, 'created' => $now,
        ];
        $this->db->insertObject('#__kaar_notifications', $row, 'id');
    }

    /** Sends what is waiting for one booking. A mail failure never undoes the booking change. */
    public function sendFor(int $bookingId): void
    {
        try {
            $this->send("subject_type = 'booking' AND subject_id = " . $bookingId, 10);
        } catch (\Throwable $error) {
            Log::add('Kaar Booking message sending failed: ' . $error->getMessage(), Log::ERROR, 'kaarbooking');
        }
    }

    /** @return int Number of messages sent */
    public function sendDue(int $limit = 50): int
    {
        return $this->send('1 = 1', $limit);
    }

    public function retry(int $bookingId): void
    {
        $this->db->setQuery(
            "UPDATE #__kaar_notifications SET status = 'queued', attempts = 0, available_at = " . $this->db->quote(gmdate('Y-m-d H:i:s'))
            . " WHERE subject_type = 'booking' AND subject_id = " . $bookingId . " AND status IN ('queued', 'failed', 'no_address')"
        )->execute();
        $this->sendFor($bookingId);
    }

    private function send(string $where, int $limit): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $rows = $this->db->setQuery(
            'SELECT * FROM #__kaar_notifications WHERE ' . $where . " AND channel = 'email' AND status IN ('queued', 'sending') AND available_at <= " . $this->db->quote($now) . ' ORDER BY id',
            0,
            $limit
        )->loadAssocList() ?: [];
        $sent = 0;

        foreach ($rows as $row) {
            if (!$this->claim($row)) {
                continue;
            }

            $attempts = (int) $row['attempts'] + 1;

            try {
                $status = $this->deliver($row);
                $sent += $status === 'sent' ? 1 : 0;
                $this->finish((int) $row['id'], ['status' => $status, 'sent_at' => $status === 'sent' ? gmdate('Y-m-d H:i:s') : null, 'last_error' => null]);
            } catch (\Throwable $error) {
                $delay = min(720, 2 ** $attempts);
                $this->finish((int) $row['id'], [
                    'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'queued',
                    'available_at' => gmdate('Y-m-d H:i:s', time() + $delay * 60),
                    'last_error' => mb_substr($error->getMessage(), 0, 500),
                ]);
            }
        }

        return $sent;
    }

    /**
     * Takes one message so two processes cannot both send it. A process that dies frees it after ten minutes.
     *
     * @param array<string, mixed> $row
     */
    private function claim(array $row): bool
    {
        $this->db->setQuery(
            "UPDATE #__kaar_notifications SET status = 'sending', attempts = attempts + 1, available_at = " . $this->db->quote(gmdate('Y-m-d H:i:s', time() + 600))
            . ' WHERE id = ' . (int) $row['id'] . ' AND attempts = ' . (int) $row['attempts'] . ' AND status = ' . $this->db->quote((string) $row['status'])
        )->execute();

        return $this->db->getAffectedRows() === 1;
    }

    /** @param array<string, mixed> $fields */
    private function finish(int $id, array $fields): void
    {
        $row = (object) (['id' => $id] + $fields);
        $this->db->updateObject('#__kaar_notifications', $row, 'id', true);
    }

    /** @param array<string, mixed> $row */
    private function deliver(array $row): string
    {
        $payload = json_decode((string) $row['payload_json'], true) ?: [];

        if ($row['subject_type'] === 'booking') {
            $booking = $this->bookings->find((int) $row['subject_id']);

            if (!$booking || $this->isOutdated((string) $row['event_type'], $booking)) {
                return 'skipped';
            }

            $audience = (string) ($payload['audience'] ?? '');
            $driver = $this->driver((int) ($payload['driverId'] ?? 0));
            $recipient = match ($audience) {
                'customer' => (string) $booking['customer_email'],
                'driver' => (string) ($driver['address'] ?? ''),
                'operator' => $this->operatorEmail(),
                default => '',
            };
            $key = strtoupper(str_replace('.', '_', (string) $row['event_type'])) . '_' . strtoupper($audience);

            return $this->mail($recipient, $key, $this->bookingValues($booking, $audience, $payload));
        }

        if ($row['event_type'] === 'compliance.expiry_reminder') {
            $driver = $row['subject_type'] === 'driver' ? $this->driver((int) $row['subject_id']) : null;
            $name = $driver['display_name'] ?? $this->db->setQuery('SELECT registration_number FROM #__kaar_vehicles WHERE id = ' . (int) $row['subject_id'])->loadResult();

            return $this->mail($this->operatorEmail(), 'COMPLIANCE_EXPIRY_REMINDER', [
                '{SUBJECT}' => (string) $name,
                '{DOCUMENT}' => str_replace('_', ' ', (string) ($payload['documentType'] ?? '')),
                '{DATE}' => (string) ($payload['expiresOn'] ?? ''),
            ]);
        }

        return 'skipped';
    }

    /** @param array<string, mixed> $booking */
    private function isOutdated(string $event, array $booking): bool
    {
        $closed = in_array($booking['status'], ['cancelled', 'rejected'], true);

        return match ($event) {
            'booking.cancelled', 'booking.customer_cancelled', 'driver.released', 'booking.payment_attention', 'booking.refunded', 'booking.invoiced' => false,
            'booking.quoted' => $booking['status'] !== 'pending_payment',
            default => $closed,
        };
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $payload
     * @return array<string, string>
     */
    private function bookingValues(array $booking, string $audience, array $payload): array
    {
        $resources = $this->bookings->resources((int) $booking['id']);
        $driver = $this->driver($resources['driver'] ?? 0);
        $vehicle = isset($resources['vehicle'])
            ? $this->db->setQuery('SELECT registration_number, make, model FROM #__kaar_vehicles WHERE id = ' . $resources['vehicle'])->loadAssoc()
            : null;
        $quote = $this->bookings->activeQuote((int) $booking['id']);

        return [
            '{REFERENCE}' => (string) $booking['reference'],
            '{CUSTOMER}' => (string) $booking['customer_name'],
            '{CUSTOMER_PHONE}' => (string) $booking['customer_phone'],
            '{FROM}' => (string) $booking['origin_text'],
            '{TO}' => (string) ($booking['destination_text'] ?: $booking['origin_text']),
            '{DEPARTURE}' => $this->time->display((string) $booking['departure_at'], 'l j F Y, g:i a T'),
            '{PASSENGERS}' => (string) (int) $booking['passengers'],
            '{TOTAL}' => Money::format(Money::toMinor((string) $booking['total_amount']), (string) $booking['currency']),
            '{AMOUNT}' => $this->amount($booking, $payload),
            '{MONEY}' => $this->moneyText($booking),
            '{QUOTE_EXPIRES}' => $quote ? $this->time->display((string) $quote['expires_at'], 'l j F Y, g:i a T') : '',
            '{VEHICLE}' => $vehicle ? trim($vehicle['make'] . ' ' . $vehicle['model'] . ', ' . $vehicle['registration_number'], ' ,') : '-',
            '{DRIVER}' => $driver ? trim($driver['display_name'] . ', ' . $driver['phone'], ' ,') : '-',
            '{WARNING}' => (string) $booking['attention_details'],
            // The payment link belongs to the customer and must not reach anyone else.
            '{LINK}' => $audience === 'customer' ? $this->links->url($booking) : '',
        ];
    }

    /**
     * The payment or refund the message is about.
     *
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $payload
     */
    private function amount(array $booking, array $payload): string
    {
        [$table, $id] = isset($payload['refundId']) ? ['#__kaar_refunds', (int) $payload['refundId']] : ['#__kaar_payments', (int) ($payload['paymentId'] ?? 0)];
        $amount = $this->db->setQuery('SELECT amount FROM ' . $table . ' WHERE id = ' . $id)->loadResult();

        return Money::format($amount === null ? Balance::of($booking)->kept() : Money::toMinor((string) $amount), (string) $booking['currency']);
    }

    /** @param array<string, mixed> $booking One sentence on what is to pay now, or still to pay */
    private function moneyText(array $booking): string
    {
        $this->language->load('com_kaarbooking', JPATH_ADMINISTRATOR);
        $balance = Balance::of($booking);
        $format = static fn (int $minor): string => Money::format($minor, (string) $booking['currency']);

        return match (true) {
            !Balance::collects((string) $booking['status']) => '',
            $balance->due() === 0 => $this->language->_('COM_KAARBOOKING_MAIL_MONEY_PAID'),
            $booking['status'] === 'pending_payment' && $balance->dueToConfirm() < $balance->due() && $balance->dueToConfirm() > 0
                => sprintf($this->language->_('COM_KAARBOOKING_MAIL_MONEY_DEPOSIT'), $format($balance->dueToConfirm()), $format($balance->due() - $balance->dueToConfirm())),
            $balance->kept() > 0 => sprintf($this->language->_('COM_KAARBOOKING_MAIL_MONEY_BALANCE'), $format($balance->due())),
            default => sprintf($this->language->_('COM_KAARBOOKING_MAIL_MONEY_FULL'), $format($balance->due())),
        };
    }

    /** @param array<string, string> $values */
    private function mail(string $recipient, string $key, array $values): string
    {
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return 'no_address';
        }

        $this->language->load('com_kaarbooking', JPATH_ADMINISTRATOR);
        $subject = strtr($this->language->_('COM_KAARBOOKING_MAIL_' . $key . '_SUBJECT'), $values);
        $body = strtr($this->language->_('COM_KAARBOOKING_MAIL_' . $key . '_BODY'), $values);
        $mailer = ($this->mailers)()->createMailer();
        $mailer->addRecipient($recipient);
        $mailer->setSubject(preg_replace('/[\r\n]+/', ' ', $subject));
        $mailer->setBody($body);
        $mailer->isHtml(false);

        if ($mailer->Send() !== true) {
            throw new \RuntimeException('The mail server did not accept the message.');
        }

        return 'sent';
    }

    private function operatorEmail(): string
    {
        return trim((string) $this->params->get('operator_email', '')) ?: $this->defaultOperatorEmail;
    }

    /** @return array<string, mixed>|null */
    private function driver(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        return $this->db->setQuery(
            "SELECT d.display_name, d.phone, COALESCE(NULLIF(d.email, ''), u.email, '') AS address FROM #__kaar_drivers d LEFT JOIN #__users u ON u.id = d.user_id WHERE d.id = " . $id
        )->loadAssoc() ?: null;
    }
}
