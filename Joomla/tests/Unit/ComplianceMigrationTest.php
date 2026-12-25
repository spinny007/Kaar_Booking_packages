<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ComplianceMigrationTest extends TestCase
{
    public function testFreshAndUpgradeSchemasContainComplianceAutomationFields(): void
    {
        $root = dirname(__DIR__, 2) . '/src/component/administrator/sql/';
        $install = (string) file_get_contents($root . 'install.mysql.utf8.sql');
        $upgrade = (string) file_get_contents($root . 'updates/mysql/0.9.2.sql');

        foreach (['compliance_blocked', 'attention_code', 'dedupe_key', '#__kaar_compliance_events'] as $marker) {
            self::assertStringContainsString($marker, $install);
            self::assertStringContainsString($marker, $upgrade);
        }
    }
}
