<?php
namespace KaarBooking\Component\KaarBooking\Site\View\Booking;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;

final class HtmlView extends BaseHtmlView
{
    public array $vehicleTypes = [];
    public ?array $paymentBooking = null;
    public array $manualPayment = [];
    public array $razorpay = [];

    public function display($tpl = null): void
    {
        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $query = $db->getQuery(true)->select(['id', 'title', 'passenger_capacity', 'with_driver', 'self_drive'])
            ->from($db->quoteName('#__kaar_vehicle_types'))->where($db->quoteName('state') . ' = 1')->order('ordering, title');
        $this->vehicleTypes = $db->setQuery($query)->loadAssocList() ?: [];
        $reference=trim((string)Factory::getApplication()->getInput()->getString('reference',''));
        if(preg_match('/^[A-Z0-9-]{8,64}$/',$reference)){$q=$db->getQuery(true)->select(['reference','status','payment_status','total_amount','currency'])->from('#__kaar_bookings')->where('reference='.$db->quote($reference));$this->paymentBooking=$db->setQuery($q,0,1)->loadAssoc()?:null;}
        $params=ComponentHelper::getParams('com_kaarbooking');$qr=trim((string)$params->get('manual_payment_qr_url',''));if($qr!==''&&!preg_match('~^https://~i',$qr))$qr=Uri::root().ltrim($qr,'/');$this->manualPayment=['enabled'=>(bool)$params->get('manual_payment_enabled',0),'upiId'=>trim((string)$params->get('manual_payment_upi_id','')),'payee'=>trim((string)$params->get('manual_payment_payee','')),'qrUrl'=>$qr,'instructions'=>trim((string)$params->get('manual_payment_instructions',''))];
        $this->razorpay=(array)Factory::getApplication()->getSession()->get('kaar.checkout.razorpay',[]);
        $wa = $this->getDocument()->getWebAssetManager();
        $wa->useStyle('com_kaarbooking.site')->useScript('com_kaarbooking.booking');
        if ($this->razorpay) {
            $wa->registerAndUseScript('com_kaarbooking.razorpay-sdk', 'https://checkout.razorpay.com/v1/checkout.js', [], ['defer' => true]);
            $this->getDocument()->addScriptOptions('com_kaarbooking.razorpay', $this->razorpay);
            $wa->useScript('com_kaarbooking.razorpay-checkout');
        }
        parent::display($tpl);
    }
}
