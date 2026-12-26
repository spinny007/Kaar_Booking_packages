<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Controller;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\RequestBooking;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\ValidationException;
use KaarBooking\Component\KaarBooking\Api\Service\ApiTime;
use KaarBooking\Component\KaarBooking\Api\Service\BookingJson;

/** Indicative prices. Only a quote from the office is binding. */
final class EstimatesController extends BaseJsonController
{
    protected const VISITOR_TASKS = ['create' => 1];
    private const MAX_DAYS = 90;

    public function create(): never
    {
        $body = $this->jsonBody();

        try {
            $passengers = filter_var($body['passengers'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]])
                ?: throw new ValidationException('passengers', 'Enter between 1 and 100 passengers.');
            $this->respond(['data' => isset($body['packageId']) ? $this->package($body['packageId'], $passengers) : $this->vehicles($body, $passengers)]);
        } catch (ValidationException $error) {
            $this->failValidation($error);
        }
    }

    /** @return array<string, mixed> */
    private function package(mixed $id, int $passengers): array
    {
        $estimate = $this->services()->estimate();
        $package = is_int($id) ? $estimate->publishedPackage($id) : null;

        if (!$package) {
            throw new ValidationException('packageId', 'This package is not available now.');
        }

        return [
            'days' => null, 'vehicles' => [],
            'package' => [
                'id' => (int) $package['id'], 'title' => (string) $package['title'], 'fits' => !(int) $package['capacity'] || $passengers <= (int) $package['capacity'],
                'total' => BookingJson::money($estimate->package($package, $passengers), (string) $package['currency']),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function vehicles(array $body, int $passengers): array
    {
        $service = $body['serviceType'] ?? '';
        $mode = $body['driverMode'] ?? 'with_driver';

        if (!in_array($service, array_diff(RequestBooking::SERVICES, ['tour_package']), true)) {
            throw new ValidationException('serviceType', 'Choose a service type.');
        }

        if (!in_array($mode, ['with_driver', 'self_drive'], true)) {
            throw new ValidationException('driverMode', 'Use with_driver or self_drive.');
        }

        $trip = ['service_type' => $service, 'driver_mode' => $mode, 'departure_at' => ApiTime::require('departureAt', $body['departureAt'] ?? null), 'return_at' => ''];

        if ($service === 'outstation_round_trip') {
            $trip['return_at'] = ApiTime::require('returnAt', $body['returnAt'] ?? null);
            $this->assertDates($trip['departure_at'], $trip['return_at']);
        }

        $vehicles = $this->services()->estimate()->vehicles($trip);
        $currency = 'INR';

        return [
            'days' => $vehicles[0]['days'] ?? null,
            'vehicles' => array_map(static fn (array $vehicle): array => [
                'vehicleTypeId' => $vehicle['id'], 'title' => $vehicle['title'], 'passengerCapacity' => $vehicle['capacity'], 'luggageCapacity' => $vehicle['luggage'],
                'offered' => $vehicle['offered'], 'fits' => $passengers <= $vehicle['capacity'],
                'total' => $vehicle['totalMinor'] === null ? null : BookingJson::money($vehicle['totalMinor'], $currency),
                'includedKm' => $vehicle['includedKm'],
                'perExtraKm' => $vehicle['perKmMinor'] > 0 ? BookingJson::money($vehicle['perKmMinor'], $currency) : null,
            ], $vehicles),
            'package' => null,
        ];
    }

    private function assertDates(string $departure, string $return): void
    {
        $time = $this->services()->time();

        try {
            $from = $time->parse($departure);
            $to = $time->parse($return);
        } catch (\DomainException $error) {
            throw new ValidationException('departureAt', $error->getMessage());
        }

        if ($to <= $from) {
            throw new ValidationException('returnAt', 'Return must be after departure.');
        }

        if ($to >= $from->modify('+' . self::MAX_DAYS . ' days')) {
            throw new ValidationException('returnAt', 'Estimates cover trips shorter than ' . self::MAX_DAYS . ' days. Send a request to get a price.');
        }
    }
}
