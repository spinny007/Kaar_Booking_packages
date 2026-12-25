<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\View\Booking;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

final class HtmlView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> */
    public array $vehicleTypes = [];
    /** @var array<string, mixed>|null */
    public ?array $package = null;
    /** @var array<string, string> */
    public array $values = [];
    public bool $withDriver = true;
    public bool $selfDrive = false;
    public string $earliest = '';

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $input = $app->getInput();
        $services = $app->bootComponent('com_kaarbooking')->services();
        $db = $services->db();
        $params = $services->params();
        $this->withDriver = (bool) $params->get('with_driver', 1);
        $this->selfDrive = (bool) $params->get('self_drive', 0);
        $this->vehicleTypes = $db->setQuery(
            'SELECT id, title, passenger_capacity FROM #__kaar_vehicle_types WHERE state = 1 ORDER BY ordering, title'
        )->loadAssocList() ?: [];
        $packageId = $input->getInt('package_id');

        if ($packageId > 0) {
            $this->package = $db->setQuery(
                'SELECT id, title, summary, base_price, currency, booking_mode, duration_days, duration_nights FROM #__kaar_packages WHERE state = 1 AND id = ' . $packageId
            )->loadAssoc() ?: throw new \RuntimeException(Text::_('COM_KAARBOOKING_PACKAGE_UNAVAILABLE'), 404);
        }

        $tomorrow = $services->time()->local(gmdate('Y-m-d H:i:s'))->modify('+1 day')->setTime(9, 0);
        $this->earliest = $services->time()->input(gmdate('Y-m-d H:i:s'));
        $departure = $input->getString('departure', '');
        $user = $app->getIdentity();

        // Links from modules and the WordPress plugin can fill the form in advance.
        $this->values = array_merge([
            'service_type' => $input->getCmd('service', '') ?: 'outstation_one_way',
            'origin_text' => $input->getString('origin', ''),
            'destination_text' => $input->getString('destination', ''),
            'departure_at' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $departure) === 1 ? $departure . 'T09:00' : $tomorrow->format('Y-m-d\TH:i'),
            'return_at' => '', 'passengers' => '1', 'vehicle_type_id' => '', 'driver_mode' => 'with_driver',
            'customer_name' => $user->guest ? '' : (string) $user->name, 'customer_email' => $user->guest ? '' : (string) $user->email, 'customer_phone' => '',
        ], (array) $app->getUserState('com_kaarbooking.booking.data', []));
        $app->setUserState('com_kaarbooking.booking.data', null);
        $this->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.site')->useScript('com_kaarbooking.booking');
        parent::display($tpl);
    }
}
