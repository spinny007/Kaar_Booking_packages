<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing\Money;

/** Words for an estimate. The booking page and its live update both use them. */
final class EstimateText
{
    /**
     * @param array<string, mixed> $vehicle One entry of EstimatePrice::vehicles()
     * @return array{id: int, price: string, note: string, blocked: string}
     */
    public static function vehicle(array $vehicle, int $passengers): array
    {
        $days = Text::plural('COM_KAARBOOKING_N_DAYS', $vehicle['days']);
        $perKm = Money::format($vehicle['perKmMinor']);

        // Without a minimum distance the total would leave out the kilometres, so show the rate instead.
        [$price, $note] = match (true) {
            $vehicle['totalMinor'] === null || ($vehicle['totalMinor'] === 0 && $vehicle['perKmMinor'] === 0) => [Text::_('COM_KAARBOOKING_ESTIMATE_LATER'), ''],
            $vehicle['perKmMinor'] > 0 && $vehicle['includedKm'] > 0 => [
                Text::sprintf('COM_KAARBOOKING_ESTIMATE_FROM', Money::format($vehicle['totalMinor'])),
                Text::sprintf('COM_KAARBOOKING_ESTIMATE_DISTANCE', $days, (int) $vehicle['includedKm'], $perKm),
            ],
            $vehicle['perKmMinor'] > 0 && $vehicle['totalMinor'] > 0 => [Text::sprintf('COM_KAARBOOKING_ESTIMATE_PER_KM', $perKm), Text::sprintf('COM_KAARBOOKING_ESTIMATE_PLUS', Money::format($vehicle['totalMinor']), $days)],
            $vehicle['perKmMinor'] > 0 => [Text::sprintf('COM_KAARBOOKING_ESTIMATE_PER_KM', $perKm), ''],
            default => [Money::format($vehicle['totalMinor']), $days],
        };
        $blocked = match (true) {
            !$vehicle['offered'] => Text::_('COM_KAARBOOKING_NOT_THIS_DRIVER_MODE'),
            $passengers > $vehicle['capacity'] => Text::sprintf('COM_KAARBOOKING_TOO_SMALL', $vehicle['capacity']),
            default => '',
        };

        return ['id' => $vehicle['id'], 'price' => $price, 'note' => $note, 'blocked' => $blocked];
    }

    public static function package(int $totalMinor, string $currency, bool $perSeat, int $passengers): string
    {
        $total = Money::format($totalMinor, $currency);

        return $perSeat ? Text::plural('COM_KAARBOOKING_PACKAGE_FOR_N', $passengers, $total) : Text::sprintf('COM_KAARBOOKING_PACKAGE_WHOLE_VEHICLE', $total);
    }
}