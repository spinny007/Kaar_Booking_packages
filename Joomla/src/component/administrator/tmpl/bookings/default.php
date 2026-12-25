<?php

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$statusLabels = [
    'pending_admin_review' => Text::_('COM_KAARBOOKING_STATUS_PENDING_ADMIN_REVIEW'),
    'quoted' => Text::_('COM_KAARBOOKING_STATUS_QUOTED'),
    'pending_payment' => Text::_('COM_KAARBOOKING_STATUS_PENDING_PAYMENT'),
    'paid_pending_confirmation' => Text::_('COM_KAARBOOKING_STATUS_PAID_PENDING_CONFIRMATION'),
    'confirmed' => Text::_('COM_KAARBOOKING_STATUS_CONFIRMED'),
    'allocated' => Text::_('COM_KAARBOOKING_STATUS_ALLOCATED'),
    'in_progress' => Text::_('COM_KAARBOOKING_STATUS_IN_PROGRESS'),
    'completed' => Text::_('COM_KAARBOOKING_STATUS_COMPLETED'),
    'rejected' => Text::_('COM_KAARBOOKING_STATUS_REJECTED'),
    'cancelled' => Text::_('COM_KAARBOOKING_STATUS_CANCELLED'),
    'no_show' => Text::_('COM_KAARBOOKING_STATUS_NO_SHOW'),
];
$serviceLabels = [
    'outstation_one_way' => Text::_('COM_KAARBOOKING_SERVICE_OUTSTATION_ONE_WAY'),
    'outstation_round_trip' => Text::_('COM_KAARBOOKING_SERVICE_OUTSTATION_ROUND_TRIP'),
    'airport' => Text::_('COM_KAARBOOKING_SERVICE_AIRPORT'),
    'airport_transfer' => Text::_('COM_KAARBOOKING_SERVICE_AIRPORT'),
    'hourly' => Text::_('COM_KAARBOOKING_SERVICE_HOURLY'),
    'half_day' => Text::_('COM_KAARBOOKING_SERVICE_HALF_DAY'),
    'full_day' => Text::_('COM_KAARBOOKING_SERVICE_FULL_DAY'),
    'tour_package' => Text::_('COM_KAARBOOKING_SERVICE_TOUR_PACKAGE'),
    'wedding_event' => Text::_('COM_KAARBOOKING_SERVICE_WEDDING_EVENT'),
];
$sourceLabels = [
    'phone' => Text::_('COM_KAARBOOKING_SOURCE_PHONE'),
    'website' => Text::_('COM_KAARBOOKING_SOURCE_WEBSITE'),
    'administrator' => Text::_('COM_KAARBOOKING_SOURCE_ADMINISTRATOR'),
    'flutter_customer' => Text::_('COM_KAARBOOKING_SOURCE_MOBILE_APP'),
    'realtime_dispatch' => Text::_('COM_KAARBOOKING_SOURCE_REALTIME_DISPATCH'),
];
$paymentLabels = [
    'unpaid' => Text::_('COM_KAARBOOKING_PAYMENT_UNPAID'),
    'pending' => Text::_('COM_KAARBOOKING_PAYMENT_PENDING'),
    'paid' => Text::_('COM_KAARBOOKING_PAYMENT_PAID'),
    'failed' => Text::_('COM_KAARBOOKING_PAYMENT_FAILED'),
    'refunded' => Text::_('COM_KAARBOOKING_PAYMENT_REFUNDED'),
];
$transitions = [
    'pending_admin_review' => ['quoted', 'pending_payment', 'rejected', 'cancelled'],
    'quoted' => ['pending_payment', 'cancelled'],
    'pending_payment' => ['cancelled'],
    'paid_pending_confirmation' => ['confirmed', 'rejected', 'cancelled'],
    'confirmed' => ['cancelled'],
    'allocated' => ['in_progress', 'cancelled', 'no_show'],
    'in_progress' => ['completed', 'cancelled'],
];
?>
<div class="container-fluid kaar-booking">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="mb-1"><?php echo Text::_('COM_KAARBOOKING_BOOKINGS_TITLE'); ?></h1>
            <p class="text-muted mb-0"><?php echo Text::_('COM_KAARBOOKING_BOOKINGS_DESCRIPTION'); ?></p>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <?php foreach ($this->stats as $key => $value) : ?>
            <div class="col-6 col-xl-3">
                <div class="card h-100"><div class="card-body">
                    <div class="text-muted"><?php echo Text::_('COM_KAARBOOKING_STAT_' . strtoupper($key)); ?></div>
                    <strong class="fs-3"><?php echo (int) $value; ?></strong>
                </div></div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h4"><?php echo Text::_('COM_KAARBOOKING_PHONE_BOOKING_TITLE'); ?></h2>
            <p class="text-muted"><?php echo Text::_('COM_KAARBOOKING_PHONE_BOOKING_DESCRIPTION'); ?></p>
            <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=booking.createPhone'); ?>" method="post" class="row g-3">
                <div class="col-md-3"><label class="form-label" for="kb-customer-name"><?php echo Text::_('COM_KAARBOOKING_CUSTOMER_NAME'); ?></label><input id="kb-customer-name" class="form-control" name="customer_name" required></div>
                <div class="col-md-2"><label class="form-label" for="kb-customer-phone"><?php echo Text::_('COM_KAARBOOKING_PHONE'); ?></label><input id="kb-customer-phone" class="form-control" name="customer_phone" required></div>
                <div class="col-md-3"><label class="form-label" for="kb-customer-email"><?php echo Text::_('JGLOBAL_EMAIL'); ?></label><input id="kb-customer-email" class="form-control" type="email" name="customer_email"></div>
                <div class="col-md-2"><label class="form-label" for="kb-product"><?php echo Text::_('COM_KAARBOOKING_PRODUCT'); ?></label><select id="kb-product" class="form-select" name="product_type"><option value="vehicle"><?php echo Text::_('COM_KAARBOOKING_PRODUCT_VEHICLE'); ?></option><option value="package"><?php echo Text::_('COM_KAARBOOKING_PRODUCT_PACKAGE'); ?></option></select></div>
                <div class="col-md-2"><label class="form-label" for="kb-departure"><?php echo Text::_('COM_KAARBOOKING_DEPARTURE'); ?></label><input id="kb-departure" class="form-control" type="datetime-local" name="departure_at" required></div>
                <div class="col-md-3"><label class="form-label" for="kb-vehicle-type"><?php echo Text::_('COM_KAARBOOKING_VEHICLE_TYPE'); ?></label><select id="kb-vehicle-type" class="form-select" name="vehicle_type_id"><option value=""><?php echo Text::_('COM_KAARBOOKING_SELECT_OPTION'); ?></option><?php foreach ($this->types as $type) : ?><option value="<?php echo (int) $type['id']; ?>"><?php echo $escape($type['title']); ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label" for="kb-package"><?php echo Text::_('COM_KAARBOOKING_TOUR_PACKAGE'); ?></label><select id="kb-package" class="form-select" name="package_id"><option value=""><?php echo Text::_('COM_KAARBOOKING_SELECT_OPTION'); ?></option><?php foreach ($this->packages as $package) : ?><option value="<?php echo (int) $package['id']; ?>"><?php echo $escape($package['title']); ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label" for="kb-service"><?php echo Text::_('COM_KAARBOOKING_SERVICE_TYPE'); ?></label><select id="kb-service" class="form-select" name="service_type"><?php foreach ($serviceLabels as $value => $label) : ?><option value="<?php echo $escape($value); ?>"><?php echo $escape($label); ?></option><?php endforeach; ?></select></div>
                <div class="col-md-2"><label class="form-label" for="kb-driver-mode"><?php echo Text::_('COM_KAARBOOKING_DRIVER_MODE'); ?></label><select id="kb-driver-mode" class="form-select" name="driver_mode"><option value="with_driver"><?php echo Text::_('COM_KAARBOOKING_WITH_DRIVER'); ?></option><option value="self_drive"><?php echo Text::_('COM_KAARBOOKING_SELF_DRIVE'); ?></option></select></div>
                <div class="col-md-1"><label class="form-label" for="kb-passengers"><?php echo Text::_('COM_KAARBOOKING_PASSENGERS'); ?></label><input id="kb-passengers" class="form-control" type="number" min="1" name="passengers" value="1"></div>
                <div class="col-md-3"><label class="form-label" for="kb-origin"><?php echo Text::_('COM_KAARBOOKING_ORIGIN'); ?></label><input id="kb-origin" class="form-control" name="origin_text"></div>
                <div class="col-md-3"><label class="form-label" for="kb-destination"><?php echo Text::_('COM_KAARBOOKING_DESTINATION'); ?></label><input id="kb-destination" class="form-control" name="destination_text"></div>
                <div class="col-md-2"><label class="form-label" for="kb-amount"><?php echo Text::_('COM_KAARBOOKING_QUOTED_AMOUNT'); ?></label><input id="kb-amount" class="form-control" type="number" min="0" step=".01" name="total_amount"></div>
                <div class="col-md-3"><label class="form-label" for="kb-notes"><?php echo Text::_('COM_KAARBOOKING_CALL_NOTES'); ?></label><input id="kb-notes" class="form-control" name="admin_notes"></div>
                <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100"><?php echo Text::_('COM_KAARBOOKING_CREATE_BOOKING'); ?></button></div>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        </div>
    </div>

    <form method="get" class="card card-body mb-3">
        <input type="hidden" name="option" value="com_kaarbooking">
        <input type="hidden" name="view" value="bookings">
        <div class="row g-2">
            <div class="col-lg-3"><input class="form-control" name="filter_search" value="<?php echo $escape($this->filters['search']); ?>" placeholder="<?php echo Text::_('COM_KAARBOOKING_FILTER_BOOKING_SEARCH'); ?>"></div>
            <div class="col-md-2"><select class="form-select" name="filter_status"><option value=""><?php echo Text::_('COM_KAARBOOKING_FILTER_ALL_STATUSES'); ?></option><?php foreach ($statusLabels as $value => $label) : ?><option value="<?php echo $escape($value); ?>" <?php echo $this->filters['status'] === $value ? 'selected' : ''; ?>><?php echo $escape($label); ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><select class="form-select" name="filter_payment"><option value=""><?php echo Text::_('COM_KAARBOOKING_FILTER_ALL_PAYMENTS'); ?></option><?php foreach ($paymentLabels as $value => $label) : ?><option value="<?php echo $escape($value); ?>" <?php echo $this->filters['payment'] === $value ? 'selected' : ''; ?>><?php echo $escape($label); ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><select class="form-select" name="filter_source"><option value=""><?php echo Text::_('COM_KAARBOOKING_FILTER_ALL_SOURCES'); ?></option><?php foreach ($sourceLabels as $value => $label) : ?><option value="<?php echo $escape($value); ?>" <?php echo $this->filters['source'] === $value ? 'selected' : ''; ?>><?php echo $escape($label); ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><select class="form-select" name="filter_vehicle_type"><option value=""><?php echo Text::_('COM_KAARBOOKING_FILTER_ALL_VEHICLE_TYPES'); ?></option><?php foreach ($this->types as $type) : ?><option value="<?php echo (int) $type['id']; ?>" <?php echo (int) $this->filters['vehicle_type'] === (int) $type['id'] ? 'selected' : ''; ?>><?php echo $escape($type['title']); ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><select class="form-select" name="filter_assignment"><option value=""><?php echo Text::_('COM_KAARBOOKING_FILTER_ALL_ASSIGNMENTS'); ?></option><option value="unassigned" <?php echo $this->filters['assignment'] === 'unassigned' ? 'selected' : ''; ?>><?php echo Text::_('COM_KAARBOOKING_UNASSIGNED'); ?></option><option value="assigned" <?php echo $this->filters['assignment'] === 'assigned' ? 'selected' : ''; ?>><?php echo Text::_('COM_KAARBOOKING_ASSIGNED'); ?></option></select></div>
            <div class="col-md-2"><input class="form-control" type="date" name="filter_from" value="<?php echo $escape($this->filters['from']); ?>" aria-label="<?php echo Text::_('COM_KAARBOOKING_FILTER_FROM'); ?>"></div>
            <div class="col-md-2"><input class="form-control" type="date" name="filter_to" value="<?php echo $escape($this->filters['to']); ?>" aria-label="<?php echo Text::_('COM_KAARBOOKING_FILTER_TO'); ?>"></div>
            <div class="col-md-2 d-flex gap-2"><button class="btn btn-secondary"><?php echo Text::_('COM_KAARBOOKING_FILTER'); ?></button><a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_kaarbooking&view=bookings'); ?>"><?php echo Text::_('COM_KAARBOOKING_CLEAR'); ?></a></div>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead><tr><th><?php echo Text::_('COM_KAARBOOKING_REFERENCE_SOURCE'); ?></th><th><?php echo Text::_('COM_KAARBOOKING_CUSTOMER'); ?></th><th><?php echo Text::_('COM_KAARBOOKING_TRIP'); ?></th><th><?php echo Text::_('COM_KAARBOOKING_DEPARTURE'); ?></th><th><?php echo Text::_('JSTATUS'); ?></th><th><?php echo Text::_('COM_KAARBOOKING_PAYMENT'); ?></th><th><?php echo Text::_('COM_KAARBOOKING_RESOURCES'); ?></th><th class="min-w-25"><?php echo Text::_('COM_KAARBOOKING_NEXT_ACTION'); ?></th></tr></thead>
            <tbody>
            <?php foreach ($this->items as $item) :
                $bookingId = (int) $item['id'];
                $currentStatus = (string) $item['status'];
                $bookingAllocations = $this->allocations[$bookingId] ?? [];
            ?>
                <tr>
                    <td><strong><?php echo $escape($item['reference']); ?></strong><br><small><?php echo $escape($sourceLabels[(string) $item['source']] ?? (string) $item['source']); ?></small></td>
                    <td><?php echo $escape($item['customer_name']); ?><br><small><?php echo $escape($item['customer_phone']); ?></small></td>
                    <td><?php echo $escape($serviceLabels[(string) $item['service_type']] ?? (string) $item['service_type']); ?><br><small><?php echo $escape(trim((string) $item['origin_text'] . ' → ' . (string) $item['destination_text'])); ?></small></td>
                    <td><?php echo $escape($item['departure_at']); ?></td>
                    <td><span class="badge bg-info text-dark"><?php echo $escape($statusLabels[$currentStatus] ?? $currentStatus); ?></span><?php if (!empty($item['attention_code'])) : ?><br><span class="badge bg-warning text-dark mt-1"><?php echo Text::_('COM_KAARBOOKING_RESOURCE_COMPLIANCE_REVIEW'); ?></span><?php endif; ?></td>
                    <td><?php echo $escape($paymentLabels[(string) $item['payment_status']] ?? (string) $item['payment_status']); ?><br><small><?php echo $escape($item['currency']); ?> <?php echo number_format((float) $item['total_amount'], 2); ?></small></td>
                    <td><?php echo $escape($bookingAllocations['vehicle']['resource_label'] ?? Text::_('COM_KAARBOOKING_UNASSIGNED')); ?><br><small><?php echo $escape($bookingAllocations['driver']['resource_label'] ?? ($item['driver_mode'] === 'self_drive' ? Text::_('COM_KAARBOOKING_SELF_DRIVE') : Text::_('COM_KAARBOOKING_NO_DRIVER'))); ?></small></td>
                    <td>
                        <?php if ($currentStatus === 'confirmed') : ?>
                            <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=booking.allocate'); ?>" method="post" class="vstack gap-2 mb-2">
                                <select name="vehicle_id" class="form-select form-select-sm" required><option value=""><?php echo Text::_('COM_KAARBOOKING_SELECT_VEHICLE'); ?></option><?php foreach ($this->vehicles as $vehicle) : ?><option value="<?php echo (int) $vehicle['id']; ?>"><?php echo $escape($vehicle['registration_number'] . ' — ' . $vehicle['type_title'] . ' — ' . $vehicle['compliance_status']); ?></option><?php endforeach; ?></select>
                                <?php if ($item['driver_mode'] !== 'self_drive') : ?><select name="driver_id" class="form-select form-select-sm" required><option value=""><?php echo Text::_('COM_KAARBOOKING_SELECT_DRIVER'); ?></option><?php foreach ($this->drivers as $driver) : ?><option value="<?php echo (int) $driver['id']; ?>"><?php echo $escape($driver['display_name'] . ' — ' . $driver['compliance_status']); ?></option><?php endforeach; ?></select><?php endif; ?>
                                <input type="hidden" name="id" value="<?php echo $bookingId; ?>"><input name="reason" class="form-control form-control-sm" placeholder="<?php echo Text::_('COM_KAARBOOKING_ALLOCATION_NOTES'); ?>"><button class="btn btn-success btn-sm"><?php echo Text::_('COM_KAARBOOKING_ALLOCATE'); ?></button><?php echo HTMLHelper::_('form.token'); ?>
                            </form>
                        <?php endif; ?>

                        <?php if (!empty($transitions[$currentStatus])) : ?>
                            <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=booking.transition'); ?>" method="post" class="vstack gap-2">
                                <input type="hidden" name="id" value="<?php echo $bookingId; ?>">
                                <select name="status" class="form-select form-select-sm"><?php foreach ($transitions[$currentStatus] as $next) : ?><option value="<?php echo $escape($next); ?>"><?php echo $escape($statusLabels[$next] ?? $next); ?></option><?php endforeach; ?></select>
                                <input name="reason" class="form-control form-control-sm" placeholder="<?php echo Text::_('COM_KAARBOOKING_REASON'); ?>"><button class="btn btn-primary btn-sm"><?php echo Text::_('COM_KAARBOOKING_APPLY'); ?></button><?php echo HTMLHelper::_('form.token'); ?>
                            </form>
                        <?php endif; ?>

                        <?php if ($currentStatus === 'pending_payment' && (float) $item['total_amount'] > 0) : ?>
                            <form action="<?php echo Route::_('index.php?option=com_kaarbooking&task=booking.verifyManualPayment'); ?>" method="post" class="vstack gap-2 mt-2"><input type="hidden" name="id" value="<?php echo $bookingId; ?>"><input class="form-control form-control-sm" name="payment_reference" required placeholder="<?php echo Text::_('COM_KAARBOOKING_PAYMENT_REFERENCE'); ?>"><button class="btn btn-outline-success btn-sm"><?php echo Text::_('COM_KAARBOOKING_VERIFY_MANUAL_PAYMENT'); ?></button><?php echo HTMLHelper::_('form.token'); ?></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$this->items) : ?><tr><td colspan="8" class="text-center py-5"><?php echo Text::_('COM_KAARBOOKING_NO_BOOKINGS'); ?></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
