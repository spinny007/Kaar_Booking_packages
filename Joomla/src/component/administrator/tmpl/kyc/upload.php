<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Kyc\HtmlView $this */
?>
<div class="kaar-booking kaar-form">
    <?php if ($this->subject !== 'customer') : ?>
        <nav class="kaar-tabs" aria-label="<?php echo Text::_('COM_KAARBOOKING_PAPER_OWNER'); ?>"><ul>
            <?php foreach (['vehicle', 'driver'] as $subject) : ?><li><a href="<?php echo Route::_('index.php?option=com_kaarbooking&view=kyc&layout=upload&subject=' . $subject); ?>"<?php echo $subject === $this->subject ? ' aria-current="page"' : ''; ?>><?php echo Text::_('COM_KAARBOOKING_OWNER_' . strtoupper($subject)); ?></a></li><?php endforeach; ?>
        </ul></nav>
    <?php endif; ?>
    <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=kyc.upload'); ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="subject_type" value="<?php echo $this->escape($this->subject); ?>">
        <div class="kaar-desk__fields">
            <div><label class="form-label" for="kaar-owner"><?php echo Text::_('COM_KAARBOOKING_OWNER_' . strtoupper($this->subject)); ?></label>
                <select class="form-select" id="kaar-owner" name="subject_id" required><option value=""><?php echo Text::_('COM_KAARBOOKING_SELECT_OPTION'); ?></option>
                    <?php foreach ($this->owners as $owner) : ?><option value="<?php echo (int) $owner['id']; ?>"<?php echo (int) $owner['id'] === $this->ownerId ? ' selected' : ''; ?>><?php echo $this->escape($owner['label']); ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="form-label" for="kaar-paper"><?php echo Text::_('COM_KAARBOOKING_PAPER'); ?></label>
                <select class="form-select" id="kaar-paper" name="document_type" required><option value=""><?php echo Text::_('COM_KAARBOOKING_SELECT_OPTION'); ?></option>
                    <?php foreach ($this->types as $type) : ?><option value="<?php echo $this->escape($type['code']); ?>"<?php echo $type['code'] === $this->type ? ' selected' : ''; ?>><?php echo $this->escape($type['title']); ?><?php echo (int) $type['expiry_required'] ? ', ' . Text::_('COM_KAARBOOKING_NEEDS_EXPIRY') : ''; ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="form-label" for="kaar-issued"><?php echo Text::_('COM_KAARBOOKING_ISSUED'); ?></label><input class="form-control" type="date" id="kaar-issued" name="issue_date"></div>
            <div><label class="form-label" for="kaar-expires"><?php echo Text::_('COM_KAARBOOKING_EXPIRES'); ?></label><input class="form-control" type="date" id="kaar-expires" name="expiry_date"></div>
            <div><label class="form-label" for="kaar-number"><?php echo Text::_('COM_KAARBOOKING_PAPER_LAST_FOUR'); ?></label><input class="form-control" id="kaar-number" name="masked_reference" maxlength="4" pattern="[A-Za-z0-9]{1,4}" autocomplete="off" aria-describedby="kaar-number-help"><div class="form-text" id="kaar-number-help"><?php echo Text::_('COM_KAARBOOKING_PAPER_LAST_FOUR_DESC'); ?></div></div>
            <div><label class="form-label" for="kaar-file"><?php echo Text::_('COM_KAARBOOKING_PAPER_FILE'); ?></label><input class="form-control" type="file" id="kaar-file" name="proof" accept="application/pdf,image/jpeg,image/png,image/webp" required></div>
        </div>
        <button class="btn btn-primary btn-lg mt-3"><?php echo Text::_('COM_KAARBOOKING_ADD_PAPER'); ?></button>
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>