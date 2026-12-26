<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

final class TooManyRequests extends ValidationException
{
    public function __construct(string $field, string $message, public readonly int $retryAfterSeconds)
    {
        parent::__construct($field, $message);
    }
}
