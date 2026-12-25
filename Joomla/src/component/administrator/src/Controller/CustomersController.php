<?php
namespace KaarBooking\Component\KaarBooking\Administrator\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;use Joomla\CMS\Language\Text;use Joomla\CMS\MVC\Controller\BaseController;use Joomla\CMS\Router\Route;use Joomla\CMS\Session\Session;
final class CustomersController extends BaseController
{
    public function decide():void
    {
        Session::checkToken('post') or jexit('Invalid token');$user=$this->app->getIdentity();
        if(!$user->authorise('kaarbooking.customer.approve','com_kaarbooking'))throw new \RuntimeException('Not authorised',403);
        $id=$this->input->post->getInt('id', 0);$decision=$this->input->post->getCmd('decision','');$reason=trim((string)$this->input->post->getString('reason',''));
        if($id<1||!in_array($decision,['pending','approved','rejected','suspended'],true))throw new \DomainException('Invalid customer decision.');
        $back=Route::_('index.php?option=com_kaarbooking&view=customer&id='.$id,false);
        if(in_array($decision,['rejected','suspended'],true)&&$reason===''){$this->app->enqueueMessage(Text::_('COM_KAARBOOKING_APPROVAL_NEEDS_REASON'),'error');$this->setRedirect($back);return;}
        $db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$now=Factory::getDate()->toSql();$db->transactionStart();
        try{$q=$db->getQuery(true)->update('#__kaar_customers')->set('approval_status='.$db->quote($decision))->set('modified='.$db->quote($now))->where('id='.(int)$id);$db->setQuery($q)->execute();$audit=(object)['actor_id'=>(int)$user->id,'action'=>'customer.approval','subject_type'=>'customer','subject_id'=>$id,'correlation_id'=>bin2hex(random_bytes(12)),'ip_hash'=>hash_hmac('sha256',(string)$this->app->input->server->getString('REMOTE_ADDR',''),(string)$this->app->get('secret')),'metadata_json'=>json_encode(['decision'=>$decision,'reason'=>mb_substr($reason,0,500)],JSON_THROW_ON_ERROR),'created'=>$now];$db->insertObject('#__kaar_audit_log',$audit);$db->transactionCommit();}catch(\Throwable $e){$db->transactionRollback();throw $e;}
        $this->app->enqueueMessage(Text::_('COM_KAARBOOKING_APPROVAL_SAVED'),'success');$this->setRedirect($back);
    }
}
