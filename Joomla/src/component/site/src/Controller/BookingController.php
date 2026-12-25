<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

final class BookingController extends BaseController
{
    private const FIELDS = [
        'customer_name', 'customer_email', 'customer_phone', 'service_type', 'origin_text', 'destination_text',
        'departure_at', 'return_at', 'driver_mode', 'passengers', 'vehicle_type_id', 'package_id',
    ];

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
