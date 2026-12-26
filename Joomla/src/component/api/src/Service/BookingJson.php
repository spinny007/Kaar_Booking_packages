<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Service;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\CancelByCustomer;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\DriverTripPolicy;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** The public shape of bookings. Columns are named one by one, so a new column never appears in the API by accident. */
final class BookingJson
{
    /** @return array{amount: int, currency: string} */
    public static function money(int $minor, string $currency): array
    {
        return ['amount' => $minor, 'currency' => $currency];
    }

    /**
     * @param array<string, mixed> $booking
     * @return array<string, mixed>
     */
    public static function summary(array $booking, string $nowUtc): array
    {
        $balance = Balance::of($booking);
        $currency = (string) $booking['currency'];

        return [
            'reference' => (string) $booking['reference'],
            'status' => (string) $booking['status'],
            'paymentStatus' => (string) $booking['payment_status'],
            'productType' => (string) $booking['product_type'],
            'serviceType' => (string) $booking['service_type'],
            'origin' => (string) $booking['origin_text'],
            'destination' => (string) $booking['destination_text'],
            'stops' => self::stops($booking['stops_json']),
            'departureAt' => ApiTime::out($booking['departure_at']),
            'returnAt' => ApiTime::out($booking['return_at']),
            'passengers' => (int) $booking['passengers'],
            'driverMode' => (string) $booking['driver_mode'],
            'vehicleTypeId' => (int) $booking['vehicle_type_id'] ?: null,
            'packageId' => (int) $booking['package_id'] ?: null,
            // Zero means that the office has not set a price yet, not that the trip is free.
            'total' => $balance->total > 0 ? self::money($balance->price(), $currency) : null,
            // Payments minus refunds, and what the customer still has to pay for this trip.
            'paid' => self::money($balance->kept(), $currency),
            'balance' => $balance->total > 0 ? self::money(Balance::collects((string) $booking['status']) ? $balance->due() : 0, $currency) : null,
            'cancellation' => CancelByCustomer::option($booking, $nowUtc) ?: 'none',
            'cancellationRequested' => $booking['attention_code'] === CancelByCustomer::REQUESTED,
            'createdAt' => ApiTime::out($booking['created']),
        ];
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed>|null $quote
     * @param array{vehicle: array<string, mixed>|null, driver: array<string, mixed>|null} $assignment
     * @param list<array<string, mixed>> $payments
     * @param list<array<string, mixed>> $refunds
     * @param array<string, mixed>|null $invoice
     * @return array<string, mixed>
     */
    public static function detail(array $booking, ?array $quote, array $assignment, array $payments, array $refunds, ?array $invoice, bool $online, string $nowUtc): array
    {
        $choices = Balance::choices($booking, $quote, $nowUtc);
        $payable = $choices !== [];
        ['vehicle' => $vehicle, 'driver' => $driver] = $assignment;

        return self::summary($booking, $nowUtc) + [
            'payable' => $payable,
            'onlinePayment' => $payable && $online,
            'paymentChoices' => array_map(static fn (string $code, int $minor): array => ['code' => $code, 'total' => self::money($minor, (string) $booking['currency'])], array_keys($choices), $choices),
            'quote' => $quote ? self::quote($booking, $quote, $nowUtc) : null,
            'payments' => array_map(static fn (array $payment): array => [
                'method' => $payment['provider'] === 'razorpay' ? 'online' : 'direct',
                'reference' => (string) $payment['provider_payment_id'],
                'total' => self::money(Money::toMinor((string) $payment['amount']), (string) $payment['currency']),
                'receivedAt' => ApiTime::out($payment['verified_at']),
            ], $payments),
            'refunds' => array_map(static fn (array $refund): array => [
                'status' => (string) $refund['status'],
                'total' => self::money(Money::toMinor((string) $refund['amount']), (string) $refund['currency']),
                'createdAt' => ApiTime::out($refund['created']),
            ], $refunds),
            'invoice' => $invoice ? ['number' => (string) $invoice['invoice_number'], 'issuedAt' => ApiTime::out($invoice['issued_at'])] : null,
            'vehicle' => $vehicle ? self::vehicle($vehicle) : null,
            'driver' => $driver ? ['name' => (string) $driver['display_name'], 'phone' => (string) $driver['phone']] : null,
        ] + array_intersect_key($booking, array_flip([
            // Names used before 0.12.0. They stay for the life of v1.
            'product_type', 'service_type', 'origin_text', 'destination_text', 'departure_at', 'return_at', 'payment_status', 'total_amount', 'currency',
        ]));
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $quote
     * @return array<string, mixed>
     */
    public static function quote(array $booking, array $quote, string $nowUtc): array
    {
        $price = json_decode((string) $quote['pricing_snapshot'], true) ?: [];
        $currency = (string) $quote['currency'];

        return [
            'lines' => array_map(static fn (array $line): array => ['code' => (string) $line['code'], 'total' => self::money((int) $line['amountMinor'], $currency)], $price['lines'] ?? []),
            'days' => isset($price['inputs']['days']) ? (int) $price['inputs']['days'] : null,
            'includedKm' => isset($price['billableKm']) ? (float) $price['billableKm'] : null,
            'total' => self::money(Money::toMinor((string) $quote['total_amount']), $currency),
            'deposit' => Money::toMinor((string) $quote['deposit_amount']) > 0 ? self::money(Money::toMinor((string) $quote['deposit_amount']), $currency) : null,
            'expiresAt' => ApiTime::out($quote['expires_at']),
            'payable' => self::payable($booking, $quote, $nowUtc),
        ];
    }

    /**
     * @param array<string, mixed> $invoice The saved copy
     * @return array<string, mixed>
     */
    public static function invoice(array $invoice): array
    {
        $currency = (string) $invoice['currency'];

        return [
            'number' => $invoice['number'], 'issuedOn' => $invoice['issuedOn'], 'seller' => $invoice['seller'], 'buyer' => $invoice['buyer'], 'trip' => $invoice['trip'],
            'serviceCode' => $invoice['serviceCode'], 'note' => $invoice['note'],
            'lines' => array_map(static fn (array $line): array => ['code' => $line['code'], 'title' => $line['title'], 'total' => self::money((int) $line['amountMinor'], $currency)], $invoice['lines']),
            'taxPercent' => (float) $invoice['taxPercent'], 'beforeTax' => self::money((int) $invoice['taxableMinor'], $currency), 'tax' => self::money((int) $invoice['taxMinor'], $currency),
            'total' => self::money((int) $invoice['totalMinor'], $currency),
        ];
    }

    /**
     * @param array<string, mixed> $trip
     * @return array<string, mixed>
     */
    public static function driverTrip(array $trip, \DateTimeImmutable $now): array
    {
        $completed = $trip['status'] === 'completed';

        return [
            'reference' => (string) $trip['reference'],
            'status' => (string) $trip['status'],
            'customerName' => (string) $trip['customer_name'],
            // The driver needs the number for the trip, not afterwards.
            'customerPhone' => $completed || $trip['customer_phone'] === '' ? null : (string) $trip['customer_phone'],
            'origin' => (string) $trip['origin_text'],
            'destination' => (string) $trip['destination_text'],
            'stops' => self::stops($trip['stops_json']),
            'departureAt' => ApiTime::out($trip['departure_at']),
            'returnAt' => ApiTime::out($trip['return_at']),
            'passengers' => (int) $trip['passengers'],
            'vehicle' => $trip['registration_number'] !== null ? self::vehicle($trip) : null,
            'startableFrom' => DriverTripPolicy::startableFrom((string) $trip['departure_at'])->format('Y-m-d\TH:i:s\Z'),
            'action' => DriverTripPolicy::action($trip, $now) ?: 'none',
            'problem' => $trip['status'] === 'allocated' ? (DriverTripPolicy::startProblem($trip, $now) ?: null) : null,
        ];
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed>|null $quote
     */
    private static function payable(array $booking, ?array $quote, string $nowUtc): bool
    {
        return $booking['status'] === 'pending_payment' && (!$quote || $quote['expires_at'] >= $nowUtc);
    }

    /**
     * @param array<string, mixed> $vehicle
     * @return array{name: string, registrationNumber: string}
     */
    private static function vehicle(array $vehicle): array
    {
        return ['name' => trim($vehicle['make'] . ' ' . $vehicle['model']), 'registrationNumber' => (string) $vehicle['registration_number']];
    }

    /** @return list<string> */
    private static function stops(?string $json): array
    {
        $stops = json_decode((string) $json, true);

        return is_array($stops) ? array_values(array_filter($stops, is_string(...))) : [];
    }
}
