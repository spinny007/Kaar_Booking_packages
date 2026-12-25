<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Fleet;

defined('_JEXEC') or die;

final class DriverActivationPolicy
{
    /** @param array<string, mixed> $driver */
    public function assertCanActivate(array $driver): void
    {
        if ((int) ($driver['compliance_blocked'] ?? 1) === 1 || !in_array((string) ($driver['compliance_status'] ?? ''), ['verified', 'expiring'], true)) {
            throw new \DomainException('Verify all required driver documents before activating this driver.');
        }
    }
}
