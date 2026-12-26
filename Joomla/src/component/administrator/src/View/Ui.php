<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\View;

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/** Small pieces that several administrator screens share. */
final class Ui
{
    /** Area => tab => [view and extra address, language key, permissions of which one is enough]. */
    private const AREAS = [
        'calendar' => [
            'calendar' => ['calendar', 'COM_KAARBOOKING_TAB_CALENDAR', ['core.manage']],
            'livetrips' => ['livetrips', 'COM_KAARBOOKING_TAB_LIVE_TRIPS', ['core.manage']],
        ],
        'fleet' => [
            'vehicles' => ['vehicles', 'COM_KAARBOOKING_TAB_VEHICLES', ['core.manage']],
            'drivers' => ['drivers', 'COM_KAARBOOKING_TAB_DRIVERS', ['core.manage']],
            'companies' => ['companies', 'COM_KAARBOOKING_TAB_COMPANIES', ['core.manage']],
            'kyc' => ['kyc', 'COM_KAARBOOKING_TAB_PAPERS', ['kaarbooking.kyc.verify']],
            'inspections' => ['inspections', 'COM_KAARBOOKING_TAB_INSPECTIONS', ['core.manage', 'kaarbooking.vehicle.inspect']],
            'onboarding' => ['onboarding', 'COM_KAARBOOKING_TAB_READINESS', ['core.manage', 'kaarbooking.assignment.manage']],
        ],
        'customers' => [
            'customers' => ['customers', 'COM_KAARBOOKING_TAB_CUSTOMERS', ['core.manage']],
            'identity' => ['kyc&subject=customer', 'COM_KAARBOOKING_TAB_IDENTITY', ['kaarbooking.kyc.verify']],
        ],
        'packages' => [
            'packages' => ['packages', 'COM_KAARBOOKING_TAB_PACKAGES', ['core.manage']],
            'vehicletypes' => ['vehicletypes', 'COM_KAARBOOKING_TAB_VEHICLE_TYPES', ['core.manage']],
            'priceplans' => ['priceplans', 'COM_KAARBOOKING_TAB_PRICE_PLANS', ['core.manage']],
        ],
    ];

    /** Address of the logo that the company chose in the options, or an empty text. */
    public static function companyLogo(Registry $params): string
    {
        $image = (string) $params->get('brand_logo', '');

        return $image === '' ? '' : Uri::root(true) . '/' . ltrim((string) HTMLHelper::_('cleanImageURL', $image)->url, '/');
    }

    /** Logo beside the tabs of the office pages. */
    public static function logo(Registry $params): string
    {
        $url = self::companyLogo($params) ?: Uri::root(true) . '/media/com_kaarbooking/images/logo.svg';

        return '<img class="kaar-tabs__logo" src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" alt="" height="36">';
    }

    /** @return array<string, array{label: string, url: string}> Tabs of the area that holds this one, limited to what the user may open */
    public static function tabs(string $active, User $user, Registry $params): array
    {
        foreach (self::AREAS as $area) {
            if (!isset($area[$active])) {
                continue;
            }

            if (!(int) $params->get('api_realtime_enabled', 0)) {
                unset($area['livetrips']);
            }

            $tabs = [];

            foreach ($area as $key => [$view, $label, $permissions]) {
                foreach ($permissions as $permission) {
                    if ($user->authorise($permission, 'com_kaarbooking')) {
                        $tabs[$key] = ['label' => Text::_($label), 'url' => Route::_('index.php?option=com_kaarbooking&view=' . $view)];

                        break;
                    }
                }
            }

            return count($tabs) > 1 ? $tabs : [];
        }

        return [];
    }

    /** The word always carries the meaning; the colour only repeats it. */
    public static function badge(string $label, string $kind = ''): string
    {
        return '<span class="kaar-badge' . ($kind !== '' ? ' kaar-badge--' . $kind : '') . '">' . self::text($label) . '</span>';
    }

    public static function papers(string $status): string
    {
        return self::badge(self::label('PAPERS_', $status), match ($status) {
            'verified' => 'good',
            'expiring' => 'warning',
            'non_compliant', 'blocked' => 'bad',
            default => '',
        });
    }

    /** Shows a stored code in words. A code without a text, for example from an older version, stays readable. */
    public static function label(string $prefix, string $code): string
    {
        $key = 'COM_KAARBOOKING_' . $prefix . strtoupper($code);
        $label = Text::_($key);

        return $label === $key ? ucfirst(str_replace('_', ' ', $code)) : $label;
    }

    public static function text(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /** @param string $address Everything after the component name, for example "view=booking&id=3" */
    public static function link(string $address, string $label): string
    {
        return '<a href="' . Route::_('index.php?option=com_kaarbooking&' . $address) . '">' . self::text($label) . '</a>';
    }
}