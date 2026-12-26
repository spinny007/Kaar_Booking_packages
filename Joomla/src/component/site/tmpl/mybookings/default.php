<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Payment\Balance;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** @var KaarBooking\Component\KaarBooking\Site\View\Mybookings\HtmlView $this */
$book = Route::_('index.php?option=com_kaarbooking&view=booking');
?>
<div class="kaar-booking kaar-booking__mine">
    <h1><?php echo Text::_('COM_KAARBOOKING_MY_BOOKINGS'); ?></h1>
    <?php if (!$this->bookings) : ?>
        <p><?php echo Text::_('COM_KAARBOOKING_NO_BOOKINGS_YET'); ?></p>
        <p><a class="kaar-booking__primary" href="<?php echo $book; ?>"><?php echo Text::_('COM_KAARBOOKING_BOOK_HEADING'); ?></a></p>
    <?php else : ?>
        <ul class="kaar-booking__list">
            <?php foreach ($this->bookings as $b) : $balance = Balance::of($b); $pay = $b['status'] === 'pending_payment'; $open = $balance->kept() > 0 && Balance::collects($b['status']) ? $balance->due() : 0; ?>
                <li>
                    <div>
                        <h2><?php echo $this->escape($b['origin_text']); ?><?php echo $b['destination_text'] !== '' ? ' ' . Text::_('COM_KAARBOOKING_ROUTE_TO') . ' ' . $this->escape($b['destination_text']) : ''; ?></h2>
                        <p><?php echo $this->escape($this->time->display((string) $b['departure_at'])); ?></p>
                        <?php if ($b['vehicle']) : ?><p><?php echo $this->escape(trim($b['vehicle'], ' ,')); ?><?php echo $b['driver'] ? '<br>' . Text::sprintf('COM_KAARBOOKING_DRIVER_NAME', $this->escape($b['driver'])) : ''; ?></p><?php endif; ?>
                    </div>
                    <div>
                        <p><strong><?php echo Text::_($b['attention_code'] === 'cancel_requested' ? 'COM_KAARBOOKING_SHORT_CANCEL_REQUESTED' : 'COM_KAARBOOKING_SHORT_' . strtoupper((string) $b['status'])); ?></strong></p>
                        <?php if ($balance->total > 0) : ?><p><?php echo $this->escape(Money::format($balance->price(), (string) $b['currency'])); ?><?php echo $b['payment_status'] === 'paid' ? ', ' . Text::_('COM_KAARBOOKING_PAID') : ''; ?><?php echo $open > 0 ? '<br>' . Text::sprintf('COM_KAARBOOKING_STILL_TO_PAY_N', $this->escape(Money::format($open, (string) $b['currency']))) : ''; ?></p><?php endif; ?>
                        <p><a class="<?php echo $pay ? 'kaar-booking__primary' : 'kaar-booking__secondary'; ?>" href="<?php echo Route::_('index.php?option=com_kaarbooking&view=trip&ref=' . rawurlencode((string) $b['reference'])); ?>"><?php echo Text::_($pay ? 'COM_KAARBOOKING_SEE_AND_PAY' : 'COM_KAARBOOKING_SEE_DETAILS'); ?><span class="visually-hidden">, <?php echo $this->escape($b['reference']); ?></span></a></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php echo $this->pagination->pagesTotal > 1 ? $this->pagination->getPagesLinks() : ''; ?>
        <p><a href="<?php echo $book; ?>"><?php echo Text::_('COM_KAARBOOKING_BOOK_ANOTHER'); ?></a></p>
    <?php endif; ?>
</div>