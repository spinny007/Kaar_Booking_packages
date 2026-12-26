<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\DriverTripPolicy;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\IdempotencyKey;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\IdempotencyKeyReused;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\ValidationException;
use KaarBooking\Component\KaarBooking\Api\Service\ApiTime;
use KaarBooking\Component\KaarBooking\Api\Service\BookingJson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    public function testKeyBelongsToOneUserAndOneRequest(): void
    {
        $key = IdempotencyKey::from('abcdefgh', 7, ['a' => 1, 'b' => ['x' => 1, 'y' => 2]]);
        $same = IdempotencyKey::from('abcdefgh', 7, ['b' => ['y' => 2, 'x' => 1], 'a' => 1]);
        self::assertSame($key->hash, $same->hash);
        $same->assertSameRequest(['request_hash' => $key->requestHash]);
        self::assertNotSame($key->hash, IdempotencyKey::from('abcdefgh', 8, [])->hash);
        $this->expectException(IdempotencyKeyReused::class);
        IdempotencyKey::from('abcdefgh', 7, ['a' => 2])->assertSameRequest(['request_hash' => $key->requestHash]);
    }

    public function testListOrderIsPartOfTheRequest(): void
    {
        self::assertNotSame(IdempotencyKey::from('abcdefgh', 7, ['stops' => ['A', 'B']])->requestHash, IdempotencyKey::from('abcdefgh', 7, ['stops' => ['B', 'A']])->requestHash);
    }

    #[DataProvider('badKeys')]
    public function testUnusableKeysAreRefused(string $key): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IdempotencyKey::from($key, 1, []);
    }

    /** @return iterable<array{string}> */
    public static function badKeys(): iterable
    {
        yield ['short'];
        yield ['has a space'];
        yield [str_repeat('x', 129)];
        yield ["abcdefgh\n"];
    }

    #[DataProvider('badTimes')]
    public function testTimesNeedAnOffset(mixed $value): void
    {
        $this->expectException(ValidationException::class);
        ApiTime::require('departureAt', $value);
    }

    /** @return iterable<array{mixed}> */
    public static function badTimes(): iterable
    {
        yield ['2027-01-10T09:00:00'];
        yield ['2027-01-10'];
        yield ['tomorrow'];
        yield [null];
        yield [['2027-01-10T09:00:00Z']];
    }

    public function testTimesKeepTheirOffsetAndLeaveAsUtc(): void
    {
        self::assertSame('2027-01-10T09:00:00+05:30', ApiTime::require('departureAt', '2027-01-10T09:00:00+05:30'));
        self::assertSame('2027-01-10T09:00Z', ApiTime::require('departureAt', '2027-01-10T09:00Z'));
        self::assertSame('2027-01-10T03:30:00Z', ApiTime::out('2027-01-10 03:30:00'));
        self::assertNull(ApiTime::out(null));
    }

    public function testDriverStartsOnlyReadyTripsNearDeparture(): void
    {
        $now = new \DateTimeImmutable('2027-01-10 03:00:00', new \DateTimeZone('UTC'));
        $trip = ['status' => 'allocated', 'departure_at' => '2027-01-10 09:00:00', 'attention_code' => null, 'resources_ready' => 1];
        self::assertSame('start', DriverTripPolicy::action($trip, $now));
        self::assertSame('', DriverTripPolicy::action(['departure_at' => '2027-01-10 09:00:01'] + $trip, $now));
        self::assertSame('', DriverTripPolicy::action(['attention_code' => 'cancel_requested'] + $trip, $now));
        self::assertSame('', DriverTripPolicy::action(['resources_ready' => 0] + $trip, $now));
        self::assertSame('complete', DriverTripPolicy::action(['status' => 'in_progress'] + $trip, $now));
        self::assertSame('', DriverTripPolicy::action(['status' => 'completed'] + $trip, $now));
    }

    public function testBookingJsonHasNoInternalFields(): void
    {
        $row = [
            'id' => 5, 'reference' => 'KB-1', 'status' => 'pending_admin_review', 'payment_status' => 'unpaid', 'product_type' => 'vehicle', 'service_type' => 'full_day', 'origin_text' => 'A',
            'destination_text' => '', 'stops_json' => 'null', 'departure_at' => '2027-01-10 03:30:00', 'return_at' => null, 'passengers' => '2', 'driver_mode' => 'with_driver', 'vehicle_type_id' => null,
            'package_id' => null, 'total_amount' => '0.00', 'deposit_amount' => '0.00', 'amount_paid' => '0.00', 'amount_refunded' => '0.00', 'price_reduction' => '0.00', 'currency' => 'INR', 'attention_code' => null, 'attention_details' => 'private', 'admin_notes' => 'private', 'access_nonce' => 'secret',
            'request_key' => 'secret', 'version' => 3, 'created_by' => 9, 'created' => '2027-01-01 00:00:00',
        ];
        $json = BookingJson::detail($row, null, ['vehicle' => null, 'driver' => null], [], [], null, true, '2027-01-05 00:00:00');
        self::assertNull($json['total']);
        self::assertSame('cancel', $json['cancellation']);
        self::assertFalse($json['onlinePayment']);
        self::assertStringNotContainsString('private', json_encode($json));
        self::assertStringNotContainsString('secret', json_encode($json));
        self::assertSame([], array_intersect(['id', 'version', 'created_by'], array_keys($json)));
    }
}
