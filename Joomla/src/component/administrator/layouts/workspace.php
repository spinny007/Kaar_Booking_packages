<?php
declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Router\Route;

$active = (string) ($displayData['active'] ?? 'dashboard');
$title = (string) ($displayData['title'] ?? 'Kaar Booking');
$subtitle = (string) ($displayData['subtitle'] ?? '');
$items = [
    ['dashboard', 'Control centre', 'dashboard', 'Operations overview and urgent work'],
    ['bookings', 'Bookings', 'bookings', 'Requests, payments and allocation'],
    ['customers', 'Customers', 'customers', 'Profiles, approval and geography'],
    ['onboarding', 'Onboarding', 'onboarding', 'Driver and vehicle readiness'],
    ['drivers', 'Drivers', 'drivers', 'People, accounts and availability'],
    ['vehicles', 'Vehicles', 'vehicles', 'Fleet inventory and condition'],
    ['inspections', 'Inspections', 'inspections', 'Physical checks and due dates'],
    ['kyc', 'Compliance', 'kyc', 'Documents and manual verification'],
    ['companies', 'Organisations', 'companies', 'Companies, agencies and unions'],
    ['packages', 'Packages', 'packages', 'Tours, seats and event products'],
    ['vehicletypes', 'Vehicle types', 'vehicletypes', 'Sizes customers can book'],
    ['priceplans', 'Price plans', 'priceplans', 'Rates used for quotes'],
    ['livetrips', 'Live operations', 'livetrips', 'Online drivers and active trips'],
];
?>
<section class="kaar-workspace" aria-labelledby="kaar-workspace-title">
    <div class="kaar-workspace__heading">
        <div>
            <p class="kaar-workspace__eyebrow">Kaar Booking operations</p>
            <h1 id="kaar-workspace-title"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1>
            <?php if ($subtitle !== '') : ?><p><?php echo htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
        </div>
        <a class="btn btn-primary" href="<?php echo Route::_('index.php?option=com_kaarbooking&view=bookings#phone-booking'); ?>">New phone booking</a>
    </div>
    <nav class="kaar-workspace__nav" aria-label="Kaar Booking workspaces">
        <?php foreach ($items as [$key, $label, $view, $description]) : ?>
            <a class="kaar-workspace__nav-item<?php echo $active === $key ? ' is-active' : ''; ?>" href="<?php echo Route::_('index.php?option=com_kaarbooking&view=' . $view); ?>"<?php echo $active === $key ? ' aria-current="page"' : ''; ?>>
                <strong><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span><?php echo htmlspecialchars($description, ENT_QUOTES, 'UTF-8'); ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</section>
