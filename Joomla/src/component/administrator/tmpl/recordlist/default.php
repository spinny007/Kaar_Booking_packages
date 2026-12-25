<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView $this */
?>
<form action="<?php echo Route::_('index.php?option=com_kaarbooking&view=' . $this->getName()); ?>" method="post" name="adminForm" id="adminForm" class="kaar-booking">
    <?php if (!$this->items) : ?>
        <p class="alert alert-info"><?php echo Text::_('COM_KAARBOOKING_EMPTY_' . strtoupper($this->getName())); ?></p>
    <?php else : ?>
        <table class="table">
            <thead><tr><?php foreach ($this->columns as $label) : ?><th scope="col"><?php echo Text::_($label); ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($this->items as $item) : ?>
                <tr>
                    <?php foreach (array_keys($this->columns) as $index => $column) : ?>
                        <td><?php if ($index === 0) : ?><a href="<?php echo Route::_('index.php?option=com_kaarbooking&task=' . $this->record . '.edit&id=' . (int) $item['id']); ?>"><?php echo $this->escape($item[$column]); ?></a><?php elseif (in_array($column, ['state', 'with_driver', 'self_drive'], true)) : ?><?php echo Text::_((int) $item[$column] ? 'JYES' : 'JNO'); ?><?php elseif ($column === 'service_type') : ?><?php echo Text::_('COM_KAARBOOKING_SERVICE_' . (strtoupper($item[$column]) ?: 'ANY')); ?><?php else : ?><?php echo $this->escape($item[$column]); ?><?php endif; ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
