<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** @var KaarBooking\Component\KaarBooking\Site\View\Booking\HtmlView $this */
$v = fn (string $name): string => $this->escape((string) ($this->values[$name] ?? ''));
$services = ['outstation_one_way' => 'ONE_WAY', 'outstation_round_trip' => 'ROUND_TRIP', 'airport' => 'AIRPORT', 'hourly' => 'HOURLY', 'half_day' => 'HALF_DAY', 'full_day' => 'FULL_DAY'];
$selected = isset($services[$this->values['service_type']]) ? $this->values['service_type'] : 'outstation_one_way';
?>
<div class="kaar-booking kaar-booking__search" data-kaar-booking>
    <h1><?php echo $this->package ? $this->escape($this->package['title']) : Text::_('COM_KAARBOOKING_BOOK_HEADING'); ?></h1>
    <?php if ($this->package) : ?>
        <p><?php echo $this->escape($this->package['summary']); ?></p>
        <p class="kaar-booking__price"><?php echo $this->escape(Money::format(Money::toMinor((string) $this->package['base_price']), (string) $this->package['currency'])); ?><?php echo $this->package['booking_mode'] === 'per_seat' ? ' ' . Text::_('COM_KAARBOOKING_PER_PERSON') : ''; ?></p>
    <?php endif; ?>
    <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=booking.submit'); ?>" method="post" class="kaar-booking__form">
        <?php if ($this->package) : ?>
            <input type="hidden" name="package_id" value="<?php echo (int) $this->package['id']; ?>"><input type="hidden" name="service_type" value="tour_package">
        <?php else : ?>
            <fieldset class="kaar-booking__services"><legend><?php echo Text::_('COM_KAARBOOKING_TRIP_TYPE'); ?></legend>
                <?php foreach ($services as $value => $label) : ?>
                    <label><input type="radio" name="service_type" value="<?php echo $value; ?>"<?php echo $value === $selected ? ' checked' : ''; ?>> <span><?php echo Text::_('COM_KAARBOOKING_' . $label); ?></span></label>
                <?php endforeach; ?>
            </fieldset>
        <?php endif; ?>
        <div class="kaar-booking__fields">
            <label><?php echo Text::_('COM_KAARBOOKING_PICKUP'); ?><input name="origin_text" type="text" maxlength="500" autocomplete="street-address" required value="<?php echo $v('origin_text'); ?>"></label>
            <?php if (!$this->package) : ?><label><?php echo Text::_('COM_KAARBOOKING_TO'); ?><input name="destination_text" type="text" maxlength="500" value="<?php echo $v('destination_text'); ?>"></label><?php endif; ?>
            <label><?php echo Text::_('COM_KAARBOOKING_DEPARTURE'); ?><input name="departure_at" type="datetime-local" min="<?php echo $this->earliest; ?>" required value="<?php echo $v('departure_at'); ?>"></label>
            <?php if (!$this->package) : ?><label data-kaar-return><?php echo Text::_('COM_KAARBOOKING_RETURN'); ?><input name="return_at" type="datetime-local" min="<?php echo $this->earliest; ?>" value="<?php echo $v('return_at'); ?>"></label><?php endif; ?>
            <label><?php echo Text::_('COM_KAARBOOKING_PASSENGERS'); ?><input name="passengers" type="number" min="1" max="100" required value="<?php echo $v('passengers'); ?>"></label>
            <?php if (!$this->package) : ?>
                <label><?php echo Text::_('COM_KAARBOOKING_VEHICLE'); ?><select name="vehicle_type_id"><option value=""><?php echo Text::_('COM_KAARBOOKING_ANY_VEHICLE'); ?></option><?php foreach ($this->vehicleTypes as $type) : ?><option value="<?php echo (int) $type['id']; ?>"<?php echo (string) $type['id'] === (string) $this->values['vehicle_type_id'] ? ' selected' : ''; ?>><?php echo $this->escape($type['title']); ?>, <?php echo Text::sprintf('COM_KAARBOOKING_UP_TO', (int) $type['passenger_capacity']); ?></option><?php endforeach; ?></select></label>
            <?php endif; ?>
            <?php if ($this->withDriver && $this->selfDrive && !$this->package) : ?>
                <label><?php echo Text::_('COM_KAARBOOKING_DRIVER'); ?><select name="driver_mode"><option value="with_driver"><?php echo Text::_('COM_KAARBOOKING_WITH_DRIVER'); ?></option><option value="self_drive"<?php echo $this->values['driver_mode'] === 'self_drive' ? ' selected' : ''; ?>><?php echo Text::_('COM_KAARBOOKING_SELF_DRIVE'); ?></option></select></label>
            <?php else : ?>
                <input type="hidden" name="driver_mode" value="<?php echo $this->withDriver ? 'with_driver' : 'self_drive'; ?>">
            <?php endif; ?>
        </div>
        <h2><?php echo Text::_('COM_KAARBOOKING_YOUR_DETAILS'); ?></h2>
        <div class="kaar-booking__fields">
            <label><?php echo Text::_('COM_KAARBOOKING_NAME'); ?><input name="customer_name" type="text" maxlength="190" autocomplete="name" required value="<?php echo $v('customer_name'); ?>"></label>
            <label><?php echo Text::_('COM_KAARBOOKING_PHONE'); ?><input name="customer_phone" type="tel" maxlength="40" autocomplete="tel" required value="<?php echo $v('customer_phone'); ?>"></label>
            <label><?php echo Text::_('COM_KAARBOOKING_EMAIL'); ?><input name="customer_email" type="email" maxlength="190" autocomplete="email" required value="<?php echo $v('customer_email'); ?>"></label>
        </div>
        <p class="kaar-booking__notice"><?php echo Text::_('COM_KAARBOOKING_REQUEST_NOTICE'); ?></p>
        <button class="kaar-booking__primary" type="submit"><?php echo Text::_('COM_KAARBOOKING_REQUEST_BUTTON'); ?></button>
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
