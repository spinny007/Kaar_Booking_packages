<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Invoice;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

final class HtmlView extends BaseHtmlView
{
    /** @var array<string, mixed> */
    public array $invoice = [];

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();

        if (!$app->getIdentity()->authorise('core.manage', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $row = $app->bootComponent('com_kaarbooking')->services()->money()->invoice($app->getInput()->getInt('id', 0)) ?? throw new \RuntimeException(Text::_('COM_KAARBOOKING_INVOICE_NOT_FOUND'), 404);
        $this->invoice = json_decode((string) $row['snapshot_json'], true, 64, JSON_THROW_ON_ERROR);
        $this->getDocument()->setTitle(Text::sprintf('COM_KAARBOOKING_INVOICE_N', $this->invoice['number']));
        $this->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.site')->useScript('com_kaarbooking.booking');
        parent::display($tpl);
    }
}
