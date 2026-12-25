<?php
declare(strict_types=1);
namespace KaarBooking\Component\KaarBooking\Administrator\View\Onboarding;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
final class HtmlView extends BaseHtmlView
{
    public array $drivers=[];
    public array $vehicles=[];
    public array $rows=[];
    public function display($tpl=null):void
    {
        $user=Factory::getApplication()->getIdentity();if(!$user->authorise('core.manage','com_kaarbooking')&&!$user->authorise('kaarbooking.assignment.manage','com_kaarbooking'))throw new \RuntimeException('Not authorised',403);
        $db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $this->drivers=$db->setQuery($db->getQuery(true)->select(['id','display_name','user_id','licence_number_masked','compliance_status','compliance_blocked','status'])->from('#__kaar_drivers')->order('display_name'))->loadAssocList()?:[];
        $this->vehicles=$db->setQuery($db->getQuery(true)->select(['id','registration_number','make','model','compliance_status','compliance_blocked','operational_status'])->from('#__kaar_vehicles')->order('registration_number'))->loadAssocList()?:[];
        $latestInspection=$db->getQuery(true)->select('vehicle_id, MAX(id) inspection_id')->from('#__kaar_vehicle_inspections')->group('vehicle_id');
        $inspections=$db->setQuery($db->getQuery(true)->select(['i.vehicle_id','i.result','i.inspection_date','i.next_due_date'])->from('#__kaar_vehicle_inspections i')->join('INNER','('.$latestInspection.') x ON x.inspection_id=i.id'))->loadAssocList('vehicle_id')?:[];
        $assignments=$db->setQuery($db->getQuery(true)->select(['a.driver_id','a.vehicle_id','v.registration_number'])->from('#__kaar_driver_vehicle_assignments a')->join('INNER','#__kaar_vehicles v ON v.id=a.vehicle_id')->where("a.status='active'")->where('(a.ends_at IS NULL OR a.ends_at >= UTC_TIMESTAMP())')->order('a.starts_at DESC'))->loadAssocList('driver_id')?:[];
        $vehicleMap=[];foreach($this->vehicles as $vehicle)$vehicleMap[(int)$vehicle['id']]=$vehicle;
        $today=Factory::getDate()->format('Y-m-d');foreach($this->drivers as $driver){$assignment=$assignments[$driver['id']]??null;$vehicle=$assignment?$vehicleMap[(int)$assignment['vehicle_id']]??null:null;$inspection=$vehicle?$inspections[$vehicle['id']]??null:null;$inspectionValid=$inspection&&$inspection['result']==='passed'&&($inspection['next_due_date']===null||$inspection['next_due_date']===''||$inspection['next_due_date']>=$today);$stages=['account'=>(int)$driver['user_id']>0,'driver_profile'=>$driver['licence_number_masked']!=='','driver_documents'=>(int)$driver['compliance_blocked']===0,'vehicle_assigned'=>$vehicle!==null,'vehicle_documents'=>$vehicle&&(int)$vehicle['compliance_blocked']===0,'vehicle_inspection'=>$inspectionValid];$ready=!in_array(false,$stages,true);$blockers=[];foreach(['account'=>'Create/link Joomla account','driver_profile'=>'Add driving licence details','driver_documents'=>'Verify mandatory driver documents','vehicle_assigned'=>'Assign an eligible vehicle','vehicle_documents'=>'Verify mandatory vehicle documents','vehicle_inspection'=>'Pass current physical inspection'] as $key=>$label)if(!$stages[$key])$blockers[]=$label;$this->rows[]=['driver'=>$driver,'vehicle'=>$vehicle,'inspection'=>$inspection,'stages'=>$stages,'ready'=>$ready,'blockers'=>$blockers];}
        parent::display($tpl);
    }
}
