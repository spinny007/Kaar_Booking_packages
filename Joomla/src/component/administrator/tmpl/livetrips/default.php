<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Livetrips\HtmlView $this */
$time = Factory::getApplication()->bootComponent('com_kaarbooking')->services()->time();
$markers = [];

foreach ($this->items as $row) {
    if ($row['latitude'] !== null && $row['session_id'] !== null) {
        $markers[] = ['lat' => (float) $row['latitude'], 'lng' => (float) $row['longitude'], 'title' => $row['display_name'] . ', ' . ($row['dispatch_status'] ?? 'online')];
    }
}
?>
<div class="kaar-booking">
    <?php echo LayoutHelper::render('workspace', ['active' => 'livetrips'], JPATH_COMPONENT_ADMINISTRATOR . '/layouts'); ?>
    <p><?php echo Text::_('COM_KAARBOOKING_MAP_REFRESH'); ?></p>
    <?php if ($this->mapsKey === '') : ?><p class="kaar-notice"><?php echo Text::_('COM_KAARBOOKING_MAP_NEEDS_KEY'); ?></p><?php endif; ?>
    <?php if ($this->mapsKey !== '' && $markers) : ?>
        <div id="kaar-live-map" style="height:480px;min-height:320px" class="border rounded mb-4" role="region" aria-label="<?php echo Text::_('COM_KAARBOOKING_MAP_LABEL'); ?>"></div>
        <script>
            window.initKaarDriverMap = () => {
                const rows = <?php echo json_encode($markers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                const map = new google.maps.Map(document.getElementById('kaar-live-map'), {center: rows[0], zoom: 12});
                const bounds = new google.maps.LatLngBounds();
                rows.forEach((row) => {
                    bounds.extend(row);
                    new google.maps.Marker({map, position: row, title: row.title});
                });
                if (rows.length > 1) map.fitBounds(bounds);
            };
        </script>
        <script async defer src="https://maps.googleapis.com/maps/api/js?key=<?php echo rawurlencode($this->mapsKey); ?>&callback=initKaarDriverMap"></script>
    <?php endif; ?>
    <script>setTimeout(() => location.reload(), 30000);</script>
    <?php if (!$this->items) : ?>
        <p class="kaar-empty"><?php echo Text::_('COM_KAARBOOKING_LIVE_NONE'); ?></p>
    <?php else : ?>
        <div class="kaar-list"><table class="table">
            <caption class="visually-hidden"><?php echo Text::_('COM_KAARBOOKING_TAB_LIVE_TRIPS'); ?></caption>
            <thead><tr><?php foreach (['DRIVER_NAME', 'LIVE_LOGIN', 'LIVE_RIDE', 'CHOOSE_VEHICLE', 'LIVE_LOCATION', 'LIVE_LAST_SEEN'] as $label) : ?><th scope="col"><?php echo Ui::label('', $label); ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($this->items as $row) : $old = empty($row['recorded_at']) || time() - strtotime($row['recorded_at'] . ' UTC') > $this->staleMinutes * 60; ?>
                <tr>
                    <th scope="row"><?php echo $this->escape($row['display_name']); ?></th>
                    <td data-label="<?php echo Text::_('COM_KAARBOOKING_LIVE_LOGIN'); ?>"><?php echo Text::_($row['session_id'] ? 'JYES' : 'JNO'); ?></td>
                    <td data-label="<?php echo Text::_('COM_KAARBOOKING_LIVE_RIDE'); ?>"><?php echo $this->escape(trim(($row['reference'] ?? '–') . ' ' . str_replace('_', ' ', $row['dispatch_status'] ?? ''))); ?></td>
                    <td data-label="<?php echo Text::_('COM_KAARBOOKING_CHOOSE_VEHICLE'); ?>"><?php echo $this->escape($row['registration_number'] ?? '–'); ?></td>
                    <td data-label="<?php echo Text::_('COM_KAARBOOKING_LIVE_LOCATION'); ?>"><?php echo $this->escape($row['latitude'] !== null ? $row['latitude'] . ', ' . $row['longitude'] : '–'); ?></td>
                    <td data-label="<?php echo Text::_('COM_KAARBOOKING_LIVE_LAST_SEEN'); ?>"><?php echo $row['recorded_at'] ? $this->escape($time->display((string) $row['recorded_at'])) : '–'; ?> <?php echo Ui::badge(Text::_($old ? 'COM_KAARBOOKING_LIVE_OLD' : 'COM_KAARBOOKING_LIVE_CURRENT'), $old ? 'warning' : 'good'); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
