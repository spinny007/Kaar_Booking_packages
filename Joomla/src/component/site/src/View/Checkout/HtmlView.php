<?php
namespace KaarBooking\Component\KaarBooking\Site\View\Checkout;
defined('_JEXEC') or die;
use Joomla\CMS\Component\ComponentHelper;use Joomla\CMS\Factory;use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
final class HtmlView extends BaseHtmlView
{
 public array $items=[],$totals=[],$payment=[];public string $termsUrl='';
 public function display($tpl=null):void{$app=Factory::getApplication();$db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$cart=(array)$app->getSession()->get('kaar.cart',[]);$ids=array_filter(array_map('intval',array_keys($cart)));$subtotal=0.0;if($ids){$rows=$db->setQuery($db->getQuery(true)->select(['id','title','booking_mode','base_price','currency'])->from('#__kaar_packages')->where('id IN ('.implode(',',$ids).')')->where('state=1'))->loadAssocList()?:[];foreach($rows as $row){$row['quantity']=$row['booking_mode']==='whole_vehicle'?1:max(1,min(50,(int)($cart[(string)$row['id']]??1)));$row['line_total']=$row['quantity']*(float)$row['base_price'];$subtotal+=$row['line_total'];$this->items[]=$row;}}$p=ComponentHelper::getParams('com_kaarbooking');$tax=round($subtotal*max(0,min(100,(float)$p->get('tax_percent',0)))/100,2);$grand=$subtotal+$tax;$deposit=round($grand*max(1,min(100,(float)$p->get('deposit_percent',100)))/100,2);$this->totals=compact('subtotal','tax','grand','deposit')+['balance'=>$grand-$deposit];$this->termsUrl=(string)$p->get('checkout_terms_url','');$this->payment=(array)$app->getSession()->get('kaar.checkout.payment',[]);$this->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.site');parent::display($tpl);}
}
