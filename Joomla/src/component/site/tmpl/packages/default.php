<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** @var KaarBooking\Component\KaarBooking\Site\View\Packages\HtmlView $this */
?>
<div class="kaar-booking">
    <h1><?php echo Text::_('COM_KAARBOOKING_PACKAGES_HEADING'); ?></h1>
    <?php if (!$this->packages) : ?><p><?php echo Text::_('COM_KAARBOOKING_NO_PACKAGES'); ?></p><?php endif; ?>
    <div class="kaar-booking__package-grid">
        <?php foreach ($this->packages as $package) : ?>
            <article class="kaar-booking__package-card">
                <div class="kaar-booking__package-body">
                    <h2><?php echo $this->escape($package['title']); ?></h2>
                    <p><?php echo Text::plural('COM_KAARBOOKING_N_DAYS', (int) $package['duration_days']) . ', ' . Text::plural('COM_KAARBOOKING_N_NIGHTS', (int) $package['duration_nights']); ?></p>
                    <p><?php echo $this->escape($package['summary'] ?? ''); ?></p>
                    <?php if ($package['items']) : ?>
                        <details><summary><?php echo Text::_('COM_KAARBOOKING_WHAT_IS_INCLUDED'); ?></summary>
                            <ul><?php foreach ($package['items'] as $item) : ?><li><?php echo $this->escape($item); ?></li><?php endforeach; ?></ul>
                        </details>
                    <?php endif; ?>
                    <p class="kaar-booking__price"><?php echo $this->escape(Money::format($package['price'], (string) $package['currency'])); ?><?php echo $package['booking_mode'] === 'per_seat' ? ' ' . Text::_('COM_KAARBOOKING_PER_PERSON') : ''; ?></p>
                </div>
                <a class="kaar-booking__primary" href="<?php echo Route::_('index.php?option=com_kaarbooking&view=booking&package_id=' . (int) $package['id']); ?>"><?php echo Text::_('COM_KAARBOOKING_BOOK_PACKAGE'); ?><span class="visually-hidden">, <?php echo $this->escape($package['title']); ?></span></a>
            </article>
        <?php endforeach; ?>
    </div>
</div>