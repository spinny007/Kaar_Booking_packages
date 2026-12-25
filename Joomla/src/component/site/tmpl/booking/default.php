<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var KaarBooking\Component\KaarBooking\Site\View\Booking\HtmlView $this */
$v = fn (string $name): string => $this->escape((string) ($this->values[$name] ?? ''));
$services = ['outstation_one_way' => 'ONE_WAY', 'outstation_round_trip' => 'ROUND_TRIP', 'airport' => 'AIRPORT', 'hourly' => 'HOURLY', 'half_day' => 'HALF_DAY', 'full_day' => 'FULL_DAY'];
$selected = isset($services[$this->values['service_type']]) ? $this->values['service_type'] : 'outstation_one_way';
$problem = fn (string $name): string => ($this->problem['field'] ?? '') === $name ? (string) $this->problem['message'] : '';
$message = fn (string $name): string => $problem($name) !== '' ? '<span class="kaar-booking__problem" id="kaar-problem">' . $this->escape($problem($name)) . '</span>' : '';
$mark = static fn (string $name): string => $problem($name) !== '' ? ' aria-invalid="true" aria-describedby="kaar-problem" autofocus' : '';
$field = function (string $name, string $label, string $type, string $extra = '') use ($v, $mark, $message): string {
    return '<div class="kaar-booking__field"><label for="kaar-' . $name . '">' . Text::_($label) . '</label><input id="kaar-' . $name . '" name="' . $name . '" type="' . $type . '" value="' . $v($name) . '" ' . $extra . $mark($name) . '>' . $message($name) . '</div>';
};
?>
<div class="kaar-booking kaar-booking__search" data-kaar-booking data-estimate="<?php echo Route::_('index.php?option=com_kaarbooking&task=booking.estimate&format=json'); ?>">
    <h1><?php echo $this->package ? $this->escape($this->package['title']) : Text::_('COM_KAARBOOKING_BOOK_HEADING'); ?></h1>
    <?php if ($this->package) : ?>
        <p><?php echo $this->escape($this->package['summary']); ?></p>
        <p><?php echo Text::plural('COM_KAARBOOKING_N_DAYS', (int) $this->package['duration_days']) . ', ' . Text::plural('COM_KAARBOOKING_N_NIGHTS', (int) $this->package['duration_nights']); ?></p>
        <p class="kaar-booking__price" data-kaar-package-price role="status"><?php echo $this->escape($this->packagePrice); ?></p>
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
            <?php echo $field('origin_text', 'COM_KAARBOOKING_PICKUP', 'text', 'maxlength="500" autocomplete="street-address" required'); ?>
            <?php echo $this->package ? '' : $field('destination_text', 'COM_KAARBOOKING_TO', 'text', 'maxlength="500"'); ?>
            <?php echo $field('departure_at', 'COM_KAARBOOKING_DEPARTURE', 'datetime-local', 'min="' . $this->earliest . '" required'); ?>
            <?php if (!$this->package) : ?><div data-kaar-return><?php echo $field('return_at', 'COM_KAARBOOKING_RETURN', 'datetime-local', 'min="' . $this->earliest . '"'); ?></div><?php endif; ?>
            <?php echo $field('passengers', 'COM_KAARBOOKING_PASSENGERS', 'number', 'min="1" max="' . ($this->package && (int) $this->package['capacity'] > 0 ? (int) $this->package['capacity'] : 100) . '" required'); ?>
            <?php if ($this->withDriver && $this->selfDrive && !$this->package) : ?>
                <div class="kaar-booking__field"><label for="kaar-driver-mode"><?php echo Text::_('COM_KAARBOOKING_DRIVER'); ?></label><select id="kaar-driver-mode" name="driver_mode"<?php echo $mark('driver_mode'); ?>><option value="with_driver"><?php echo Text::_('COM_KAARBOOKING_WITH_DRIVER'); ?></option><option value="self_drive"<?php echo $this->values['driver_mode'] === 'self_drive' ? ' selected' : ''; ?>><?php echo Text::_('COM_KAARBOOKING_SELF_DRIVE'); ?></option></select><?php echo $message('driver_mode'); ?></div>
            <?php else : ?>
                <input type="hidden" name="driver_mode" value="<?php echo $this->withDriver ? 'with_driver' : 'self_drive'; ?>">
            <?php endif; ?>
        </div>
        <?php if ($this->vehicles) : ?>
            <fieldset class="kaar-booking__vehicles"<?php echo $problem('vehicle_type_id') !== '' ? ' aria-describedby="kaar-problem"' : ''; ?>><legend><?php echo Text::_('COM_KAARBOOKING_VEHICLE'); ?></legend>
                <p class="kaar-booking__notice"><?php echo Text::_('COM_KAARBOOKING_ESTIMATE_NOTICE'); ?></p>
                <?php echo $message('vehicle_type_id'); ?>
                <label class="kaar-booking__vehicle"><input type="radio" name="vehicle_type_id" value=""<?php echo $this->values['vehicle_type_id'] === '' ? ' checked' : ''; ?>><span><strong><?php echo Text::_('COM_KAARBOOKING_ANY_VEHICLE'); ?></strong><small><?php echo Text::_('COM_KAARBOOKING_ANY_VEHICLE_DESC'); ?></small></span></label>
                <?php foreach ($this->vehicles as $vehicle) : ?>
                    <label class="kaar-booking__vehicle" data-kaar-vehicle="<?php echo $vehicle['id']; ?>">
                        <input type="radio" name="vehicle_type_id" value="<?php echo $vehicle['id']; ?>"<?php echo $vehicle['blocked'] !== '' ? ' disabled' : ((string) $vehicle['id'] === $this->values['vehicle_type_id'] ? ' checked' : ''); ?>>
                        <span><strong><?php echo $this->escape($vehicle['title']); ?></strong><small><?php echo Text::sprintf('COM_KAARBOOKING_CAPACITY', $vehicle['capacity'], $vehicle['luggage']); ?></small></span>
                        <span class="kaar-booking__estimate"><strong data-price><?php echo $this->escape($vehicle['price']); ?></strong><small data-note><?php echo $this->escape($vehicle['blocked'] ?: $vehicle['note']); ?></small></span>
                    </label>
                <?php endforeach; ?>
                <p class="visually-hidden" role="status" data-kaar-status data-text="<?php echo Text::_('COM_KAARBOOKING_ESTIMATES_UPDATED'); ?>"></p>
            </fieldset>
        <?php endif; ?>
        <fieldset class="kaar-booking__contact"><legend><?php echo Text::_('COM_KAARBOOKING_YOUR_DETAILS'); ?></legend>
            <div class="kaar-booking__fields">
                <?php echo $field('customer_name', 'COM_KAARBOOKING_NAME', 'text', 'maxlength="190" autocomplete="name" required'); ?>
                <?php echo $field('customer_phone', 'COM_KAARBOOKING_PHONE', 'tel', 'maxlength="40" autocomplete="tel" required'); ?>
                <?php echo $field('customer_email', 'COM_KAARBOOKING_EMAIL', 'email', 'maxlength="190" autocomplete="email" required'); ?>
            </div>
        </fieldset>
        <p class="kaar-booking__notice"><?php echo Text::_('COM_KAARBOOKING_REQUEST_NOTICE'); ?></p>
        <div><button class="kaar-booking__primary" type="submit"><?php echo Text::_('COM_KAARBOOKING_REQUEST_BUTTON'); ?></button></div>
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>