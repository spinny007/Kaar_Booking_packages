<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\View\Mybookings;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;

final class HtmlView extends BaseHtmlView
{
    private const PER_PAGE = 10;

    /** @var list<array<string, mixed>> */
    public array $bookings = [];
    public Pagination $pagination;
    public TripTime $time;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $user = $app->getIdentity();

        if ($user->guest) {
            $app->enqueueMessage(Text::_('COM_KAARBOOKING_SIGN_IN_FIRST'));
            $app->redirect(Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString()), false));

            return;
        }

        $app->allowCache(false);
        $app->setHeader('Cache-Control', 'no-store, private', true);
        $services = $app->bootComponent('com_kaarbooking')->services();
        $start = max(0, $app->getInput()->getInt('limitstart', 0));
        $this->time = $services->time();
        $this->pagination = new Pagination($services->customerBookings()->count((int) $user->id), $start, self::PER_PAGE);
        $this->bookings = $services->customerBookings()->page((int) $user->id, (int) $this->pagination->limitstart, self::PER_PAGE);
        $document = $this->getDocument();
        $document->setTitle(Text::_('COM_KAARBOOKING_MY_BOOKINGS'));
        $document->setMetaData('robots', 'noindex, nofollow');
        $document->getWebAssetManager()->useStyle('com_kaarbooking.site');
        parent::display($tpl);
    }
}