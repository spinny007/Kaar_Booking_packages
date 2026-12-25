<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
use KaarBooking\Component\KaarBooking\Administrator\Extension\Services;

/** Reads the form, checks permission and calls one service. Booking rules live in the services. */
final class BookingController extends BaseController
{
    public function createPhone(): void
    {
        $this->guard('core.create');
        $input = $this->input->post;
        $fields = ['customer_name', 'customer_email', 'customer_phone', 'service_type', 'origin_text', 'destination_text', 'departure_at', 'return_at', 'driver_mode', 'admin_notes'];
        $data = [];

        foreach ($fields as $field) {
            $data[$field] = $input->getString($field, '');
        }

        $data['passengers'] = $input->getInt('passengers', 1);
        $data['vehicle_type_id'] = $input->getInt('vehicle_type_id', 0);
        $data['package_id'] = $input->getInt('package_id', 0);
        $id = 0;
        $this->run(function () use ($data, &$id): void {
            $id = (int) $this->services()->request()->execute($data, 'phone', $this->actor())['id'];
        }, 'COM_KAARBOOKING_BOOKING_CREATED');

        if ($id > 0) {
            $this->back($id);

            return;
        }

        // Keep what was typed so the operator only fixes the problem while the customer is on the line.
        $this->app->setUserState('com_kaarbooking.phone.data', $data);
        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=phonebooking', false));
    }

    public function quote(): void
    {
        $this->guard('kaarbooking.booking.confirm');
        $price = (array) $this->input->post->get('price', [], 'array');
        $hours = $this->input->post->getInt('valid_hours', 48);
        $this->act(fn (int $id, int $version) => $this->services()->quote()->execute($id, $price, $hours, $this->actor(), $version), 'COM_KAARBOOKING_QUOTE_SENT');
    }

    public function recordPayment(): void
    {
        $this->guard('kaarbooking.booking.confirm');
        $reference = $this->input->post->getString('payment_reference', '');
        $this->act(fn (int $id, int $version) => $this->services()->payments()->recordManual($id, $reference, $this->actor(), $version), 'COM_KAARBOOKING_PAYMENT_RECORDED');
    }

    public function assign(): void
    {
        $this->guard('kaarbooking.booking.confirm');
        $this->guard('kaarbooking.booking.allocate');
        [$vehicleId, $driverId] = $this->resources();
        $this->act(fn (int $id, int $version) => $this->services()->assign()->confirm($id, $vehicleId, $driverId, $this->actor(), $version), 'COM_KAARBOOKING_BOOKING_CONFIRMED');
    }

    public function reassign(): void
    {
        $this->guard('kaarbooking.booking.allocate');
        [$vehicleId, $driverId] = $this->resources();
        $reason = $this->input->post->getString('reason', '');
        $this->act(fn (int $id, int $version) => $this->services()->assign()->change($id, $vehicleId, $driverId, $reason, $this->actor(), $version), 'COM_KAARBOOKING_BOOKING_REASSIGNED');
    }

    public function changeStatus(): void
    {
        $this->guard('kaarbooking.booking.confirm');
        $next = BookingStatus::tryFrom($this->input->post->getCmd('status', ''));
        $reason = $this->input->post->getString('reason', '');
        $this->act(function (int $id, int $version) use ($next, $reason): void {
            $this->services()->status()->execute($id, $next ?? throw new \DomainException('Choose an action.'), $reason, $this->actor(), $version);
        }, 'COM_KAARBOOKING_BOOKING_UPDATED');
    }

    public function resolveAttention(): void
    {
        $this->guard('kaarbooking.booking.confirm');
        $note = $this->input->post->getString('note', '');
        $this->act(fn (int $id) => $this->services()->status()->resolveAttention($id, $note, $this->actor()), 'COM_KAARBOOKING_BOOKING_UPDATED');
    }

    public function resend(): void
    {
        $this->guard('kaarbooking.booking.confirm');
        $this->act(fn (int $id) => $this->services()->notifier()->retry($id), 'COM_KAARBOOKING_MESSAGES_RETRIED');
    }

    /** @param callable(int, int): mixed $action */
    private function act(callable $action, string $success): void
    {
        $id = $this->input->post->getInt('id', 0);
        $version = $this->input->post->getInt('version', 0);
        $this->run(static fn () => $action($id, $version), $success);
        $this->back($id);
    }

    private function run(callable $action, string $success): void
    {
        try {
            $action();
            $this->app->enqueueMessage(Text::_($success), 'success');
        } catch (\DomainException $error) {
            $this->app->enqueueMessage($error->getMessage(), 'error');
        } catch (\Throwable $error) {
            Log::add('Kaar Booking action failed: ' . $error->getMessage(), Log::ERROR, 'kaarbooking');
            $this->app->enqueueMessage(Text::_('COM_KAARBOOKING_ACTION_FAILED'), 'error');
        }
    }

    /** @return array{int, int|null} */
    private function resources(): array
    {
        return [$this->input->post->getInt('vehicle_id', 0), $this->input->post->getInt('driver_id', 0) ?: null];
    }

    private function guard(string $permission): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise($permission, 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    private function back(int $id): void
    {
        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=' . ($id > 0 ? 'booking&id=' . $id : 'bookings'), false));
    }

    private function actor(): int
    {
        return (int) $this->app->getIdentity()->id;
    }

    private function services(): Services
    {
        return $this->app->bootComponent('com_kaarbooking')->services();
    }
}
