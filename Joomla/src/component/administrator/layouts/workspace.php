<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** Tabs of the current area. The five areas themselves are in Joomla's own menu. */
$active = (string) ($displayData['active'] ?? '');
$params = ComponentHelper::getParams('com_kaarbooking');
$tabs = Ui::tabs($active, Factory::getApplication()->getIdentity(), $params);

if (!$tabs) {
    return;
}
?>
<nav class="kaar-tabs" aria-label="<?php echo Text::_('COM_KAARBOOKING_AREA_TABS'); ?>">
    <?php echo Ui::logo($params); ?>
    <ul>
        <?php foreach ($tabs as $key => $tab) : ?>
            <li><a href="<?php echo $tab['url']; ?>"<?php echo $key === $active ? ' aria-current="page"' : ''; ?>><?php echo Ui::text($tab['label']); ?></a></li>
        <?php endforeach; ?>
    </ul>
</nav>
