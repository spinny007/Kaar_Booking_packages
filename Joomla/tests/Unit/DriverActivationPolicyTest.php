<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Fleet\DriverActivationPolicy;
use PHPUnit\Framework\TestCase;

final class DriverActivationPolicyTest extends TestCase
{
    public function testVerifiedAndExpiringDriversCanBeActivated(): void
    {
        $policy = new DriverActivationPolicy();
        $policy->assertCanActivate(['compliance_blocked' => 0, 'compliance_status' => 'verified']);
        $policy->assertCanActivate(['compliance_blocked' => 0, 'compliance_status' => 'expiring']);
        $this->addToAssertionCount(2);
    }

    /** @param array<string, mixed> $driver */
    #[\PHPUnit\Framework\Attributes\TestWith([[]])]
    #[\PHPUnit\Framework\Attributes\TestWith([['compliance_blocked' => 0, 'compliance_status' => 'pending']])]
    #[\PHPUnit\Framework\Attributes\TestWith([['compliance_blocked' => 1, 'compliance_status' => 'verified']])]
    public function testOtherDriversCannot(array $driver): void
    {
        $this->expectException(\DomainException::class);
        (new DriverActivationPolicy())->assertCanActivate($driver);
    }
}
