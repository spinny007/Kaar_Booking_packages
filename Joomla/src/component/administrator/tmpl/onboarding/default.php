<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Onboarding\HtmlView $this */
?>
<div class="kaar-booking">
    <?php echo LayoutHelper::render('workspace', ['active' => 'onboarding'], JPATH_COMPONENT_ADMINISTRATOR . '/layouts'); ?>
    <?php if (!$this->rows) : ?>
        <p class="kaar-empty"><?php echo Text::_('COM_KAARBOOKING_EMPTY_READINESS'); ?></p>
    <?php else : ?>
        <p><?php echo Text::sprintf('COM_KAARBOOKING_READY_COUNT', $this->ready, count($this->rows)); ?></p>
        <div class="kaar-list"><table class="table">
            <caption class="visually-hidden"><?php echo Text::_('COM_KAARBOOKING_TAB_READINESS'); ?></caption>
            <thead><tr><th scope="col"><?php echo Text::_('COM_KAARBOOKING_VEHICLE_OR_DRIVER'); ?></th><th scope="col"><?php echo Text::_('JSTATUS'); ?></th><th scope="col"><?php echo Text::_('COM_KAARBOOKING_TO_DO'); ?></th></tr></thead>
            <tbody>
            <?php foreach ($this->rows as $row) : ?>
                <tr>
                    <th scope="row"><?php echo $this->escape($row['label']); ?><small><?php echo Text::_('COM_KAARBOOKING_OWNER_' . strtoupper($row['type'])); ?></small></th>
                    <td data-label="<?php echo Text::_('JSTATUS'); ?>"><?php echo Ui::badge(Text::_($row['ready'] ? 'COM_KAARBOOKING_READY' : 'COM_KAARBOOKING_NOT_READY'), $row['ready'] ? 'good' : 'bad'); ?></td>
                    <td data-label="<?php echo Text::_('COM_KAARBOOKING_TO_DO'); ?>">
                        <?php if ($row['problems']) : ?><ul class="kaar-todo">
                            <?php foreach ($row['problems'] as $problem) :
                                $text = trim(Ui::label('TODO_', $problem['code']) . ' ' . $problem['title']);
                                $url = $this->fixUrl($row, $problem); ?>
                                <li><?php if ($url !== '') : ?><a href="<?php echo Route::_('index.php?option=com_kaarbooking&' . $url); ?>"><?php echo $this->escape($text); ?><span class="visually-hidden">, <?php echo $this->escape($row['label']); ?></span></a><?php else : ?><?php echo $this->escape($text); ?><?php endif; ?></li>
                            <?php endforeach; ?>
                        </ul><?php else : ?>–<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    <?php if ($this->pairs) : ?>
        <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=onboarding.assign'); ?>" method="post" class="kaar-form mt-4">
            <h2><?php echo Text::_('COM_KAARBOOKING_PAIRS'); ?></h2>
            <p><?php echo Text::_('COM_KAARBOOKING_PAIRS_DESC'); ?></p>
            <?php if ($this->pairList) : ?><ul><?php foreach ($this->pairList as $pair) : ?><li><?php echo $this->escape($pair['display_name'] . ', ' . $pair['registration_number']); ?></li><?php endforeach; ?></ul><?php endif; ?>
            <div class="kaar-desk__fields">
                <?php foreach (['driver', 'vehicle'] as $type) : ?>
                    <div><label class="form-label" for="kaar-<?php echo $type; ?>"><?php echo Text::_('COM_KAARBOOKING_OWNER_' . strtoupper($type)); ?></label>
                        <select class="form-select" id="kaar-<?php echo $type; ?>" name="<?php echo $type; ?>_id" required><option value=""><?php echo Text::_('COM_KAARBOOKING_SELECT_OPTION'); ?></option>
                            <?php foreach ($this->rows as $row) : ?><?php if ($row['type'] === $type && $row['ready']) : ?><option value="<?php echo $row['id']; ?>"><?php echo $this->escape($row['label']); ?></option><?php endif; ?><?php endforeach; ?>
                        </select></div>
                <?php endforeach; ?>
            </div>
            <button class="btn btn-primary mt-3"><?php echo Text::_('COM_KAARBOOKING_SAVE_PAIR'); ?></button>
            <?php echo HTMLHelper::_('form.token'); ?>
        </form>
    <?php endif; ?>
</div>