<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingQueue;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Bookings\HtmlView $this */
?>
<?php if ($this->canInstallDemo) : ?>
    <details class="kaar-notice">
        <summary><?php echo Text::_('COM_KAARBOOKING_DEMO_TITLE'); ?></summary>
        <p><?php echo Text::_('COM_KAARBOOKING_DEMO_DESCRIPTION'); ?></p>
        <form method="post" action="<?php echo Route::_('index.php?option=com_kaarbooking&task=demo.install'); ?>">
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" value="1" name="confirm_demo" id="kaar-confirm-demo" required>
                <label class="form-check-label" for="kaar-confirm-demo"><?php echo Text::_('COM_KAARBOOKING_DEMO_CONFIRM'); ?></label>
            </div>
            <button class="btn btn-secondary" type="submit"><?php echo Text::_('COM_KAARBOOKING_DEMO_INSTALL'); ?></button>
            <?php echo HTMLHelper::_('form.token'); ?>
        </form>
    </details>
<?php endif; ?>
<?php foreach (['blocked', 'expiring'] as $warning) : ?>
    <?php if ($this->papers[$warning] > 0) : ?>
        <p class="kaar-notice"><?php echo Text::plural('COM_KAARBOOKING_N_PAPERS_' . strtoupper($warning), $this->papers[$warning]); ?>
            <a href="<?php echo Route::_('index.php?option=com_kaarbooking&view=onboarding'); ?>"><?php echo Text::_('COM_KAARBOOKING_SEE_READINESS'); ?></a></p>
    <?php endif; ?>
<?php endforeach; ?>
<nav class="kaar-tabs" aria-label="<?php echo Text::_('COM_KAARBOOKING_QUEUES'); ?>">
    <?php echo Ui::logo(ComponentHelper::getParams('com_kaarbooking')); ?>
    <ul>
        <?php foreach (BookingQueue::cases() as $queue) : ?>
            <li><a href="<?php echo Route::_('index.php?option=com_kaarbooking&view=bookings&filter[search]=&queue=' . $queue->value); ?>"<?php echo $queue === $this->queue ? ' aria-current="page"' : ''; ?>><?php echo Text::_('COM_KAARBOOKING_QUEUE_' . strtoupper($queue->value)); ?> <span class="kaar-tabs__count"><?php echo $this->counts[$queue->value]; ?></span></a></li>
        <?php endforeach; ?>
    </ul>
</nav>
<?php if ($this->version !== '') : ?><p class="kaar-version"><?php echo Text::sprintf('COM_KAARBOOKING_VERSION', $this->escape($this->version)); ?></p><?php endif; ?>