<?php
namespace KaarBooking\Component\KaarBooking\Site\View\Paymentresult;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
final class HtmlView extends BaseHtmlView
{
 public ?array $booking=null;public string $result='pending';
 public function display($tpl=null):void{$app=Factory::getApplication();$id=(int)$app->getSession()->get('kaar.checkout.booking_id',0);$this->result=$app->getInput()->getCmd('result','pending');if($id){$db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$this->booking=$db->setQuery($db->getQuery(true)->select(['reference','status','payment_status','total_amount','currency'])->from('#__kaar_bookings')->where('id='.$id),0,1)->loadAssoc()?:null;}$this->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.site');parent::display($tpl);}
}
