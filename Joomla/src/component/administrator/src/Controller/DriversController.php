<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Fleet\DriverActivationPolicy;
use KaarBooking\Component\KaarBooking\Administrator\Extension\Services;

final class DriversController extends BaseController
{
    public function activate(): void
    {
        $this->changeStatus('active', 'COM_KAARBOOKING_DRIVER_ACTIVATED');
    }

    public function deactivate(): void
    {
        $this->changeStatus('inactive', 'COM_KAARBOOKING_DRIVER_DEACTIVATED');
    }

    private function changeStatus(string $status, string $success): void
    {
        $this->checkToken();
        $user = $this->app->getIdentity();

        if (!$user->authorise('core.edit.state', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $services = $this->app->bootComponent('com_kaarbooking')->services();
        $changed = 0;

        foreach (array_unique($this->input->post->get('cid', [], 'int')) as $id) {
            try {
                $this->change($services, (int) $id, $status, (int) $user->id);
                $changed++;
            } catch (\DomainException $error) {
                $this->app->enqueueMessage($error->getMessage(), 'error');
            }
        }

        if ($changed > 0) {
            $this->app->enqueueMessage(Text::_($success), 'success');
        }
        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=drivers', false));
    }

    private function change(Services $services, int $id, string $status, int $actorId): void
    {
        $db = $services->db();
        $services->bookings()->transactional(function () use ($db, $id, $status, $actorId): void {
            $driver = $db->setQuery('SELECT id, display_name, status, compliance_status, compliance_blocked FROM #__kaar_drivers WHERE id = ' . $id . ' FOR UPDATE')->loadAssoc();

            if (!$driver) {
                throw new \DomainException(Text::_('COM_KAARBOOKING_DRIVER_NOT_FOUND'));
            }

            if ($status === 'active') {
                try {
                    (new DriverActivationPolicy())->assertCanActivate($driver);
                } catch (\DomainException $error) {
                    throw new \DomainException($driver['display_name'] . ': ' . $error->getMessage());
                }
            }

            $now = gmdate('Y-m-d H:i:s');
            $row = (object) ['id' => $id, 'status' => $status, 'modified' => $now];
            $db->updateObject('#__kaar_drivers', $row, 'id');
            $audit = (object) [
                'actor_id' => $actorId, 'action' => 'driver.' . $status, 'subject_type' => 'driver', 'subject_id' => $id,
                'correlation_id' => bin2hex(random_bytes(12)), 'ip_hash' => null,
                'metadata_json' => json_encode(['from' => $driver['status']], JSON_THROW_ON_ERROR), 'created' => $now,
            ];
            $db->insertObject('#__kaar_audit_log', $audit);
        });
    }
}
