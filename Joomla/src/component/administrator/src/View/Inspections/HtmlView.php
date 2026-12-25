<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Inspections;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use KaarBooking\Component\KaarBooking\Administrator\View\Entity\RecordListView;
use KaarBooking\Component\KaarBooking\Administrator\View\Ui;

/** The list of inspections, and with layout=record the form for a new one. */
final class HtmlView extends RecordListView
{
    public array $columns = [
        'registration_number' => 'COM_KAARBOOKING_REGISTRATION_NUMBER',
        'inspection_date' => 'JDATE',
        'result' => 'COM_KAARBOOKING_RESULT',
        'inspector_name' => 'COM_KAARBOOKING_INSPECTOR',
        'driver_name' => 'COM_KAARBOOKING_CHOOSE_DRIVER',
        'next_due_date' => 'COM_KAARBOOKING_NEXT_DUE',
    ];
    /** @var list<array<string, mixed>> */
    public array $vehicles = [];
    /** @var list<array<string, mixed>> */
    public array $drivers = [];
    public int $vehicleId = 0;

    public function cell(string $column, array $item): string
    {
        $today = gmdate('Y-m-d');

        return match ($column) {
            'registration_number' => Ui::text($item[$column]) . '<small>' . Ui::text(trim($item['make'] . ' ' . $item['model'])) . '</small>',
            'result' => Ui::badge(Ui::label('RESULT_', (string) $item[$column]), match ($item[$column]) {
                'passed' => 'good',
                'failed' => 'bad',
                default => 'warning',
            }),
            'next_due_date' => $item[$column] ? Ui::text($item[$column]) . ($item[$column] < $today ? '<small>' . Text::_('COM_KAARBOOKING_OVERDUE') . '</small>' : '') : '–',
            default => parent::cell($column, $item),
        };
    }

    protected function allowed(): bool
    {
        return $this->user->authorise('kaarbooking.vehicle.inspect', 'com_kaarbooking') || ($this->getLayout() !== 'record' && parent::allowed());
    }

    protected function prepare(): void
    {
        if ($this->getLayout() !== 'record') {
            return;
        }

        $db = Factory::getApplication()->bootComponent('com_kaarbooking')->services()->db();
        $this->vehicles = $db->setQuery('SELECT id, registration_number, make, model FROM #__kaar_vehicles WHERE state = 1 ORDER BY registration_number')->loadAssocList() ?: [];
        $this->drivers = $db->setQuery('SELECT id, display_name FROM #__kaar_drivers ORDER BY display_name')->loadAssocList() ?: [];
        $this->vehicleId = Factory::getApplication()->getInput()->getInt('vehicle_id', 0);
    }

    protected function title(): string
    {
        return $this->getLayout() === 'record' ? Text::_('COM_KAARBOOKING_ADD_INSPECTION') : parent::title();
    }

    protected function toolbar(): void
    {
        if ($this->getLayout() === 'record') {
            ToolbarHelper::back('COM_KAARBOOKING_INSPECTIONS', 'index.php?option=com_kaarbooking&view=inspections');
        } elseif ($this->user->authorise('kaarbooking.vehicle.inspect', 'com_kaarbooking')) {
            $this->getDocument()->getToolbar()->linkButton('new', 'COM_KAARBOOKING_ADD_INSPECTION')
                ->url(Route::_('index.php?option=com_kaarbooking&view=inspections&layout=record'))->icon('icon-new')->buttonClass('btn btn-success');
        }
    }
}