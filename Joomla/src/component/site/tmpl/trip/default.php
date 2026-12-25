<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** @var KaarBooking\Component\KaarBooking\Site\View\Trip\HtmlView $this */
$b = $this->booking;
$e = fn (mixed $value): string => $this->escape((string) $value);
$currency = (string) $b['currency'];
$total = Money::toMinor((string) $b['total_amount']);
$expired = $b['status'] === 'pending_payment' && !$this->payable;
$key = strtoupper($expired ? 'expired' : (string) $b['status']);
$access = '';

foreach ($this->access as $name => $value) {
    $access .= '<input type="hidden" name="' . $name . '" value="' . $e($value) . '">';
}

$access .= HTMLHelper::_('form.token');
?>
<div class="kaar-booking kaar-booking__trip">
    <?php if ($this->owner) : ?><p><a href="<?php echo Route::_('index.php?option=com_kaarbooking&view=mybookings'); ?>"><?php echo Text::_('COM_KAARBOOKING_MY_BOOKINGS'); ?></a></p><?php endif; ?>
    <header>
        <h1><?php echo Text::_('COM_KAARBOOKING_TRIP_HEADING_' . $key); ?></h1>
        <p><?php echo Text::_('COM_KAARBOOKING_TRIP_TEXT_' . $key); ?></p>
    </header>
    <?php if ($b['attention_code'] === 'cancel_requested') : ?><p class="kaar-booking__message"><?php echo Text::_('COM_KAARBOOKING_CANCEL_WAITING'); ?></p><?php endif; ?>

    <?php if ($this->payable) : ?>
        <section class="kaar-booking__payment" aria-labelledby="kaar-pay">
            <h2 id="kaar-pay"><?php echo Text::sprintf('COM_KAARBOOKING_AMOUNT_DUE', $e(Money::format($total, $currency))); ?></h2>
            <?php if ($this->quote) : ?><p><?php echo Text::sprintf('COM_KAARBOOKING_PRICE_HELD_UNTIL', $e($this->time->display((string) $this->quote['expires_at']))); ?></p><?php endif; ?>
            <?php if ($this->online) : ?>
                <form method="post" action="<?php echo Route::_('index.php?option=com_kaarbooking&task=trip.pay'); ?>"><?php echo $access; ?><button class="kaar-booking__primary"><?php echo Text::_('COM_KAARBOOKING_PAY_ONLINE'); ?></button></form>
            <?php endif; ?>
            <?php if ($this->manual) : ?>
                <h3><?php echo Text::_($this->online ? 'COM_KAARBOOKING_PAY_UPI_ALSO' : 'COM_KAARBOOKING_PAY_UPI'); ?></h3>
                <?php if ($this->manual['qr'] !== '') : ?><img src="<?php echo $e($this->manual['qr']); ?>" alt="<?php echo Text::_('COM_KAARBOOKING_PAY_QR_ALT'); ?>" width="280" height="280" loading="lazy"><?php endif; ?>
                <p><strong><?php echo $e($this->manual['upi']); ?></strong><?php echo $this->manual['payee'] !== '' ? '<br>' . $e($this->manual['payee']) : ''; ?></p>
                <p><?php echo nl2br($e($this->manual['instructions'])); ?></p>
                <p><?php echo Text::sprintf('COM_KAARBOOKING_PAY_REFERENCE_NOTE', $e($b['reference'])); ?></p>
            <?php endif; ?>
            <?php if (!$this->online && !$this->manual) : ?><p><?php echo Text::_('COM_KAARBOOKING_PAY_CONTACT'); ?></p><?php endif; ?>
        </section>
        <?php if ($this->openCheckout) : ?>
            <form data-kaar-razorpay-result method="post" action="<?php echo Route::_('index.php?option=com_kaarbooking&task=trip.verify'); ?>"><?php echo $access; ?>
                <input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($this->vehicle) : ?>
        <section aria-labelledby="kaar-driver">
            <h2 id="kaar-driver"><?php echo Text::_('COM_KAARBOOKING_YOUR_VEHICLE'); ?></h2>
            <p><strong class="kaar-booking__plate"><?php echo $e($this->vehicle['registration_number']); ?></strong> <?php echo $e(trim($this->vehicle['make'] . ' ' . $this->vehicle['model'])); ?></p>
            <?php if ($this->driver) : $dial = preg_replace('/[^+0-9]/', '', (string) $this->driver['phone']); ?>
                <p><?php echo $e($this->driver['display_name']); ?><?php if (strlen($dial) >= 7) : ?>, <a href="tel:<?php echo $e($dial); ?>"><?php echo $e($this->driver['phone']); ?></a><?php endif; ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section aria-labelledby="kaar-details">
        <h2 id="kaar-details"><?php echo Text::_('COM_KAARBOOKING_TRIP_DETAILS'); ?></h2>
        <dl class="kaar-booking__details">
            <dt><?php echo Text::_('COM_KAARBOOKING_FROM'); ?></dt><dd><?php echo $e($b['origin_text']); ?></dd>
            <?php if ($b['destination_text'] !== '') : ?><dt><?php echo Text::_('COM_KAARBOOKING_TO'); ?></dt><dd><?php echo $e($b['destination_text']); ?></dd><?php endif; ?>
            <dt><?php echo Text::_('COM_KAARBOOKING_DEPARTURE'); ?></dt><dd><?php echo $e($this->time->display((string) $b['departure_at'])); ?></dd>
            <?php if ($b['return_at']) : ?><dt><?php echo Text::_('COM_KAARBOOKING_RETURN'); ?></dt><dd><?php echo $e($this->time->display((string) $b['return_at'])); ?></dd><?php endif; ?>
            <dt><?php echo Text::_('COM_KAARBOOKING_PASSENGERS'); ?></dt><dd><?php echo (int) $b['passengers']; ?></dd>
            <dt><?php echo Text::_('COM_KAARBOOKING_REFERENCE'); ?></dt><dd><?php echo $e($b['reference']); ?></dd>
        </dl>
    </section>

    <?php if ($total > 0) : ?>
        <section aria-labelledby="kaar-price">
            <h2 id="kaar-price"><?php echo Text::_('COM_KAARBOOKING_PRICE'); ?></h2>
            <dl class="kaar-booking__details">
                <?php foreach ($this->lines as $line) : ?><dt><?php echo Text::_('COM_KAARBOOKING_LINE_' . strtoupper($line['code'])); ?></dt><dd><?php echo $e(Money::format((int) $line['amountMinor'], $currency)); ?></dd><?php endforeach; ?>
                <dt><strong><?php echo Text::_('COM_KAARBOOKING_TOTAL'); ?></strong></dt><dd><strong><?php echo $e(Money::format($total, $currency)); ?></strong></dd>
            </dl>
        </section>
    <?php endif; ?>

    <?php if ($this->payments) : ?>
        <section aria-labelledby="kaar-receipt" class="kaar-booking__receipt">
            <h2 id="kaar-receipt"><?php echo Text::_('COM_KAARBOOKING_RECEIPT'); ?></h2>
            <?php foreach ($this->payments as $payment) : ?>
                <dl class="kaar-booking__details">
                    <dt><?php echo Text::_('COM_KAARBOOKING_AMOUNT_PAID'); ?></dt><dd><strong><?php echo $e(Money::format(Money::toMinor((string) $payment['amount']), (string) $payment['currency'])); ?></strong></dd>
                    <dt><?php echo Text::_('COM_KAARBOOKING_PAID_ON'); ?></dt><dd><?php echo $e($this->time->display((string) $payment['verified_at'])); ?></dd>
                    <dt><?php echo Text::_('COM_KAARBOOKING_PAID_BY'); ?></dt><dd><?php echo Text::_($payment['provider'] === 'razorpay' ? 'COM_KAARBOOKING_PAID_ONLINE' : 'COM_KAARBOOKING_PAID_DIRECTLY'); ?></dd>
                    <dt><?php echo Text::_('COM_KAARBOOKING_PAYMENT_REFERENCE'); ?></dt><dd><?php echo $e($payment['provider_payment_id']); ?></dd>
                </dl>
            <?php endforeach; ?>
            <button class="kaar-booking__secondary" type="button" data-kaar-print hidden><?php echo Text::_('COM_KAARBOOKING_PRINT_RECEIPT'); ?></button>
        </section>
    <?php endif; ?>

    <?php if ($this->cancel !== '') : ?>
        <details class="kaar-booking__cancel">
            <summary><?php echo Text::_($this->cancel === 'cancel' ? 'COM_KAARBOOKING_CANCEL_BOOKING' : 'COM_KAARBOOKING_ASK_TO_CANCEL'); ?></summary>
            <form method="post" action="<?php echo Route::_('index.php?option=com_kaarbooking&task=trip.cancel'); ?>" class="kaar-booking__form">
                <p><?php echo Text::_($this->cancel === 'cancel' ? 'COM_KAARBOOKING_CANCEL_BOOKING_DESC' : 'COM_KAARBOOKING_ASK_TO_CANCEL_DESC'); ?></p>
                <div class="kaar-booking__field"><label for="kaar-cancel-reason"><?php echo Text::_('COM_KAARBOOKING_CANCEL_REASON'); ?></label><input id="kaar-cancel-reason" name="reason" type="text" maxlength="500"></div>
                <div><button class="kaar-booking__danger"><?php echo Text::_($this->cancel === 'cancel' ? 'COM_KAARBOOKING_CANCEL_BOOKING' : 'COM_KAARBOOKING_ASK_TO_CANCEL'); ?></button></div>
                <?php echo $access; ?>
            </form>
        </details>
    <?php endif; ?>
</div>
