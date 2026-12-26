<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Controller;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\IdempotencyKey;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\IdempotencyKeyReused;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\ValidationException;
use KaarBooking\Component\KaarBooking\Api\Service\ApiTime;
use KaarBooking\Component\KaarBooking\Api\Service\BookingJson;

final class BookingsController extends BaseJsonController
{
    /** Service field => name in the JSON. */
    private const JSON = [
        'customer_phone' => 'phone', 'customer_email' => 'email', 'customer_name' => 'name', 'service_type' => 'serviceType', 'package_id' => 'packageId',
        'vehicle_type_id' => 'vehicleTypeId', 'origin_text' => 'origin', 'destination_text' => 'destination', 'departure_at' => 'departureAt',
        'return_at' => 'returnAt', 'driver_mode' => 'driverMode',
    ];

    public function create(): never
    {
        $this->requireAuthenticated();
        $body = $this->jsonBody();
        $user = $this->app->getIdentity();
        $data = ['customer_name' => $user->name, 'customer_email' => $user->email, 'stops' => $body['stops'] ?? [], 'passengers' => $body['passengers'] ?? 1];

        foreach (['customer_phone', 'service_type', 'package_id', 'vehicle_type_id', 'origin_text', 'destination_text', 'driver_mode'] as $field) {
            $data[$field] = $body[self::JSON[$field]] ?? '';
        }

        $data['service_type'] = $data['service_type'] ?: 'full_day';

        try {
            $header = $this->input->server->getString('HTTP_IDEMPOTENCY_KEY', '');
            $key = $header === '' ? null : IdempotencyKey::from($header, (int) $user->id, $body);
            $data['departure_at'] = ApiTime::require('departureAt', $body['departureAt'] ?? null);
            $data['return_at'] = ApiTime::optional('returnAt', $body['returnAt'] ?? null);
            $booking = $this->services()->request()->execute($data, 'flutter_customer', (int) $user->id, $key);
        } catch (\InvalidArgumentException $error) {
            $this->fail(400, 'invalid_idempotency_key', $error->getMessage());
        } catch (IdempotencyKeyReused $error) {
            $this->fail(422, 'idempotency_key_reused', $error->getMessage());
        } catch (ValidationException $error) {
            $this->failValidation($error, self::JSON);
        }

        $this->app->setHeader('Location', strtok($this->input->server->getString('REQUEST_URI', ''), '?') . '/' . $booking['reference'], true);
        $this->respond(['data' => ['reference' => $booking['reference'], 'status' => $booking['status'], 'manualConfirmation' => true]], 201);
    }

    public function index(): never
    {
        $this->requireAuthenticated();
        $statuses = array_values(array_filter(explode(',', $this->input->getString('status', ''))));
        $unknown = array_diff($statuses, array_column(BookingStatus::cases(), 'value'));

        if ($unknown) {
            $this->fail(422, 'invalid_field', 'Unknown booking status.', ['status' => 'Unknown booking status.']);
        }

        $cursor = $this->input->getString('cursor', '');
        $before = $cursor === '' ? null : base64_decode(strtr($cursor, '-_', '+/'), true);

        if ($before !== null && preg_match('/^\d{1,18}$/', (string) $before) !== 1) {
            $this->fail(400, 'invalid_cursor', 'Use the nextCursor value of the previous page.');
        }

        [$limit] = $this->page();

        // One row more than asked tells whether there is another page.
        $rows = $this->services()->customerBookings()->before((int) $this->app->getIdentity()->id, $statuses, $before === null ? null : (int) $before, $limit + 1);
        $page = array_slice($rows, 0, $limit);
        $next = count($rows) > $limit ? rtrim(strtr(base64_encode((string) end($page)['id']), '+/', '-_'), '=') : null;
        $now = gmdate(TripTime::SQL);
        $this->respond(
            ['data' => array_map(static fn (array $booking): array => BookingJson::summary($booking, $now), $page)],
            200,
            ['pagination' => ['limit' => $limit, 'count' => count($page), 'nextCursor' => $next]]
        );
    }

    public function display($cachable = false, $urlparams = []): never
    {
        $this->respond(['data' => $this->detail($this->own())]);
    }

    public function quote(): never
    {
        $booking = $this->own();
        $quote = $this->services()->bookings()->activeQuote((int) $booking['id']);

        if (!$quote) {
            $this->fail(404, 'no_quote', 'The office has not sent a price for this booking.');
        }

        $this->respond(['data' => BookingJson::quote($booking, $quote, gmdate(TripTime::SQL))]);
    }

    public function invoice(): never
    {
        $invoice = $this->services()->money()->invoice((int) $this->own()['id']) ?? $this->fail(404, 'no_invoice', 'There is no invoice for this booking.');
        $this->respond(['data' => BookingJson::invoice(json_decode((string) $invoice['snapshot_json'], true, 64, JSON_THROW_ON_ERROR))]);
    }

    /** Sending this again after it worked gives the same answer. */
    public function cancel(): never
    {
        $booking = $this->own();
        $current = BookingJson::summary($booking, gmdate(TripTime::SQL));

        if ($booking['status'] !== 'cancelled' && !$current['cancellationRequested']) {
            $reason = $this->jsonBody()['reason'] ?? '';

            try {
                $this->services()->cancelByCustomer()->execute($booking, is_string($reason) ? $reason : '', (int) $this->app->getIdentity()->id);
            } catch (\DomainException $error) {
                $this->fail(409, 'not_cancellable', $error->getMessage());
            }
        }

        $this->respond(['data' => $this->detail($this->own(false))]);
    }

    /** @return array<string, mixed> The booking of the signed-in customer. Someone else's looks the same as none at all. */
    private function own(bool $signIn = true): array
    {
        $signIn && $this->requireAuthenticated();

        return $this->services()->customerBookings()->find((int) $this->app->getIdentity()->id, $this->routeValue('reference')) ?? $this->fail(404, 'not_found', 'Booking not found');
    }

    /**
     * @param array<string, mixed> $booking
     * @return array<string, mixed>
     */
    private function detail(array $booking): array
    {
        $services = $this->services();
        $own = $services->customerBookings();

        return BookingJson::detail(
            $booking,
            $services->bookings()->activeQuote((int) $booking['id']),
            $own->assignment($booking),
            $own->payments((int) $booking['id']),
            $own->refunds((int) $booking['id']),
            $services->money()->invoice((int) $booking['id']),
            $services->payments()->onlineAvailable(),
            gmdate(TripTime::SQL)
        );
    }
}
