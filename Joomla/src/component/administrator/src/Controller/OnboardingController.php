<?php
declare(strict_types=1);
namespace KaarBooking\Component\KaarBooking\Administrator\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
final class OnboardingController extends BaseController
{
    public function assign():void
    {
        try{$this->savePair();}catch(\DomainException $error){$this->app->enqueueMessage($error->getMessage(),'error');$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=onboarding',false));}
    }
    private function savePair():void
    {
        Session::checkToken('post') or jexit('Invalid token');$user=$this->app->getIdentity();if(!$user->authorise('kaarbooking.assignment.manage','com_kaarbooking')&&!$user->authorise('core.admin','com_kaarbooking'))throw new \RuntimeException('Not authorised',403);
        $driverId=$this->input->post->getInt('driver_id', 0);$vehicleId=$this->input->post->getInt('vehicle_id', 0);if($driverId<1||$vehicleId<1)throw new \DomainException('Driver and vehicle are required.');$db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $driver=$db->setQuery($db->getQuery(true)->select(['user_id','licence_number_masked','compliance_status','compliance_blocked','status'])->from('#__kaar_drivers')->where('id='.$driverId),0,1)->loadObject();$vehicle=$db->setQuery($db->getQuery(true)->select(['compliance_status','compliance_blocked','operational_status'])->from('#__kaar_vehicles')->where('id='.$vehicleId),0,1)->loadObject();if(!$driver||!$vehicle)throw new \DomainException('Driver or vehicle was not found.');if((int)$driver->user_id<1||$driver->licence_number_masked===''||(int)$driver->compliance_blocked===1)throw new \DomainException('Complete the driver account, licence and document verification first.');if((int)$vehicle->compliance_blocked===1||$vehicle->operational_status!=='active')throw new \DomainException('The vehicle must be active and document compliant.');$inspection=$db->setQuery($db->getQuery(true)->select(['result','next_due_date'])->from('#__kaar_vehicle_inspections')->where('vehicle_id='.$vehicleId)->order('inspection_date DESC, id DESC'),0,1)->loadObject();$today=Factory::getDate()->format('Y-m-d');if(!$inspection||$inspection->result!=='passed'||($inspection->next_due_date!==null&&$inspection->next_due_date!==''&&$inspection->next_due_date<$today))throw new \DomainException('A current passed vehicle inspection is required.');
        $now=Factory::getDate()->toSql();$db->transactionStart();try{$db->setQuery($db->getQuery(true)->update('#__kaar_driver_vehicle_assignments')->set("status='ended'")->set('ends_at='.$db->quote($now))->set('modified='.$db->quote($now))->where("status='active'")->where('(driver_id='.$driverId.' OR vehicle_id='.$vehicleId.')'))->execute();$row=(object)['driver_id'=>$driverId,'vehicle_id'=>$vehicleId,'assigned_by'=>(int)$user->id,'starts_at'=>$now,'ends_at'=>null,'status'=>'active','notes'=>mb_substr(trim($this->input->post->getString('notes','')),0,1000),'created'=>$now,'modified'=>null];$db->insertObject('#__kaar_driver_vehicle_assignments',$row,'id');$audit=(object)['actor_id'=>(int)$user->id,'action'=>'driver_vehicle.assigned','subject_type'=>'driver','subject_id'=>$driverId,'correlation_id'=>bin2hex(random_bytes(12)),'ip_hash'=>null,'metadata_json'=>json_encode(['vehicleId'=>$vehicleId],JSON_THROW_ON_ERROR),'created'=>$now];$db->insertObject('#__kaar_audit_log',$audit);$db->transactionCommit();$this->app->enqueueMessage('Driver and vehicle assignment activated.','success');}catch(\Throwable $error){$db->transactionRollback();throw $error;}$this->setRedirect(Route::_('index.php?option=com_kaarbooking&view=onboarding',false));
    }
}
