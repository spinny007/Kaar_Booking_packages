<?php
namespace KaarBooking\Component\KaarBooking\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\BaseController;

final class DisplayController extends BaseController
{
    protected $default_view = 'dashboard';

    public function display($cachable = false, $urlparams = []): static
    {
        $this->app->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.admin');

        return parent::display($cachable, $urlparams);
    }
}
