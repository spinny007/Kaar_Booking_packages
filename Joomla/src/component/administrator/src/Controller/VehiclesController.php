<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

final class VehiclesController extends BaseController
{
    /** A failed or conditional inspection takes the vehicle off the road. Its papers are judged separately. */
    private const OPERATIONAL = ['passed' => 'active', 'conditional' => 'maintenance', 'failed' => 'blocked'];

    public function inspect(): void
    {
        $this->checkToken();
        $user = $this->app->getIdentity();

        if (!$user->authorise('kaarbooking.vehicle.inspect', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $input = $this->input->post;
        $vehicleId = $input->getInt('vehicle_id', 0);
        $result = $input->getCmd('result', '');
        $date = $input->getString('inspection_date', '');
        $nextDue = $input->getString('next_due_date', '');
        $services = $this->app->bootComponent('com_kaarbooking')->services();
        $db = $services->db();

        try {
            if ($vehicleId < 1 || !$this->isDate($date) || !isset(self::OPERATIONAL[$result]) || ($nextDue !== '' && !$this->isDate($nextDue))) {
                throw new \DomainException(Text::_('COM_KAARBOOKING_INSPECTION_INVALID'));
            }

            $services->bookings()->transactional(function () use ($db, $input, $vehicleId, $result, $date, $nextDue, $user, $services): void {
                $now = gmdate('Y-m-d H:i:s');
                $checks = [];

                foreach (['identity', 'roadworthy', 'safety', 'cleanliness'] as $check) {
                    $checks[$check] = $input->getInt('check_' . $check) === 1;
                }

                $row = (object) [
                    'vehicle_id' => $vehicleId, 'driver_id' => $input->getInt('driver_id', 0) ?: null, 'inspector_id' => (int) $user->id,
                    'inspection_date' => $date, 'result' => $result, 'odometer_km' => $input->getFloat('odometer_km') ?: null,
                    'checklist_json' => json_encode($checks, JSON_THROW_ON_ERROR), 'notes' => trim($input->getString('notes', '')),
                    'next_due_date' => $nextDue !== '' ? $nextDue : null, 'created' => $now, 'modified' => null,
                ];
                $db->insertObject('#__kaar_vehicle_inspections', $row, 'id');
                $vehicle = (object) ['id' => $vehicleId, 'operational_status' => self::OPERATIONAL[$result], 'modified' => $now];
                $db->updateObject('#__kaar_vehicles', $vehicle, 'id');
                $services->compliance()->recalculateSubject(
                    'vehicle',
                    $vehicleId,
                    new \DateTimeImmutable('today', new \DateTimeZone('UTC')),
                    max(0, min(365, (int) $services->params()->get('compliance_warning_days', 30))),
                    (int) $user->id
                );
            });
            $this->app->enqueueMessage(Text::_('COM_KAARBOOKING_INSPECTION_RECORDED'), 'success');
        } catch (\DomainException $error) {
            $this->app->enqueueMessage($error->getMessage(), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=inspections', false));
    }

    private function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
