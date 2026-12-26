<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\View\Invoice;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

/** Open to whoever may open the booking: its signed link, or the account that owns it. */
final class HtmlView extends BaseHtmlView
{
    /** @var array<string, mixed> */
    public array $invoice = [];

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $input = $app->getInput();
        $services = $app->bootComponent('com_kaarbooking')->services();
        $reference = $input->getString('ref', '');
        $booking = $services->links()->open($reference, $input->getInt('e', 0), $input->getCmd('s', '')) ?? $services->customerBookings()->find((int) $app->getIdentity()->id, $reference);
        $row = $booking ? $services->money()->invoice((int) $booking['id']) : null;

        if (!$row) {
            throw new \RuntimeException(Text::_('COM_KAARBOOKING_LINK_INVALID'), 404);
        }

        $this->invoice = json_decode((string) $row['snapshot_json'], true, 64, JSON_THROW_ON_ERROR);
        $app->allowCache(false);
        $app->setHeader('Cache-Control', 'no-store, private', true);
        $app->setHeader('Referrer-Policy', 'strict-origin', true);
        $document = $this->getDocument();
        $document->setMetaData('robots', 'noindex, nofollow');
        $document->setTitle(Text::sprintf('COM_KAARBOOKING_INVOICE_N', $this->invoice['number']));
        $document->getWebAssetManager()->useStyle('com_kaarbooking.site')->useScript('com_kaarbooking.booking');
        parent::display($tpl);
    }
}
