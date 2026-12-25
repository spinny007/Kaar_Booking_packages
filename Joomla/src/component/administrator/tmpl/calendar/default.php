<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use KaarBooking\Component\KaarBooking\Administrator\Application\Fleet\FleetCalendar;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** @var KaarBooking\Component\KaarBooking\Administrator\View\Calendar\HtmlView $this */
$cells = function (array $row): string {
    $html = '';

    foreach ($row['days'] as $index => $trips) {
        $html .= '<td' . ($this->from->modify('+' . $index . ' days')->format('Y-m-d') === $this->today->format('Y-m-d') ? ' class="is-today"' : '') . '>';

        foreach ($trips as ['trip' => $trip, 'continues' => $continues]) {
            $conflict = in_array((int) $trip['id'], $row['conflicts'], true);
            $place = (string) ($trip['destination_text'] ?: $trip['origin_text']);
            $html .= '<a class="kaar-trip kaar-trip--' . $this->escape($trip['status']) . ($conflict ? ' kaar-trip--conflict' : '') . '" href="' . Route::_('index.php?option=com_kaarbooking&view=booking&id=' . (int) $trip['id']) . '">'
                . '<strong>' . ($continues ? Text::_('COM_KAARBOOKING_CONTINUES') : $this->escape($this->time->display((string) $trip['departure_at'], 'g:i a'))) . '</strong> ' . $this->escape($place)
                . '<small>' . $this->escape($trip['customer_name']) . '</small>'
                . ($conflict ? '<small class="kaar-trip__problem">' . Text::_('COM_KAARBOOKING_DOUBLE_BOOKED') . '</small>' : '') . '</a>';
        }

        $html .= '</td>';
    }

    return $html;
};
?>
<div class="kaar-booking">
    <?php echo LayoutHelper::render('workspace', ['active' => 'calendar'], JPATH_COMPONENT_ADMINISTRATOR . '/layouts'); ?>
    <form method="get" action="index.php" class="kaar-calendar__bar">
        <?php foreach ($this->steps() as $label => $date) : ?><a class="btn btn-secondary" href="<?php echo Route::_('index.php?option=com_kaarbooking&view=calendar&date=' . $date); ?>"><?php echo Text::_($label); ?></a><?php endforeach; ?>
        <input type="hidden" name="option" value="com_kaarbooking"><input type="hidden" name="view" value="calendar">
        <label for="kaar-date"><?php echo Text::_('COM_KAARBOOKING_WEEK_FROM'); ?></label>
        <input class="form-control" id="kaar-date" type="date" name="date" value="<?php echo $this->from->format('Y-m-d'); ?>" required>
        <button class="btn btn-secondary"><?php echo Text::_('COM_KAARBOOKING_SHOW'); ?></button>
    </form>
    <?php if ($this->week['conflicts'] > 0) : ?><p class="kaar-notice"><strong><?php echo Text::plural('COM_KAARBOOKING_N_CONFLICTS', $this->week['conflicts']); ?></strong></p><?php endif; ?>
    <?php if ($this->truncated) : ?><p class="kaar-notice"><?php echo Text::sprintf('COM_KAARBOOKING_CALENDAR_LIMIT', FleetCalendar::LIMIT); ?></p><?php endif; ?>
    <?php if (!$this->week['vehicle'] && !$this->week['driver']) : ?>
        <p class="kaar-empty"><?php echo Text::_('COM_KAARBOOKING_EMPTY_CALENDAR'); ?></p>
    <?php else : ?>
        <div class="kaar-calendar" tabindex="0" role="region" aria-label="<?php echo Text::_('COM_KAARBOOKING_TAB_CALENDAR'); ?>">
            <table>
                <thead><tr><td></td>
                    <?php for ($index = 0; $index < FleetCalendar::DAYS; $index++) : $day = $this->from->modify('+' . $index . ' days'); $isToday = $day->format('Y-m-d') === $this->today->format('Y-m-d'); ?>
                        <th scope="col"<?php echo $isToday ? ' class="is-today"' : ''; ?>><?php echo $day->format('D j M'); ?><?php if ($isToday) : ?><small><?php echo Text::_('COM_KAARBOOKING_TODAY'); ?></small><?php endif; ?></th>
                    <?php endfor; ?>
                </tr></thead>
                <?php if (array_filter($this->week['unassigned']['days'])) : ?>
                    <tbody><tr class="kaar-calendar__open"><th scope="row"><?php echo Text::_('COM_KAARBOOKING_NEEDS_VEHICLE'); ?></th><?php echo $cells($this->week['unassigned']); ?></tr></tbody>
                <?php endif; ?>
                <?php foreach (['vehicle' => 'COM_KAARBOOKING_TAB_VEHICLES', 'driver' => 'COM_KAARBOOKING_TAB_DRIVERS'] as $type => $heading) : ?>
                    <?php if ($this->week[$type]) : ?>
                        <tbody>
                            <tr class="kaar-calendar__group"><th scope="rowgroup" colspan="<?php echo FleetCalendar::DAYS + 1; ?>"><?php echo Text::_($heading); ?></th></tr>
                            <?php foreach ($this->week[$type] as $row) : ?>
                                <tr><th scope="row"><?php echo $this->escape($row['label']); ?>
                                    <?php if ($row['status'] !== 'active') : ?><small><?php echo $this->escape($row['status'] === 'not_in_use' ? Text::_('COM_KAARBOOKING_NOT_IN_USE') : Ui::label($type === 'vehicle' ? 'OPERATIONAL_' : 'DRIVER_STATUS_', (string) $row['status'])); ?></small>
                                    <?php elseif (!in_array($row['compliance_status'], ['verified', 'expiring'], true)) : ?><small><?php echo Text::_('COM_KAARBOOKING_PAPERS') . ': ' . Text::_('COM_KAARBOOKING_PAPERS_NON_COMPLIANT'); ?></small><?php endif; ?></th>
                                    <?php echo $cells($row); ?></tr>
                            <?php endforeach; ?>
                        </tbody>
                    <?php endif; ?>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
</div>