<?php
namespace KaarBooking\Module\PackageGrid\Site\Dispatcher;
defined('_JEXEC') or die;
use Joomla\CMS\Dispatcher\AbstractModuleDispatcher; use Joomla\CMS\Factory;
final class Dispatcher extends AbstractModuleDispatcher
{
    protected function getLayoutData(): array
    {
        $data=parent::getLayoutData(); $db=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class); $data['packages']=[];
        try { $q=$db->getQuery(true)->select('*')->from($db->quoteName('#__kaar_packages'))->where($db->quoteName('state').' = 1')->order('ordering,title'); $rows=$db->setQuery($q,0,max(1,min(24,(int)$data['params']->get('limit',6))))->loadAssocList()?:[];
            foreach($rows as &$row){$iq=$db->getQuery(true)->select(['item_type','title'])->from($db->quoteName('#__kaar_package_items'))->where($db->quoteName('package_id').'='.(int)$row['id'])->where($db->quoteName('state').' = 1')->order('ordering');$row['items']=$db->setQuery($iq)->loadAssocList()?:[];$mq=$db->getQuery(true)->select('path')->from('#__kaar_media')->where("subject_type='package'")->where('subject_id='.(int)$row['id'])->order('ordering');$row['images']=$db->setQuery($mq,0,4)->loadColumn()?:[];} unset($row);$data['packages']=$rows;
        } catch(\Throwable $error){$data['loadError']=Factory::getApplication()->getIdentity()->authorise('core.admin')?'Packages could not be loaded. Reinstall/upgrade Kaar Booking and check its database schema.':'';}
        Factory::getApplication()->getDocument()->getWebAssetManager()->registerAndUseStyle('mod_kaarbooking_package_grid','media/com_kaarbooking/css/site.css'); return $data;
    }
}
