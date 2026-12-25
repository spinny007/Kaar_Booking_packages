<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView $this */
$filtered = $this->activeFilters || (string) $this->filterForm->getValue('search', 'filter') !== '';
$name = strtoupper($this->getName());

if ($this->selectable) {
    HTMLHelper::_('behavior.multiselect');
}
?>
<div class="kaar-booking">
    <?php echo LayoutHelper::render('workspace', ['active' => $this->tab], JPATH_COMPONENT_ADMINISTRATOR . '/layouts'); ?>
    <?php echo is_file(JPATH_COMPONENT_ADMINISTRATOR . '/tmpl/' . $this->getName() . '/default_intro.php') ? $this->loadTemplate('intro') : ''; ?>
    <form action="<?php echo Route::_('index.php?option=com_kaarbooking&' . $this->address()); ?>" method="post" name="adminForm" id="adminForm">
        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
        <?php if (!$this->items) : ?>
            <p class="kaar-empty"><?php echo Text::_($filtered ? 'COM_KAARBOOKING_NO_MATCH' : 'COM_KAARBOOKING_EMPTY_' . $name); ?></p>
        <?php else : ?>
            <div class="kaar-list">
                <table class="table">
                    <caption class="visually-hidden"><?php echo Text::_('COM_KAARBOOKING_' . $name); ?></caption>
                    <thead><tr>
                        <?php if ($this->selectable) : ?><td><?php echo HTMLHelper::_('grid.checkall'); ?></td><?php endif; ?>
                        <?php foreach ($this->columns as $label) : ?><th scope="col"><?php echo Text::_($label); ?></th><?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($this->items as $row => $item) : ?>
                        <tr>
                            <?php if ($this->selectable) : ?><td><?php echo HTMLHelper::_('grid.id', $row, (int) $item['id'], false, 'cid', 'cb', $item[array_key_first($this->columns)]); ?></td><?php endif; ?>
                            <?php foreach ($this->columns as $column => $label) : ?>
                                <?php if ($column === array_key_first($this->columns)) : ?><th scope="row"><?php echo $this->cell($column, $item); ?></th>
                                <?php else : ?><td data-label="<?php echo Text::_($label); ?>"><?php echo $this->cell($column, $item); ?></td><?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php echo $this->pagination->getListFooter(); ?>
        <?php endif; ?>
        <input type="hidden" name="task" value="">
        <input type="hidden" name="boxchecked" value="0">
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
