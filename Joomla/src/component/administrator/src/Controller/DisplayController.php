<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\BaseController;

final class DisplayController extends BaseController
{
    protected $default_view = 'bookings';

    public function display($cachable = false, $urlparams = []): static
    {
        // The bookings list replaced the dashboard; old bookmarks still work.
        if ($this->input->getCmd('view') === 'dashboard') {
            $this->input->set('view', 'bookings');
        }

        $this->app->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.admin');

        return parent::display($cachable, $urlparams);
    }
}