<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Kyc\HtmlView $this */
$d = $this->paper;
$time = Factory::getApplication()->bootComponent('com_kaarbooking')->services()->time();
?>
<div class="kaar-booking kaar-form">
    <dl class="kaar-facts">
        <dt><?php echo Text::_('COM_KAARBOOKING_PAPER_OWNER'); ?></dt><dd><?php echo $this->escape($d['owner'] ?? '–'); ?></dd>
        <dt><?php echo Text::_('JSTATUS'); ?></dt><dd><?php echo $this::status((string) $d['status']); ?></dd>
        <?php if ($d['masked_reference'] !== '') : ?><dt><?php echo Text::_('COM_KAARBOOKING_PAPER_NUMBER'); ?></dt><dd><?php echo $this->escape($d['masked_reference']); ?></dd><?php endif; ?>
        <?php if ($d['issue_date']) : ?><dt><?php echo Text::_('COM_KAARBOOKING_ISSUED'); ?></dt><dd><?php echo $this->escape($d['issue_date']); ?></dd><?php endif; ?>
        <dt><?php echo Text::_('COM_KAARBOOKING_EXPIRES'); ?></dt><dd><?php echo $this->escape($d['expiry_date'] ?? Text::_('COM_KAARBOOKING_NEVER')); ?></dd>
    </dl>
    <?php if ($this->canPreview) : ?>
        <p><a class="btn btn-secondary" target="_blank" rel="noopener" href="<?php echo Route::_('index.php?option=com_kaarbooking&task=kyc.preview&id=' . (int) $d['id'] . '&' . Session::getFormToken() . '=1'); ?>"><?php echo Text::_('COM_KAARBOOKING_OPEN_PAPER'); ?></a></p>
        <p class="text-muted"><?php echo Text::_('COM_KAARBOOKING_OPEN_PAPER_DESC'); ?></p>
    <?php endif; ?>
    <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=kyc.decide'); ?>" method="post" class="kaar-desk__action">
        <fieldset><legend><?php echo Text::_('COM_KAARBOOKING_DECISION'); ?></legend>
            <?php foreach (['verified', 'resubmission_required', 'rejected'] as $decision) : ?>
                <div class="form-check"><input class="form-check-input" type="radio" name="decision" id="kaar-<?php echo $decision; ?>" value="<?php echo $decision; ?>" required><label class="form-check-label" for="kaar-<?php echo $decision; ?>"><?php echo Text::_('COM_KAARBOOKING_DECIDE_' . strtoupper($decision)); ?></label></div>
            <?php endforeach; ?>
        </fieldset>
        <label class="form-label" for="kaar-reason"><?php echo Text::_('COM_KAARBOOKING_DECISION_NOTE'); ?></label>
        <input class="form-control mb-3" id="kaar-reason" name="reason" maxlength="500" required>
        <button class="btn btn-primary btn-lg"><?php echo Text::_('COM_KAARBOOKING_SAVE_DECISION'); ?></button>
        <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
    <?php if ($this->reviews) : ?>
        <h2><?php echo Text::_('COM_KAARBOOKING_HISTORY'); ?></h2>
        <ul class="kaar-desk__log">
            <?php foreach ($this->reviews as $review) : ?><li><?php echo $this->escape($review['reason']); ?> <small><?php echo Text::_('COM_KAARBOOKING_DOCUMENT_STATUS_' . strtoupper((string) $review['decision'])); ?>, <?php echo $this->escape($time->display((string) $review['created'])); ?><?php echo $review['reviewer'] ? ', ' . $this->escape($review['reviewer']) : ''; ?></small></li><?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>