<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

final class ValidationException extends \DomainException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
