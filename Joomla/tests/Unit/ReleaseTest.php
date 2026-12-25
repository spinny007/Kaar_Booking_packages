<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ReleaseTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../src/component/';

    public function testFreshAndUpgradeSchemasContainPhaseOneFields(): void
    {
        $install = (string) file_get_contents(self::ROOT . 'administrator/sql/install.mysql.utf8.sql');
        $upgrade = (string) file_get_contents(self::ROOT . 'administrator/sql/updates/mysql/0.10.0.sql');

        foreach (['operator_id', 'access_nonce', 'created_by', 'booking_id', '#__kaar_price_plans'] as $marker) {
            self::assertStringContainsString($marker, $install);
            self::assertStringContainsString($marker, $upgrade);
        }
    }

    /** Joomla shows the raw key when a text is missing, so every key written out in code must exist. */
    public function testEveryLanguageKeyInCodeIsDefined(): void
    {
        foreach (['administrator' => ['administrator', 'kaarbooking.xml'], 'site' => ['site']] as $area => $sources) {
            $defined = '';

            foreach (glob(self::ROOT . $area . '/language/en-GB/*.ini') as $file) {
                self::assertIsArray(parse_ini_file($file, false, INI_SCANNER_RAW), $file);
                $defined .= file_get_contents($file);
            }

            $missing = [];

            foreach ($sources as $source) {
                foreach ($this->files(self::ROOT . $source) as $file) {
                    preg_match_all('/COM_KAARBOOKING_[A-Z0-9_]*[A-Z0-9]\b/', (string) file_get_contents($file), $keys);

                    foreach ($keys[0] as $key) {
                        if (!preg_match('/^' . $key . '=/m', $defined)) {
                            $missing[$key] = basename($file);
                        }
                    }
                }
            }

            self::assertSame([], $missing, $area);
        }
    }

    /** @return list<string> */
    private function files(string $path): array
    {
        if (is_file($path)) {
            return [$path];
        }

        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (in_array($file->getExtension(), ['php', 'xml'], true)) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
