<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use PHPUnit\Framework\TestCase;

final class TripTimeTest extends TestCase
{
    public function testFormTimesAreBusinessTimeAndStoredAsUtc(): void
    {
        $time = new TripTime(new \DateTimeZone('Asia/Kolkata'));
        $stored = $time->parse('2027-01-10T09:00')->format(TripTime::SQL);

        self::assertSame('2027-01-10 03:30:00', $stored);
        self::assertSame('2027-01-10T09:00', $time->input($stored));
        self::assertSame('2027-01-10 09:00:00', $time->parse('2027-01-10T09:00:00Z')->format(TripTime::SQL));
    }

    public function testDaysAreCountedInBusinessTime(): void
    {
        $time = new TripTime(new \DateTimeZone('Asia/Kolkata'));

        // 18:00 UTC is 23:30 in India and 19:00 UTC is already the next day.
        self::assertSame(2, $time->days('2027-01-10 18:00:00', '2027-01-10 19:00:00'));
        self::assertSame(1, $time->days('2027-01-10 03:30:00', null));
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['tomorrow'])]
    #[\PHPUnit\Framework\Attributes\TestWith([''])]
    #[\PHPUnit\Framework\Attributes\TestWith(['2027-02-30T10:00'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['2027-13-01T10:00'])]
    public function testRejectsInvalidTimes(string $value): void
    {
        $this->expectException(\DomainException::class);
        (new TripTime(new \DateTimeZone('UTC')))->parse($value);
    }
}
