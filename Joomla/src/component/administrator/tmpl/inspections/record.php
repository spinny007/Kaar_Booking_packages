<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Inspections\HtmlView $this */
?>
<form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=vehicles.inspect'); ?>" method="post" class="kaar-booking kaar-form">
    <div class="kaar-desk__fields">
        <div><label class="form-label" for="kaar-vehicle"><?php echo Text::_('COM_KAARBOOKING_CHOOSE_VEHICLE'); ?></label>
            <select class="form-select" id="kaar-vehicle" name="vehicle_id" required><option value=""><?php echo Text::_('COM_KAARBOOKING_SELECT_OPTION'); ?></option>
                <?php foreach ($this->vehicles as $vehicle) : ?><option value="<?php echo (int) $vehicle['id']; ?>"<?php echo (int) $vehicle['id'] === $this->vehicleId ? ' selected' : ''; ?>><?php echo $this->escape(trim($vehicle['registration_number'] . ', ' . $vehicle['make'] . ' ' . $vehicle['model'], ' ,')); ?></option><?php endforeach; ?>
            </select></div>
        <div><label class="form-label" for="kaar-date"><?php echo Text::_('JDATE'); ?></label><input class="form-control" id="kaar-date" type="date" name="inspection_date" value="<?php echo date('Y-m-d'); ?>" required></div>
        <div><label class="form-label" for="kaar-odometer"><?php echo Text::_('COM_KAARBOOKING_ODOMETER_KM'); ?></label><input class="form-control" id="kaar-odometer" type="number" min="0" step="0.1" name="odometer_km"></div>
        <div><label class="form-label" for="kaar-driver"><?php echo Text::_('COM_KAARBOOKING_DRIVER_PRESENT'); ?></label>
            <select class="form-select" id="kaar-driver" name="driver_id"><option value=""><?php echo Text::_('COM_KAARBOOKING_NOBODY'); ?></option>
                <?php foreach ($this->drivers as $driver) : ?><option value="<?php echo (int) $driver['id']; ?>"><?php echo $this->escape($driver['display_name']); ?></option><?php endforeach; ?>
            </select></div>
    </div>
    <fieldset><legend><?php echo Text::_('COM_KAARBOOKING_CHECKED'); ?></legend>
        <?php foreach (['identity', 'roadworthy', 'safety', 'cleanliness'] as $check) : ?>
            <div class="form-check"><input class="form-check-input" type="checkbox" id="kaar-<?php echo $check; ?>" name="check_<?php echo $check; ?>" value="1"><label class="form-check-label" for="kaar-<?php echo $check; ?>"><?php echo Text::_('COM_KAARBOOKING_CHECK_' . strtoupper($check)); ?></label></div>
        <?php endforeach; ?>
    </fieldset>
    <fieldset><legend><?php echo Text::_('COM_KAARBOOKING_RESULT'); ?></legend>
        <?php foreach (['passed', 'conditional', 'failed'] as $result) : ?>
            <div class="form-check"><input class="form-check-input" type="radio" id="kaar-<?php echo $result; ?>" name="result" value="<?php echo $result; ?>" required><label class="form-check-label" for="kaar-<?php echo $result; ?>"><?php echo Text::_('COM_KAARBOOKING_RESULT_' . strtoupper($result)); ?> <small><?php echo Text::_('COM_KAARBOOKING_RESULT_' . strtoupper($result) . '_DESC'); ?></small></label></div>
        <?php endforeach; ?>
    </fieldset>
    <div class="kaar-desk__fields">
        <div><label class="form-label" for="kaar-due"><?php echo Text::_('COM_KAARBOOKING_NEXT_DUE'); ?></label><input class="form-control" id="kaar-due" type="date" name="next_due_date"></div>
    </div>
    <div><label class="form-label" for="kaar-notes"><?php echo Text::_('COM_KAARBOOKING_NOTES'); ?></label><textarea class="form-control" id="kaar-notes" name="notes" rows="3"></textarea></div>
    <button class="btn btn-primary btn-lg"><?php echo Text::_('COM_KAARBOOKING_SAVE_INSPECTION'); ?></button>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>