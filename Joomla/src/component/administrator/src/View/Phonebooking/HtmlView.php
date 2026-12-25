<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Phonebooking;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> */
    public array $types = [];
    /** @var list<array<string, mixed>> */
    public array $packages = [];
    /** @var array<string, string> */
    public array $values = [];
    public bool $selfDrive = false;
    public bool $withDriver = true;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();

        if (!$app->getIdentity()->authorise('core.create', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $services = $app->bootComponent('com_kaarbooking')->services();
        $db = $services->db();
        $this->types = $db->setQuery('SELECT id, title FROM #__kaar_vehicle_types WHERE state = 1 ORDER BY ordering, title')->loadAssocList() ?: [];
        $this->packages = $db->setQuery('SELECT id, title FROM #__kaar_packages WHERE state = 1 ORDER BY ordering, title')->loadAssocList() ?: [];
        $this->selfDrive = (bool) $services->params()->get('self_drive', 0);
        $this->withDriver = (bool) $services->params()->get('with_driver', 1);
        $this->values = array_map('strval', (array) $app->getUserState('com_kaarbooking.phone.data', [])) + ['passengers' => '1', 'service_type' => 'outstation_one_way'];
        $app->setUserState('com_kaarbooking.phone.data', null);
        ToolbarHelper::title(Text::_('COM_KAARBOOKING_NEW_PHONE_BOOKING'), 'phone');
        ToolbarHelper::back('COM_KAARBOOKING_BOOKINGS', 'index.php?option=com_kaarbooking&view=bookings');
        $this->getDocument()->getWebAssetManager()->useScript('com_kaarbooking.admin-booking');
        parent::display($tpl);
    }
}