<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\View\Kyc\HtmlView as KycView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Customer\HtmlView $this */
$c = $this->customer;
$place = implode(', ', array_filter([$c['city'], $c['state_region'], $c['postal_code'], $c['country_code']]));
?>
<div class="kaar-booking kaar-desk__columns">
    <div>
        <h2><?php echo Text::_('COM_KAARBOOKING_BOOKINGS'); ?></h2>
        <?php if (!$this->bookings) : ?><p><?php echo Text::_('COM_KAARBOOKING_CUSTOMER_NO_BOOKINGS'); ?></p><?php else : ?>
            <ul class="kaar-rows">
                <?php foreach ($this->bookings as $booking) : ?>
                    <li><?php echo Ui::link('view=booking&id=' . (int) $booking['id'], $this->time->display((string) $booking['departure_at'], 'j M Y, g:i a')); ?>
                        <span><?php echo $this->escape(trim($booking['origin_text'] . ' ' . ($booking['destination_text'] !== '' ? Text::_('COM_KAARBOOKING_ROUTE_TO') . ' ' . $booking['destination_text'] : ''))); ?></span>
                        <?php echo Ui::badge(Ui::label('STATUS_', (string) $booking['status'])); ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($this->total > count($this->bookings)) : ?><p><?php echo Ui::link('view=bookings&filter[search]=customer:' . (int) $c['id'], Text::sprintf('COM_KAARBOOKING_ALL_N_BOOKINGS', $this->total)); ?></p><?php endif; ?>
        <?php endif; ?>
        <?php if ($this->canVerify) : ?>
            <h2 class="mt-4"><?php echo Text::_('COM_KAARBOOKING_TAB_IDENTITY'); ?></h2>
            <?php if (!$this->documents) : ?><p><?php echo Text::_('COM_KAARBOOKING_CUSTOMER_NO_PAPERS'); ?></p><?php else : ?>
                <ul class="kaar-rows"><?php foreach ($this->documents as $document) : ?><li><?php echo Ui::link('view=kyc&layout=review&id=' . (int) $document['id'], (string) $document['title']); ?><span></span><?php echo KycView::status((string) $document['status']); ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <p><?php echo Ui::link('view=kyc&layout=upload&subject=customer&subject_id=' . (int) $c['id'], Text::_('COM_KAARBOOKING_ADD_PAPER')); ?></p>
        <?php endif; ?>
    </div>
    <aside>
        <h2><?php echo Text::_('COM_KAARBOOKING_PROFILE'); ?></h2>
        <dl class="kaar-facts">
            <dt><?php echo Text::_('JGLOBAL_EMAIL'); ?></dt><dd><?php echo $this->escape($c['email']); ?><small><?php echo Text::_($c['email_verified_at'] ? 'COM_KAARBOOKING_EMAIL_CONFIRMED' : 'COM_KAARBOOKING_EMAIL_NOT_CONFIRMED'); ?></small></dd>
            <?php if ($place !== '') : ?><dt><?php echo Text::_('COM_KAARBOOKING_PLACE'); ?></dt><dd><?php echo $this->escape($place); ?></dd><?php endif; ?>
            <dt><?php echo Text::_('COM_KAARBOOKING_IDENTITY'); ?></dt><dd><?php echo Ui::badge(Ui::label('IDENTITY_', (string) $c['kyc_status'])); ?></dd>
            <dt><?php echo Text::_('COM_KAARBOOKING_APPROVAL'); ?></dt><dd><?php echo Ui::badge(Ui::label('APPROVAL_', (string) $c['approval_status'])); ?></dd>
        </dl>
        <?php if ($this->canApprove) : ?>
            <form method="post" action="<?php echo Route::_('index.php?option=com_kaarbooking&task=customers.decide'); ?>">
                <h2><?php echo Text::_('COM_KAARBOOKING_CHANGE_APPROVAL'); ?></h2>
                <label class="form-label" for="kaar-decision"><?php echo Text::_('COM_KAARBOOKING_APPROVAL'); ?></label>
                <select class="form-select mb-3" id="kaar-decision" name="decision"><?php foreach (['approved', 'pending', 'rejected', 'suspended'] as $decision) : ?><option value="<?php echo $decision; ?>"<?php echo $c['approval_status'] === $decision ? ' selected' : ''; ?>><?php echo Text::_('COM_KAARBOOKING_APPROVAL_' . strtoupper($decision)); ?></option><?php endforeach; ?></select>
                <label class="form-label" for="kaar-reason"><?php echo Text::_('COM_KAARBOOKING_APPROVAL_REASON'); ?></label>
                <input class="form-control mb-3" id="kaar-reason" name="reason" maxlength="500">
                <button class="btn btn-primary"><?php echo Text::_('COM_KAARBOOKING_SAVE_DECISION'); ?></button>
                <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        <?php endif; ?>
    </aside>
</div>