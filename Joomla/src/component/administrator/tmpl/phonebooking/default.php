<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Phonebooking\HtmlView $this */
$v = fn (string $name): string => $this->escape($this->values[$name] ?? '');
$field = function (string $name, string $label, string $type = 'text', string $extra = '') use ($v): void {
    echo '<div><label class="form-label" for="kaar-' . $name . '">' . Text::_($label) . '</label>'
        . '<input class="form-control" id="kaar-' . $name . '" name="' . $name . '" type="' . $type . '" value="' . $v($name) . '" ' . $extra . '></div>';
};
$options = function (string $name, array $choices) use ($v): void {
    foreach ($choices as $value => $label) {
        echo '<option value="' . $value . '"' . ((string) $value === ($this->values[$name] ?? '') ? ' selected' : '') . '>' . $this->escape($label) . '</option>';
    }
};
$services = [];

foreach (['outstation_one_way', 'outstation_round_trip', 'airport', 'hourly', 'half_day', 'full_day', 'wedding_event'] as $service) {
    $services[$service] = Text::_('COM_KAARBOOKING_SERVICE_' . strtoupper($service));
}
?>
<form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=booking.createPhone'); ?>" method="post" class="kaar-booking kaar-form" data-kaar-phone>
    <fieldset><legend><?php echo Text::_('COM_KAARBOOKING_CUSTOMER'); ?></legend>
        <div class="kaar-desk__fields">
            <?php $field('customer_name', 'COM_KAARBOOKING_CUSTOMER_NAME', 'text', 'required maxlength="190"'); ?>
            <?php $field('customer_phone', 'COM_KAARBOOKING_PHONE', 'tel', 'required maxlength="40"'); ?>
            <?php $field('customer_email', 'COM_KAARBOOKING_EMAIL_OPTIONAL', 'email', 'maxlength="190"'); ?>
        </div>
    </fieldset>
    <fieldset><legend><?php echo Text::_('COM_KAARBOOKING_TRIP'); ?></legend>
        <div class="kaar-desk__fields">
            <div><label class="form-label" for="kaar-service"><?php echo Text::_('COM_KAARBOOKING_SERVICE_TYPE'); ?></label>
                <select class="form-select" id="kaar-service" name="service_type"><?php $options('service_type', $services); ?></select></div>
            <?php if ($this->packages) : ?>
                <div><label class="form-label" for="kaar-package"><?php echo Text::_('COM_KAARBOOKING_PACKAGE_INSTEAD'); ?></label>
                    <select class="form-select" id="kaar-package" name="package_id"><option value=""><?php echo Text::_('COM_KAARBOOKING_NO_PACKAGE'); ?></option><?php $options('package_id', array_column($this->packages, 'title', 'id')); ?></select></div>
            <?php endif; ?>
            <?php $field('origin_text', 'COM_KAARBOOKING_ORIGIN', 'text', 'required maxlength="500"'); ?>
            <?php $field('destination_text', 'COM_KAARBOOKING_DESTINATION', 'text', 'maxlength="500"'); ?>
            <?php $field('departure_at', 'COM_KAARBOOKING_DEPARTURE', 'datetime-local', 'required'); ?>
            <?php $field('return_at', 'COM_KAARBOOKING_RETURN', 'datetime-local'); ?>
        </div>
    </fieldset>
    <fieldset><legend><?php echo Text::_('COM_KAARBOOKING_CHOOSE_VEHICLE'); ?></legend>
        <div class="kaar-desk__fields">
            <?php $field('passengers', 'COM_KAARBOOKING_PASSENGERS', 'number', 'required min="1" max="100"'); ?>
            <div><label class="form-label" for="kaar-type"><?php echo Text::_('COM_KAARBOOKING_VEHICLE_TYPE'); ?></label>
                <select class="form-select" id="kaar-type" name="vehicle_type_id"><option value=""><?php echo Text::_('COM_KAARBOOKING_ANY_VEHICLE_TYPE'); ?></option><?php $options('vehicle_type_id', array_column($this->types, 'title', 'id')); ?></select></div>
            <?php if ($this->withDriver && $this->selfDrive) : ?>
                <div><label class="form-label" for="kaar-mode"><?php echo Text::_('COM_KAARBOOKING_DRIVER_MODE'); ?></label>
                    <select class="form-select" id="kaar-mode" name="driver_mode"><?php $options('driver_mode', ['with_driver' => Text::_('COM_KAARBOOKING_WITH_DRIVER'), 'self_drive' => Text::_('COM_KAARBOOKING_SELF_DRIVE')]); ?></select></div>
            <?php else : ?>
                <input type="hidden" name="driver_mode" value="<?php echo $this->withDriver ? 'with_driver' : 'self_drive'; ?>">
            <?php endif; ?>
        </div>
        <label class="form-label mt-3" for="kaar-notes"><?php echo Text::_('COM_KAARBOOKING_CALL_NOTES'); ?></label>
        <textarea class="form-control" id="kaar-notes" name="admin_notes" rows="3" maxlength="2000"><?php echo $v('admin_notes'); ?></textarea>
    </fieldset>
    <button class="btn btn-primary btn-lg"><?php echo Text::_('COM_KAARBOOKING_CREATE_BOOKING'); ?></button>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>