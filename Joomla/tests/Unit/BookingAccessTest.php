<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingAccess;
use PHPUnit\Framework\TestCase;

final class BookingAccessTest extends TestCase
{
    public function testLinkOpensOnlyItsOwnBookingUntilItExpires(): void
    {
        $access = new BookingAccess('test-secret');
        $booking = ['reference' => 'KAAR-1', 'access_nonce' => str_repeat('a', 32), 'departure_at' => '2027-01-10 03:30:00', 'return_at' => null];
        $expires = $access->expiresAt($booking);
        $signature = $access->sign($booking, $expires);

        self::assertSame('2027-02-09 03:30:00', gmdate('Y-m-d H:i:s', $expires));
        self::assertTrue($access->verify($booking, $expires, $signature, $expires));
        self::assertFalse($access->verify($booking, $expires, $signature, $expires + 1), 'expired');
        self::assertFalse($access->verify($booking, $expires + 86400, $signature, $expires), 'changed expiry');
        self::assertFalse($access->verify(['reference' => 'KAAR-2'] + $booking, $expires, $signature, $expires), 'other booking');
        self::assertFalse($access->verify(['access_nonce' => str_repeat('b', 32)] + $booking, $expires, $signature, $expires), 'revoked');
        self::assertFalse($access->verify(['access_nonce' => null] + $booking, $expires, $signature, $expires), 'no key');
        self::assertFalse((new BookingAccess('other'))->verify($booking, $expires, $signature, $expires), 'other site');
    }
}
