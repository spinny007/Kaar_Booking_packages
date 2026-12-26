<?php
namespace KaarBooking\Component\KaarBooking\Api\Controller;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
final class VehicletypesController extends BaseJsonController { protected const VISITOR_TASKS = ['display' => 5]; public function display($cachable=false,$urlparams=[]): never { $db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);[$limit,$offset]=$this->page();$q=$db->getQuery(true)->select(['id','title','alias','passenger_capacity','luggage_capacity','with_driver','self_drive'])->from($db->quoteName('#__kaar_vehicle_types'))->where($db->quoteName('state').' = 1')->order('ordering,title');$total=(int)$db->setQuery('SELECT COUNT(*) FROM #__kaar_vehicle_types WHERE state=1')->loadResult();$this->respondCollection($db->setQuery($q,$offset,$limit)->loadAssocList()?:[],$total); } }
