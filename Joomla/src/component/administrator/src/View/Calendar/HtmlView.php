<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View\Calendar;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use KaarBooking\Component\KaarBooking\Administrator\Application\Fleet\FleetCalendar;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TripTime;

final class HtmlView extends BaseHtmlView
{
    /** @var array<string, mixed> */
    public array $week = [];
    public \DateTimeImmutable $from;
    public \DateTimeImmutable $today;
    public TripTime $time;
    public bool $truncated = false;

    public function display($tpl = null): void
    {
        $app = Factory::getApplication();

        if (!$app->getIdentity()->authorise('core.manage', 'com_kaarbooking')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $services = $app->bootComponent('com_kaarbooking')->services();
        $this->time = $services->time();
        $this->today = $this->time->local(gmdate(TripTime::SQL))->setTime(0, 0);

        try {
            $date = $this->time->parse($app->getInput()->getString('date', ''));
            $this->from = $this->time->local($date->format(TripTime::SQL))->setTime(0, 0);
        } catch (\DomainException) {
            $this->from = $this->today;
        }

        $this->week = $services->calendar()->week($this->from);
        $this->truncated = max(count($this->week['vehicle']), count($this->week['driver'])) >= FleetCalendar::LIMIT;
        ToolbarHelper::title(Text::_('COM_KAARBOOKING_TAB_CALENDAR'), 'calendar');
        parent::display($tpl);
    }

    /** @return array<string, string> Label => date for the links above the calendar */
    public function steps(): array
    {
        return [
            'COM_KAARBOOKING_EARLIER' => $this->from->modify('-' . FleetCalendar::DAYS . ' days')->format('Y-m-d'),
            'COM_KAARBOOKING_TODAY' => $this->today->format('Y-m-d'),
            'COM_KAARBOOKING_LATER' => $this->from->modify('+' . FleetCalendar::DAYS . ' days')->format('Y-m-d'),
        ];
    }
}