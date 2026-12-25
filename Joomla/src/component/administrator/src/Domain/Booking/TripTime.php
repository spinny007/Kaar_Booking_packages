<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Booking;

defined('_JEXEC') or die;

/** People enter and read times in the business timezone; the database always holds UTC. */
final class TripTime
{
    public const SQL = 'Y-m-d H:i:s';

    public function __construct(private readonly \DateTimeZone $zone)
    {
    }

    /** A value that carries its own offset keeps it; any other value is read as business time. */
    public function parse(string $value): \DateTimeImmutable
    {
        $value = trim($value);

        // Requiring a leading full date rejects relative expressions such as "tomorrow".
        if (preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}|$)/', $value) !== 1) {
            throw new \DomainException('Enter a valid date and time.');
        }

        try {
            $date = new \DateTimeImmutable($value, $this->zone);
        } catch (\Throwable) {
            throw new \DomainException('Enter a valid date and time.');
        }

        if (!str_starts_with($value, $date->format('Y-m-d'))) {
            throw new \DomainException('Enter a valid date and time.');
        }

        return $date->setTimezone(new \DateTimeZone('UTC'));
    }

    public function local(string $utc): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone($this->zone);
    }

    public function display(?string $utc, string $format = 'D j M Y, g:i a'): string
    {
        return $utc === null || $utc === '' ? '' : $this->local($utc)->format($format);
    }

    public function input(?string $utc): string
    {
        return $this->display($utc, 'Y-m-d\TH:i');
    }

    /** Number of calendar days a trip touches in business time. */
    public function days(string $departureUtc, ?string $returnUtc): int
    {
        if ($returnUtc === null || $returnUtc === '') {
            return 1;
        }

        $from = $this->local($departureUtc)->setTime(0, 0);
        $to = $this->local($returnUtc)->setTime(0, 0);

        return max(1, (int) $from->diff($to)->format('%r%a') + 1);
    }

    public function zoneName(): string
    {
        return $this->zone->getName();
    }
}
