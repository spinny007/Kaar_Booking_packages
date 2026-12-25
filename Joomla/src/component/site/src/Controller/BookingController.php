<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\ValidationException;
use KaarBooking\Component\KaarBooking\Site\Service\EstimateText;

final class BookingController extends BaseController
{
    private const FIELDS = [
        'customer_name', 'customer_email', 'customer_phone', 'service_type', 'origin_text', 'destination_text',
        'departure_at', 'return_at', 'driver_mode', 'passengers', 'vehicle_type_id', 'package_id',
    ];

    /** Prices for the answers typed so far. It reads public prices only, so it needs no form token. */
    public function estimate(): void
    {
        $services = $this->app->bootComponent('com_kaarbooking')->services();
        $passengers = max(1, min(100, $this->input->getInt('passengers', 1)));
        $packageId = $this->input->getInt('package_id', 0);

        if ($packageId > 0) {
            $package = $services->db()->setQuery('SELECT base_price, booking_mode, currency FROM #__kaar_packages WHERE state = 1 AND id = ' . $packageId)->loadAssoc();
            $data = ['package' => $package ? EstimateText::package($services->estimate()->package($package, $passengers), (string) $package['currency'], $package['booking_mode'] === 'per_seat', $passengers) : ''];
        } else {
            $trip = [];

            foreach (['service_type', 'departure_at', 'return_at', 'driver_mode'] as $field) {
                $trip[$field] = $this->input->getString($field, '');
            }

            $data = ['vehicles' => array_map(static fn (array $vehicle): array => EstimateText::vehicle($vehicle, $passengers), $services->estimate()->vehicles($trip))];
        }

        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->sendHeaders();
        echo new JsonResponse($data);
        $this->app->close();
    }

    public function submit(): void
    {
        $this->checkToken();
        $data = [];

        foreach (self::FIELDS as $field) {
            $data[$field] = $this->input->post->getString($field, '');
        }

        // The return field is hidden unless a round trip is chosen, so ignore anything left in it.
        if ($data['service_type'] !== 'outstation_round_trip') {
            $data['return_at'] = '';
        }

        $data['stops'] = $this->input->post->get('stops', [], 'array');
        $services = $this->app->bootComponent('com_kaarbooking')->services();

        try {
            $booking = $services->request()->execute($data, 'website', (int) $this->app->getIdentity()->id);
            $this->app->setUserState('com_kaarbooking.booking.data', null);
            $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=trip&' . http_build_query($services->links()->query($booking)), false));

            return;
        } catch (ValidationException $error) {
            $this->app->enqueueMessage($error->getMessage(), 'error');
            $this->app->setUserState('com_kaarbooking.booking.problem', ['field' => $error->field, 'message' => $error->getMessage()]);
        } catch (\DomainException $error) {
            $this->app->enqueueMessage($error->getMessage(), 'error');
        } catch (\Throwable $error) {
            Log::add('Kaar Booking request failed: ' . $error->getMessage(), Log::ERROR, 'kaarbooking');
            $this->app->enqueueMessage(Text::_('COM_KAARBOOKING_REQUEST_FAILED'), 'error');
        }

        // Keep what was typed so the customer only fixes the problem.
        $this->app->setUserState('com_kaarbooking.booking.data', $data);
        $package = (int) $data['package_id'];
        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=booking' . ($package > 0 ? '&package_id=' . $package : ''), false));
    }
}
