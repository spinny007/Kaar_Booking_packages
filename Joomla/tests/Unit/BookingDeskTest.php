<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\CancelByCustomer;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingQueue;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\Schedule;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingDeskTest extends TestCase
{
    public function testEveryStatusIsInOneQueueOrFinished(): void
    {
        $open = [];

        foreach ([BookingQueue::Action, BookingQueue::Waiting, BookingQueue::Ready] as $queue) {
            foreach ($queue->statuses() as $status) {
                $open[] = $status->value;
            }
        }

        self::assertSame($open, array_unique($open));
        self::assertEqualsCanonicalizing(
            ['draft', 'completed', 'rejected', 'cancelled', 'no_show'],
            array_values(array_diff(array_column(BookingQueue::All->statuses(), 'value'), $open))
        );
    }

    public function testAWarningMovesABookingToTheActionQueue(): void
    {
        self::assertStringContainsString('b.attention_code IS NOT NULL OR', BookingQueue::Action->condition('b'));
        self::assertStringContainsString('b.attention_code IS NULL AND', BookingQueue::Ready->condition('b'));
    }

    public function testATripFillsEachDayItTouchesInBusinessTime(): void
    {
        // 18:00 on the 1st to 09:30 on the 3rd in India.
        $plan = $this->lay([self::trip(1, '2027-03-01 12:30:00', '2027-03-03 04:00:00')]);

        self::assertSame([1, 1, 1, 0], array_map('count', $plan['days']));
        self::assertSame([false, true, true], [$plan['days'][0][0]['continues'], $plan['days'][1][0]['continues'], $plan['days'][2][0]['continues']]);
        self::assertSame([], $plan['conflicts']);
    }

    public function testATripWithoutReturnHoldsTheVehicleForOneDay(): void
    {
        $plan = $this->lay([self::trip(1, '2027-03-01 04:00:00', null), self::trip(2, '2027-03-02 03:59:00', '2027-03-02 10:00:00')]);
        self::assertSame([1, 2], $plan['conflicts']);

        $plan = $this->lay([self::trip(1, '2027-03-01 04:00:00', null), self::trip(2, '2027-03-02 04:00:00', '2027-03-02 10:00:00')]);
        self::assertSame([], $plan['conflicts']);
    }

    public function testCompletedTripsDoNotConflict(): void
    {
        self::assertSame([], $this->lay([self::trip(1, '2027-03-01 04:00:00', null, 'completed'), self::trip(2, '2027-03-01 05:00:00', null)])['conflicts']);
    }

    #[DataProvider('cancellations')]
    public function testWhatACustomerCanCancel(string $expected, string $status, string $payment, ?string $attention, string $departure): void
    {
        self::assertSame($expected, CancelByCustomer::option(['status' => $status, 'payment_status' => $payment, 'attention_code' => $attention, 'departure_at' => $departure], '2027-03-01 00:00:00'));
    }

    /** @return iterable<string, array{string, string, string, string|null, string}> */
    public static function cancellations(): iterable
    {
        $later = '2027-03-05 00:00:00';
        yield 'new request' => ['cancel', 'pending_admin_review', 'unpaid', null, $later];
        yield 'quoted and unpaid' => ['cancel', 'pending_payment', 'unpaid', null, $later];
        yield 'paid' => ['request', 'paid_pending_confirmation', 'paid', null, $later];
        yield 'price raised after a deposit' => ['request', 'pending_payment', 'part_paid', null, $later];
        yield 'refunded in full' => ['cancel', 'pending_payment', 'refunded', null, $later];
        yield 'vehicle assigned' => ['request', 'allocated', 'paid', null, $later];
        yield 'papers warning is not the customer\'s problem' => ['request', 'allocated', 'paid', 'resource_non_compliant', $later];
        yield 'already asked' => ['', 'allocated', 'paid', 'cancel_requested', $later];
        yield 'payment problem' => ['', 'pending_payment', 'unpaid', 'payment_mismatch', $later];
        yield 'on the road' => ['', 'in_progress', 'paid', null, $later];
        yield 'after departure' => ['', 'pending_payment', 'unpaid', null, '2027-03-01 00:00:00'];
        yield 'finished' => ['', 'completed', 'paid', null, $later];
    }

    /**
     * @param list<array<string, mixed>> $trips
     * @return array<string, mixed>
     */
    private function lay(array $trips): array
    {
        $time = new TripTime(new \DateTimeZone('Asia/Kolkata'));

        return (new Schedule($time))->lay($trips, new \DateTimeImmutable('2027-03-01 00:00', new \DateTimeZone('Asia/Kolkata')), 4);
    }

    /** @return array<string, mixed> */
    private static function trip(int $id, string $departure, ?string $return, string $status = 'allocated'): array
    {
        return ['id' => $id, 'departure_at' => $departure, 'return_at' => $return, 'status' => $status];
    }
}
