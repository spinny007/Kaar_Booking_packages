<?php
namespace KaarBooking\Component\KaarBooking\Administrator\View\Customers;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
final class HtmlView extends BaseHtmlView
{
    public array $items=[],$filters=[],$geography=[],$stats=[];
    public function display($tpl=null):void
    {
        $app=Factory::getApplication();
        if(!$app->getIdentity()->authorise('core.manage','com_kaarbooking'))throw new \RuntimeException('Not authorised',403);
        $db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $this->filters=['search'=>trim((string)$app->input->getString('filter_search','')),'country'=>$app->input->getCmd('filter_country',''),'state'=>trim((string)$app->input->getString('filter_state','')),'city'=>trim((string)$app->input->getString('filter_city','')),'kyc'=>$app->input->getCmd('filter_kyc',''),'approval'=>$app->input->getCmd('filter_approval','')];
        $q=$db->getQuery(true)->select(['c.*','u.email','u.block','(SELECT COUNT(*) FROM #__kaar_bookings b WHERE b.customer_id=c.id) AS booking_count','(SELECT MAX(b2.created) FROM #__kaar_bookings b2 WHERE b2.customer_id=c.id) AS last_booking'])->from('#__kaar_customers c')->join('INNER','#__users u ON u.id=c.user_id');
        if($this->filters['search']!=='')$q->where('(c.display_name LIKE '.$db->quote('%'.$this->filters['search'].'%').' OR u.email LIKE '.$db->quote('%'.$this->filters['search'].'%').')');
        foreach(['country'=>'country_code','state'=>'state_region','city'=>'city','kyc'=>'kyc_status','approval'=>'approval_status'] as $filter=>$column)if($this->filters[$filter]!=='')$q->where('c.'.$column.'='.$db->quote($this->filters[$filter]));
        $q->order('c.created DESC');$this->items=$db->setQuery($q,0,500)->loadAssocList()?:[];
        foreach(['countries'=>'country_code','states'=>'state_region','cities'=>'city'] as $key=>$column)$this->geography[$key]=$db->setQuery('SELECT DISTINCT '.$db->quoteName($column).' FROM '.$db->quoteName('#__kaar_customers').' WHERE '.$db->quoteName($column)." <> '' ORDER BY ".$db->quoteName($column))->loadColumn()?:[];
        $this->stats=['total'=>(int)$db->setQuery('SELECT COUNT(*) FROM #__kaar_customers')->loadResult(),'pending'=>(int)$db->setQuery("SELECT COUNT(*) FROM #__kaar_customers WHERE approval_status='pending'")->loadResult(),'approved'=>(int)$db->setQuery("SELECT COUNT(*) FROM #__kaar_customers WHERE approval_status='approved'")->loadResult(),'kyc verified'=>(int)$db->setQuery("SELECT COUNT(*) FROM #__kaar_customers WHERE kyc_status='verified'")->loadResult()];
        parent::display($tpl);
    }
}
