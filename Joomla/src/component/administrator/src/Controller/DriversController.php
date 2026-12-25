<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Fleet\DriverActivationPolicy;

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

        $id = $this->input->post->getInt('id');
        $services = $this->app->bootComponent('com_kaarbooking')->services();
        $db = $services->db();

        try {
            $services->bookings()->transactional(function () use ($db, $id, $status, $user): void {
                $driver = $db->setQuery('SELECT id, status, compliance_status, compliance_blocked FROM #__kaar_drivers WHERE id = ' . $id . ' FOR UPDATE')->loadAssoc();

                if (!$driver) {
                    throw new \DomainException(Text::_('COM_KAARBOOKING_DRIVER_NOT_FOUND'));
                }

                if ($status === 'active') {
                    (new DriverActivationPolicy())->assertCanActivate($driver);
                }

                $now = gmdate('Y-m-d H:i:s');
                $row = (object) ['id' => $id, 'status' => $status, 'modified' => $now];
                $db->updateObject('#__kaar_drivers', $row, 'id');
                $audit = (object) [
                    'actor_id' => (int) $user->id, 'action' => 'driver.' . $status, 'subject_type' => 'driver', 'subject_id' => $id,
                    'correlation_id' => bin2hex(random_bytes(12)), 'ip_hash' => null,
                    'metadata_json' => json_encode(['from' => $driver['status']], JSON_THROW_ON_ERROR), 'created' => $now,
                ];
                $db->insertObject('#__kaar_audit_log', $audit);
            });
            $this->app->enqueueMessage(Text::_($success), 'success');
        } catch (\DomainException $error) {
            $this->app->enqueueMessage($error->getMessage(), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=drivers', false));
    }
}
