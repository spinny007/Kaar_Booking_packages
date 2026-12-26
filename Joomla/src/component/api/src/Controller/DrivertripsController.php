<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Controller;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Application\Booking\DriverTrips;
use KaarBooking\Component\KaarBooking\Api\Service\BookingJson;

final class DrivertripsController extends BaseJsonController
{
    public function display($cachable = false, $urlparams = []): never
    {
        $trips = $this->trips()->current($this->userId());
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->respond(['data' => array_map(static fn (array $trip): array => BookingJson::driverTrip($trip, $now), $trips)]);
    }

    public function start(): never
    {
        $this->change(static fn (DriverTrips $trips, array $trip, int $userId) => $trips->start($trip, $userId));
    }

    public function complete(): never
    {
        $this->change(static fn (DriverTrips $trips, array $trip, int $userId) => $trips->complete($trip, $userId));
    }

    /** @param callable(DriverTrips, array<string, mixed>, int): void $action */
    private function change(callable $action): never
    {
        $trips = $this->trips();
        $reference = $this->routeValue('reference');
        $trip = $trips->find($this->userId(), $reference) ?? $this->fail(404, 'not_found', 'Trip not found');

        try {
            $action($trips, $trip, $this->userId());
        } catch (\DomainException $error) {
            $this->fail(409, 'invalid_trip_state', $error->getMessage());
        }

        $this->respond(['data' => BookingJson::driverTrip($trips->find($this->userId(), $reference) ?? $trip, new \DateTimeImmutable('now', new \DateTimeZone('UTC')))]);
    }

    private function trips(): DriverTrips
    {
        $this->requireAuthenticated();
        $trips = $this->services()->driverTrips();

        if (!$trips->isDriver($this->userId())) {
            $this->fail(403, 'driver_profile_required', 'An active driver profile is required.');
        }

        return $trips;
    }

    private function userId(): int
    {
        return (int) $this->app->getIdentity()->id;
    }
}
