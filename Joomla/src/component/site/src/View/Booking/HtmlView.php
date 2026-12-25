<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\View\Booking;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use KaarBooking\Component\KaarBooking\Site\Service\EstimateText;

final class HtmlView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> Vehicle types with their estimate and its text */
    public array $vehicles = [];
    /** @var array<string, mixed>|null */
    public ?array $package = null;
    public string $packagePrice = '';
    /** @var array<string, string> */
    public array $values = [];
    /** @var array{field?: string, message?: string} The answer that needs changing, after a refused request */
    public array $problem = [];
    public bool $withDriver = true;
    public bool $selfDrive = false;
    public string $earliest = '';

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $input = $app->getInput();
        $services = $app->bootComponent('com_kaarbooking')->services();
        $params = $services->params();
        $this->withDriver = (bool) $params->get('with_driver', 1);
        $this->selfDrive = (bool) $params->get('self_drive', 0);
        $packageId = $input->getInt('package_id', 0);

        if ($packageId > 0) {
            $this->package = $services->db()->setQuery(
                'SELECT id, title, summary, base_price, currency, booking_mode, capacity, duration_days, duration_nights FROM #__kaar_packages WHERE state = 1 AND id = ' . $packageId
            )->loadAssoc() ?: throw new \RuntimeException(Text::_('COM_KAARBOOKING_PACKAGE_UNAVAILABLE'), 404);
        }

        $tomorrow = $services->time()->local(gmdate('Y-m-d H:i:s'))->modify('+1 day')->setTime(9, 0);
        $this->earliest = $services->time()->input(gmdate('Y-m-d H:i:s'));
        $departure = $input->getString('departure', '');
        $user = $app->getIdentity();

        $text = static fn (string $name): string => mb_substr($input->getString($name, ''), 0, 500);
        $date = static fn (string $value, string $default): string => match (preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $value, $match)) {
            1 => isset($match[1]) ? $value : $value . 'T09:00',
            default => $default,
        };
        $menu = $app->getMenu()->getActive();
        $service = $input->getCmd('service', '') ?: (string) ($menu ? $menu->getParams()->get('default_service', '') : '');

        // Links from pages, modules and the WordPress plugin can fill the form in advance.
        $this->values = array_merge([
            'service_type' => $service ?: 'outstation_one_way',
            'origin_text' => $text('origin'),
            'destination_text' => $text('destination'),
            'departure_at' => $date($departure, $tomorrow->format('Y-m-d\TH:i')),
            'return_at' => $date($input->getString('return_date', ''), ''),
            'passengers' => (string) max(1, min(100, $input->getInt('passengers', 1))),
            'vehicle_type_id' => (string) ($input->getInt('vehicle_type_id', 0) ?: ''), 'driver_mode' => 'with_driver',
            'customer_name' => $user->guest ? '' : (string) $user->name, 'customer_email' => $user->guest ? '' : (string) $user->email, 'customer_phone' => '',
        ], (array) $app->getUserState('com_kaarbooking.booking.data', []));
        $this->problem = (array) $app->getUserState('com_kaarbooking.booking.problem', []);
        $app->setUserState('com_kaarbooking.booking.data', null);
        $app->setUserState('com_kaarbooking.booking.problem', null);
        $passengers = max(1, (int) $this->values['passengers']);

        if ($this->package) {
            $this->packagePrice = EstimateText::package($services->estimate()->package($this->package, $passengers), (string) $this->package['currency'], $this->package['booking_mode'] === 'per_seat', $passengers);
        } else {
            $mode = ['driver_mode' => $this->withDriver ? $this->values['driver_mode'] : 'self_drive'];
            $this->vehicles = array_map(static fn (array $vehicle): array => $vehicle + EstimateText::vehicle($vehicle, $passengers), $services->estimate()->vehicles($mode + $this->values));
        }

        $this->getDocument()->setTitle($this->package ? $this->package['title'] : Text::_('COM_KAARBOOKING_BOOK_HEADING'));
        $this->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.site')->useScript('com_kaarbooking.booking');
        parent::display($tpl);
    }
}
