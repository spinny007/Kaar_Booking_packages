<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

/** Signs the link that lets a customer open one booking without an account. */
final class BookingAccess
{
    private const DAYS_AFTER_TRIP = 30;

    public function __construct(private readonly string $secret)
    {
        if ($secret === '') {
            throw new \LogicException('A site secret is required to sign booking links.');
        }
    }

    /** @param array<string, mixed> $booking */
    public function expiresAt(array $booking): int
    {
        $end = (string) (($booking['return_at'] ?? null) ?: $booking['departure_at']);

        return (new \DateTimeImmutable($end, new \DateTimeZone('UTC')))->modify('+' . self::DAYS_AFTER_TRIP . ' days')->getTimestamp();
    }

    /** @param array<string, mixed> $booking */
    public function sign(array $booking, int $expires): string
    {
        $nonce = (string) ($booking['access_nonce'] ?? '');

        if ($nonce === '') {
            throw new \LogicException('The booking has no access key.');
        }

        // Changing access_nonce revokes every link issued for the booking.
        return hash_hmac('sha256', implode('|', ['kaar-trip-link', (string) $booking['reference'], $nonce, $expires]), $this->secret);
    }

    /** @param array<string, mixed> $booking */
    public function verify(array $booking, int $expires, string $signature, int $now): bool
    {
        return $expires >= $now
            && (string) ($booking['access_nonce'] ?? '') !== ''
            && hash_equals($this->sign($booking, $expires), $signature);
    }

    public static function newNonce(): string
    {
        return bin2hex(random_bytes(16));
    }
}
