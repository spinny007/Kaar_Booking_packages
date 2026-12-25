<?php
namespace KaarBooking\Component\KaarBooking\Site\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\MVC\Controller\BaseController;use Joomla\CMS\Router\Route;use Joomla\CMS\Session\Session;
final class CartController extends BaseController
{
    private function items():array{return (array)$this->app->getSession()->get('kaar.cart',[]);}
    public function add():void{Session::checkToken('post')or jexit('Invalid token');$id=$this->input->post->getInt('package_id', 0);$qty=max(1,min(50,$this->input->post->getInt('quantity',1)));if($id<1)throw new \DomainException('Package is required.');$items=$this->items();$items[(string)$id]=$qty;$this->app->getSession()->set('kaar.cart',$items);$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=cart',false));}
    public function update():void{Session::checkToken('post')or jexit('Invalid token');$items=[];foreach((array)$this->input->post->get('quantity',[],'array') as $id=>$qty){$id=(int)$id;$qty=(int)$qty;if($id>0&&$qty>0)$items[(string)$id]=min(50,$qty);}$this->app->getSession()->set('kaar.cart',$items);$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=cart',false));}
    public function clear():void{Session::checkToken('post')or jexit('Invalid token');$this->app->getSession()->clear('kaar.cart');$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=cart',false));}
}
