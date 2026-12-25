<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Domain\Compliance;

defined('_JEXEC') or die;

final readonly class ComplianceResult
{
    /**
     * @param list<string> $missing
     * @param list<string> $expired
     * @param list<string> $expiring
     */
    public function __construct(
        public string $status,
        public array $missing,
        public array $expired,
        public array $expiring
    ) {
    }

    public function isBlocked(): bool
    {
        return $this->status === 'non_compliant';
    }
}
