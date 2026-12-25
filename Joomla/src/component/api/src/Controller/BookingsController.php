<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Controller;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\ValidationException;

final class BookingsController extends BaseJsonController
{
    /** Request field => name used in the public JSON. */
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

        foreach (['customer_phone', 'service_type', 'package_id', 'vehicle_type_id', 'origin_text', 'destination_text', 'departure_at', 'return_at', 'driver_mode'] as $field) {
            $data[$field] = $body[self::JSON[$field]] ?? '';
        }

        $data['service_type'] = $data['service_type'] ?: 'full_day';

        try {
            $booking = $this->services()->request()->execute($data, 'flutter_customer', (int) $user->id);
        } catch (ValidationException $error) {
            $field = self::JSON[$error->field] ?? $error->field;
            $this->respond(['code' => $error->field === 'departure_at' ? 'invalid_departure' : 'invalid_field', 'message' => $error->getMessage(), 'errors' => [$field => $error->getMessage()]], 422);
        }

        $this->respond(['data' => ['reference' => $booking['reference'], 'status' => $booking['status'], 'manualConfirmation' => true]], 201);
    }

    public function display($cachable = false, $urlparams = []): never
    {
        $this->requireAuthenticated();
        $booking = $this->services()->bookings()->findByReference($this->input->getString('reference', ''));

        // Another customer's booking looks the same as one that does not exist.
        if (!$booking || (int) $booking['created_by'] !== (int) $this->app->getIdentity()->id) {
            $this->respond(['code' => 'not_found', 'message' => 'Booking not found'], 404);
        }

        $fields = ['reference', 'product_type', 'service_type', 'origin_text', 'destination_text', 'departure_at', 'return_at', 'passengers', 'status', 'payment_status', 'total_amount', 'currency'];
        $this->respond(['data' => array_intersect_key($booking, array_flip($fields))]);
    }
}
