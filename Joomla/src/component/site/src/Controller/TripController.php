<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Extension\Services;

/** Payment for the holder of a signed booking link. The link is checked again on every request. */
final class TripController extends BaseController
{
    public function pay(): void
    {
        $this->withBooking(function (Services $services, array $booking): void {
            $order = $services->payments()->startOnline($booking, $this->input->post->getCmd('choice', ''));
            $this->app->setUserState('com_kaarbooking.trip.razorpay', $order);
        });
    }

    public function verify(): void
    {
        $this->withBooking(function (Services $services, array $booking): void {
            $this->app->setUserState('com_kaarbooking.trip.razorpay', null);
            $input = $this->input->post;
            $services->payments()->completeCheckout(
                (int) $booking['id'],
                $input->getString('razorpay_order_id', ''),
                $input->getString('razorpay_payment_id', ''),
                $input->getString('razorpay_signature', ''),
                (int) $this->app->getIdentity()->id
            );
        });
    }

    /** Needs the account that owns the booking; a forwarded link must not be enough to cancel a trip. */
    public function cancel(): void
    {
        $this->checkToken();
        $services = $this->app->bootComponent('com_kaarbooking')->services();
        $userId = (int) $this->app->getIdentity()->id;
        $booking = $services->customerBookings()->find($userId, $this->input->post->getString('ref', ''))
            ?? throw new \RuntimeException(Text::_('COM_KAARBOOKING_BOOKING_NOT_YOURS'), 404);

        try {
            $result = $services->cancelByCustomer()->execute($booking, $this->input->post->getString('reason', ''), $userId);
            $this->app->enqueueMessage(Text::_($result === 'cancel' ? 'COM_KAARBOOKING_CANCEL_DONE' : 'COM_KAARBOOKING_CANCEL_ASKED'), 'success');
        } catch (\DomainException $error) {
            $this->app->enqueueMessage($error->getMessage(), 'error');
        } catch (\Throwable $error) {
            Log::add('Kaar Booking cancellation failed: ' . $error->getMessage(), Log::ERROR, 'kaarbooking');
            $this->app->enqueueMessage(Text::_('COM_KAARBOOKING_CANCEL_PROBLEM'), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=trip&ref=' . rawurlencode((string) $booking['reference']), false));
    }

    private function withBooking(callable $action): void
    {
        $this->checkToken();
        $services = $this->app->bootComponent('com_kaarbooking')->services();
        $input = $this->input->post;
        $booking = $services->links()->open($input->getString('ref', ''), $input->getInt('e', 0), $input->getCmd('s', ''));

        if (!$booking) {
            throw new \RuntimeException(Text::_('COM_KAARBOOKING_LINK_INVALID'), 404);
        }

        try {
            $action($services, $booking);
        } catch (\DomainException $error) {
            $this->app->enqueueMessage($error->getMessage(), 'error');
        } catch (\Throwable $error) {
            Log::add('Kaar Booking payment failed: ' . $error->getMessage(), Log::ERROR, 'kaarbooking');
            $this->app->enqueueMessage(Text::_('COM_KAARBOOKING_PAYMENT_PROBLEM'), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=trip&' . http_build_query($services->links()->query($booking)), false));
    }
}
