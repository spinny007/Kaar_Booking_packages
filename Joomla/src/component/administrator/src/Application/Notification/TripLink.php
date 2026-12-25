<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Notification;

defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingAccess;
use KaarBooking\Component\KaarBooking\Administrator\Infrastructure\Persistence\BookingRepository;

final class TripLink
{
    public function __construct(private readonly BookingAccess $access, private readonly BookingRepository $bookings)
    {
    }

    /**
     * @param array<string, mixed> $booking
     * @return array{ref: string, e: int, s: string}
     */
    public function query(array $booking): array
    {
        $expires = $this->access->expiresAt($booking);

        return ['ref' => (string) $booking['reference'], 'e' => $expires, 's' => $this->access->sign($booking, $expires)];
    }

    /** @param array<string, mixed> $booking */
    public function url(array $booking): string
    {
        $root = Uri::root();

        // Joomla uses this placeholder when a command-line task does not know the site address.
        if (str_contains($root, 'joomla.invalid')) {
            throw new \RuntimeException('Set the live site URL so booking links can be sent from scheduled tasks.');
        }

        return $root . 'index.php?option=com_kaarbooking&view=trip&' . http_build_query($this->query($booking));
    }

    /** @return array<string, mixed>|null The booking, only when the link is genuine and current */
    public function open(string $reference, int $expires, string $signature): ?array
    {
        $booking = $this->bookings->findByReference($reference);

        return $booking && $this->access->verify($booking, $expires, $signature, time()) ? $booking : null;
    }
}
