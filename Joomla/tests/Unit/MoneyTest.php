<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Invoice;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\PriceCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    /** @param array{int, int, int, int, int, string} $expected kept, due, extra, due to confirm, price, status */
    #[DataProvider('balances')]
    public function testBalance(array $expected, Balance $balance): void
    {
        self::assertSame($expected, [$balance->kept(), $balance->due(), $balance->extra(), $balance->dueToConfirm(), $balance->price(), $balance->status()]);
    }

    /** @return iterable<string, array{array<int, int|string>, Balance}> */
    public static function balances(): iterable
    {
        yield 'nothing paid' => [[0, 10000, 0, 10000, 10000, 'unpaid'], new Balance(10000)];
        yield 'deposit asked' => [[0, 10000, 0, 3000, 10000, 'unpaid'], new Balance(10000, 3000)];
        yield 'deposit paid' => [[3000, 7000, 0, 0, 10000, 'part_paid'], new Balance(10000, 3000, 3000)];
        yield 'half of the deposit' => [[1500, 8500, 0, 1500, 10000, 'part_paid'], new Balance(10000, 3000, 1500)];
        yield 'all paid' => [[10000, 0, 0, 0, 10000, 'paid'], new Balance(10000, 3000, 10000)];
        yield 'paid twice' => [[20000, 0, 10000, 0, 10000, 'paid'], new Balance(10000, 0, 20000)];
        yield 'extra refunded' => [[10000, 0, 0, 0, 10000, 'paid'], new Balance(10000, 0, 20000, 10000)];
        yield 'part refunded' => [[8000, 2000, 0, 2000, 10000, 'part_refunded'], new Balance(10000, 0, 10000, 2000)];
        yield 'price lowered' => [[8000, 0, 0, 0, 8000, 'paid'], new Balance(10000, 0, 10000, 2000, 2000)];
        yield 'all refunded' => [[0, 10000, 0, 10000, 10000, 'refunded'], new Balance(10000, 0, 10000, 10000)];
        yield 'price lowered below the deposit' => [[0, 2000, 0, 2000, 2000, 'unpaid'], new Balance(10000, 3000, 0, 0, 8000)];
    }

    public function testDepositIsWholeRupeesAndLessThanThePrice(): void
    {
        self::assertSame(346500, Balance::depositFor(1155000, 30));
        self::assertSame(33300, Balance::depositFor(100001, 33.33));
        self::assertSame(100, Balance::depositFor(1000, 1));
        self::assertSame(0, Balance::depositFor(100, 50));
        self::assertSame(0, Balance::depositFor(1155000, 0));
        self::assertSame(0, Balance::depositFor(1155000, 100));
    }

    public function testChoicesFollowStatusAndQuote(): void
    {
        $booking = ['status' => 'pending_payment', 'attention_code' => null, 'total_amount' => '100.00', 'deposit_amount' => '30.00', 'amount_paid' => '0', 'amount_refunded' => '0', 'price_reduction' => '0'];
        $quote = ['expires_at' => '2027-01-02 00:00:00'];
        $now = '2027-01-01 00:00:00';
        self::assertSame(['deposit' => 3000, 'full' => 10000], Balance::choices($booking, $quote, $now));
        self::assertSame(['full' => 10000], Balance::choices(['deposit_amount' => '0'] + $booking, $quote, $now));
        self::assertSame([], Balance::choices($booking, $quote, '2027-01-02 00:00:01'));
        $paid = ['status' => 'allocated', 'amount_paid' => '30.00'] + $booking;
        self::assertSame(['balance' => 7000], Balance::choices($paid, $quote, '2027-06-01 00:00:00'));
        self::assertSame([], Balance::choices(['amount_paid' => '100.00'] + $paid, $quote, $now));
        self::assertSame([], Balance::choices(['attention_code' => 'cancel_requested'] + $paid, $quote, $now));

        foreach (['cancelled', 'rejected', 'no_show', 'pending_admin_review'] as $status) {
            self::assertSame([], Balance::choices(['status' => $status] + $paid, $quote, $now), $status);
        }
    }

    public function testInvoiceNumbersFollowTheBusinessYear(): void
    {
        self::assertSame('INV/26-27/0001', Invoice::number(Invoice::series('inv', new \DateTimeImmutable('2027-03-31'), 4), 1));
        self::assertSame('INV/27-28', Invoice::series('INV', new \DateTimeImmutable('2027-04-01'), 4));
        self::assertSame('INV/2027', Invoice::series('INV', new \DateTimeImmutable('2027-04-01'), 1));
        self::assertSame('INV/99-00', Invoice::series('INV', new \DateTimeImmutable('2099-04-01'), 4));
        $this->expectException(\DomainException::class);
        Invoice::number('ABCDE/26-27', 12345);
    }

    public function testInvoiceAmountsAddUp(): void
    {
        $price = ['version' => 2] + (new PriceCalculator())->calculate(['perKm' => 20, 'minKmPerDay' => 250, 'days' => 2, 'driverAllowance' => 500, 'discount' => 100, 'taxPercent' => 5]);
        $plain = Invoice::amounts($price, $price['totalMinor'], 0);
        self::assertSame([1090000, 54500, 1144500], [$plain['taxableMinor'], $plain['taxMinor'], $plain['totalMinor']]);
        self::assertNotContains('tax', array_column($plain['lines'], 'code'));

        foreach ([1, 33, 10000, 99999, 1144400] as $reduction) {
            $less = Invoice::amounts($price, $price['totalMinor'], $reduction);
            self::assertSame(1144500 - $reduction, $less['totalMinor']);
            self::assertSame($less['totalMinor'], $less['taxableMinor'] + $less['taxMinor']);
            self::assertSame($less['taxableMinor'], array_sum(array_column($less['lines'], 'amountMinor')));
            self::assertEqualsWithDelta($less['taxableMinor'] * 0.05, $less['taxMinor'], 1);
        }

        $cart = ['version' => 1, 'lines' => [['title' => 'Gulmarg', 'quantity' => 2, 'lineTotal' => 9000.0]], 'subtotal' => 9000.0, 'taxPercent' => 5, 'tax' => 450.0];
        self::assertSame([945000, 'Gulmarg × 2'], [Invoice::amounts($cart, 945000, 0)['totalMinor'], Invoice::amounts($cart, 945000, 0)['lines'][0]['title']]);
    }

    public function testInvoiceNeedsPriceDetails(): void
    {
        $this->expectException(\DomainException::class);
        Invoice::amounts(['demo' => true], 10000, 0);
    }
}
