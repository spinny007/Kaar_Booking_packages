<?php
defined('_JEXEC') or die;

$tripTime = \Joomla\CMS\Factory::getApplication()->bootComponent('com_kaarbooking')->services()->time();

use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$labels = [
    'pending_admin_review' => 'Awaiting review',
    'paid_pending_confirmation' => 'Paid, awaiting confirmation',
    'confirmed' => 'Confirmed',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'captured_value' => 'Captured value',
    'vehicles' => 'Vehicles',
    'drivers_online' => 'Drivers online',
    'packages' => 'Published packages',
    'compliance_blocked' => Text::_('COM_KAARBOOKING_METRIC_COMPLIANCE_BLOCKED'),
    'documents_expiring' => Text::_('COM_KAARBOOKING_METRIC_DOCUMENTS_EXPIRING'),
    'bookings_attention' => Text::_('COM_KAARBOOKING_METRIC_BOOKINGS_ATTENTION'),
];
?>
<div class="container-fluid kaar-booking kaar-booking--admin">
    <?php echo LayoutHelper::render('workspace', ['active' => 'dashboard', 'title' => 'Control centre', 'subtitle' => 'Prioritised operations, compliance and live service health.'], JPATH_COMPONENT_ADMINISTRATOR . '/layouts'); ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h1><?php echo Text::_('COM_KAARBOOKING_DASHBOARD_TITLE'); ?></h1>
        <?php if (
            Joomla\CMS\Factory::getApplication()->getIdentity()->authorise('kaarbooking.compliance.run', 'com_kaarbooking')
            || Joomla\CMS\Factory::getApplication()->getIdentity()->authorise('core.admin', 'com_kaarbooking')
        ) : ?>
            <form method="post" action="<?php echo Route::_('index.php?option=com_kaarbooking&task=compliance.recalculate'); ?>">
                <button class="btn btn-outline-warning" type="submit"><?php echo Text::_('COM_KAARBOOKING_RECALCULATE_COMPLIANCE'); ?></button>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($this->canInstallDemo) : ?>
        <div class="alert alert-info" role="region" aria-labelledby="kaar-demo-heading">
            <h2 class="h4" id="kaar-demo-heading"><?php echo Text::_('COM_KAARBOOKING_DEMO_TITLE'); ?></h2>
            <p><?php echo Text::_('COM_KAARBOOKING_DEMO_DESCRIPTION'); ?></p>
            <form method="post" action="<?php echo Route::_('index.php?option=com_kaarbooking&task=demo.install'); ?>">
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" value="1" name="confirm_demo" id="kaar-confirm-demo" required>
                    <label class="form-check-label" for="kaar-confirm-demo"><?php echo Text::_('COM_KAARBOOKING_DEMO_CONFIRM'); ?></label>
                </div>
                <button class="btn btn-outline-primary" type="submit"><?php echo Text::_('COM_KAARBOOKING_DEMO_INSTALL'); ?></button>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        </div>
    <?php endif; ?>
    <div class="row g-3" role="list">
        <?php foreach ($this->metrics as $key => $value) : ?>
            <div class="col-12 col-sm-6 col-xl-2" role="listitem">
                <div class="card h-100"><div class="card-body">
                    <div class="text-muted"><?php echo htmlspecialchars($labels[$key] ?? $key, ENT_QUOTES, 'UTF-8'); ?></div>
                    <strong class="fs-3"><?php echo htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); ?></strong>
                </div></div>
            </div>
        <?php endforeach; ?>
    </div>
    <h2 class="mt-4">Manual action queue</h2>
    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead><tr><th>Reference</th><th>Customer</th><th>Product</th><th>Departure</th><th>Status</th><th>Payment</th><th>Attention</th><th>Amount</th></tr></thead>
            <tbody>
            <?php foreach ($this->queue as $item) : ?>
                <tr>
                    <td><a href="<?php echo Route::_('index.php?option=com_kaarbooking&view=booking&id=' . (int) $item['id']); ?>"><?php echo htmlspecialchars($item['reference'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                    <td><?php echo htmlspecialchars($item['customer_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($item['product_type'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($tripTime->display((string) $item['departure_at']), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($item['status'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($item['payment_status'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo $item['attention_code'] ? '<span class="badge bg-warning text-dark">' . Text::_('COM_KAARBOOKING_RESOURCE_COMPLIANCE_REVIEW') . '</span>' : '—'; ?></td>
                    <td><?php echo htmlspecialchars(number_format((float) $item['total_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$this->queue) : ?><tr><td colspan="8">No bookings need action.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="d-flex justify-content-between align-items-center mt-4"><h2>Live driver locations</h2><a class="btn btn-outline-primary" href="<?php echo Route::_('index.php?option=com_kaarbooking&view=livetrips'); ?>">Open live map</a></div><div class="table-responsive"><table class="table table-striped"><thead><tr><th>Driver</th><th>Ride</th><th>Status</th><th>Last coordinates</th><th>Reported</th></tr></thead><tbody><?php foreach($this->liveDrivers as $driver): ?><tr><td><?php echo htmlspecialchars($driver['display_name'],ENT_QUOTES,'UTF-8'); ?></td><td><?php echo htmlspecialchars($driver['reference']??'—',ENT_QUOTES,'UTF-8'); ?></td><td><?php echo htmlspecialchars($driver['dispatch_status']??'online',ENT_QUOTES,'UTF-8'); ?></td><td><?php echo $driver['latitude']!==null?htmlspecialchars($driver['latitude'].', '.$driver['longitude'],ENT_QUOTES,'UTF-8'):'No report'; ?></td><td><?php echo htmlspecialchars($driver['recorded_at']??'—',ENT_QUOTES,'UTF-8'); ?></td></tr><?php endforeach; ?><?php if(!$this->liveDrivers): ?><tr><td colspan="5">No online drivers.</td></tr><?php endif; ?></tbody></table></div>
    <?php if($this->version!==''): ?><p class="text-muted small text-end mt-4"><?php echo Text::sprintf('COM_KAARBOOKING_VERSION', htmlspecialchars($this->version, ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?>
</div>
