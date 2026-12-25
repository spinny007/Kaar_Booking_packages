<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Pricing;

defined('_JEXEC') or die;

/** Converts between stored decimal amounts and the integer minor units used for arithmetic. */
final class Money
{
    public static function toMinor(string|float|int $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public static function toDecimal(int $minor): string
    {
        return ($minor < 0 ? '-' : '') . intdiv(abs($minor), 100) . '.' . str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Uses Indian digit grouping for rupees, for example ₹1,25,000.00. */
    public static function format(int $minor, string $currency = 'INR'): string
    {
        $sign = $minor < 0 ? '-' : '';
        $whole = (string) intdiv(abs($minor), 100);
        $fraction = str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);

        if (strtoupper($currency) !== 'INR') {
            return $sign . strtoupper($currency) . ' ' . number_format((float) $whole) . '.' . $fraction;
        }

        $tail = substr($whole, -3);
        $head = substr($whole, 0, -3);
        $grouped = $head === '' ? $tail : preg_replace('/\B(?=(\d{2})+$)/', ',', $head) . ',' . $tail;

        return $sign . '₹' . $grouped . '.' . $fraction;
    }
}
