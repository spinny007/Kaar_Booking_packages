<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Customer;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;

/** Everything about one customer: profile, latest bookings, identity papers and approval. */
final class HtmlView extends BaseHtmlView
{
    public const BOOKINGS_SHOWN = 10;

    /** @var array<string, mixed> */
    public array $customer = [];
    /** @var list<array<string, mixed>> */
    public array $bookings = [];
    /** @var list<array<string, mixed>> */
    public array $documents = [];
    public int $total = 0;
    public bool $canApprove = false;
    public bool $canVerify = false;
    public TripTime $time;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();
        $user = $app->getIdentity();

        if (!$user->authorise('core.manage', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $services = $app->bootComponent('com_kaarbooking')->services();
        $db = $services->db();
        $id = $app->getInput()->getInt('id', 0);
        $this->time = $services->time();
        $this->customer = $db->setQuery('SELECT c.*, u.email FROM #__kaar_customers AS c INNER JOIN #__users AS u ON u.id = c.user_id WHERE c.id = ' . $id)->loadAssoc()
            ?: throw new \RuntimeException(Text::_('COM_KAARBOOKING_RECORD_NOT_FOUND'), 404);
        $this->total = (int) $db->setQuery('SELECT COUNT(*) FROM #__kaar_bookings WHERE customer_id = ' . $id)->loadResult();
        $this->bookings = $db->setQuery('SELECT id, reference, departure_at, origin_text, destination_text, status FROM #__kaar_bookings WHERE customer_id = ' . $id . ' ORDER BY departure_at DESC, id DESC', 0, self::BOOKINGS_SHOWN)->loadAssocList() ?: [];
        $this->canApprove = $user->authorise('kaarbooking.customer.approve', 'com_kaarbooking');
        $this->canVerify = $user->authorise('kaarbooking.kyc.verify', 'com_kaarbooking');

        if ($this->canVerify) {
            $this->documents = $db->setQuery(
                "SELECT a.id, a.status, a.expiry_date, COALESCE(dt.title, a.document_type) AS title FROM #__kaar_documents AS a LEFT JOIN #__kaar_document_types AS dt ON dt.subject_type = 'customer' AND dt.code = a.document_type"
                . " WHERE a.deleted_at IS NULL AND a.subject_type = 'customer' AND a.subject_id = " . $id . ' ORDER BY a.id DESC'
            )->loadAssocList() ?: [];
        }

        ToolbarHelper::title($this->customer['display_name'], 'user');
        ToolbarHelper::back('COM_KAARBOOKING_CUSTOMERS', 'index.php?option=com_kaarbooking&view=customers');
        parent::display($tpl);
    }
}