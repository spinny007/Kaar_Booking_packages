<?php
namespace KaarBooking\Component\KaarBooking\Site\View\Cart;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
final class HtmlView extends BaseHtmlView
{
 public array $items=[];public float $subtotal=0;
 public function display($tpl=null):void{$ids=array_filter(array_map('intval',array_keys((array)Factory::getApplication()->getSession()->get('kaar.cart',[]))));if($ids){$db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$rows=$db->setQuery($db->getQuery(true)->select(['id','title','booking_mode','base_price','currency','state'])->from('#__kaar_packages')->where('id IN ('.implode(',',$ids).')')->where('state=1'))->loadAssocList()?:[];$cart=(array)Factory::getApplication()->getSession()->get('kaar.cart',[]);foreach($rows as $row){$row['quantity']=$row['booking_mode']==='whole_vehicle'?1:max(1,(int)($cart[(string)$row['id']]??1));$row['line_total']=$row['quantity']*(float)$row['base_price'];$this->subtotal+=$row['line_total'];$this->items[]=$row;}}$this->getDocument()->getWebAssetManager()->useStyle('com_kaarbooking.site');parent::display($tpl);}
}
