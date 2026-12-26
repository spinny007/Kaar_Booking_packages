<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Service;

defined('_JEXEC') or die;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\ValidationException;

/** Times in the API always say which time zone they are in. */
final class ApiTime
{
    /** @return string The same time, checked, for the services to read */
    public static function require(string $field, mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
            throw new ValidationException($field, 'Send a date and time with an offset, for example 2027-01-10T09:00:00+05:30.');
        }

        return $value;
    }

    public static function optional(string $field, mixed $value): string
    {
        return $value === null || $value === '' ? '' : self::require($field, $value);
    }

    public static function out(?string $utc): ?string
    {
        return $utc === null || $utc === '' ? null : str_replace(' ', 'T', $utc) . 'Z';
    }
}
