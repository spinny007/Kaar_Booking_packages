<?php

declare(strict_types=1);

namespace KaarBooking\Tests\Unit;

use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingQueue;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\BookingStatus;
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

    public function testFreshAndUpgradeSchemasContainPhaseTwoFields(): void
    {
        $install = (string) file_get_contents(self::ROOT . 'administrator/sql/install.mysql.utf8.sql');
        $upgrade = (string) file_get_contents(self::ROOT . 'administrator/sql/updates/mysql/0.11.0.sql');

        foreach (['vehicle_types', 'companies', 'vehicles', 'drivers', 'packages', 'price_plans'] as $table) {
            self::assertMatchesRegularExpression('/CREATE TABLE IF NOT EXISTS `#__kaar_' . $table . '` \([^;]*`checked_out_time`/', $install, $table);
            self::assertMatchesRegularExpression('/ALTER TABLE `#__kaar_' . $table . '` ADD `checked_out`[^;]*`checked_out_time`/', $upgrade, $table);
        }

        foreach (['idx_kaar_booking_creator', 'idx_kaar_booking_departure'] as $key) {
            self::assertStringContainsString($key, $install);
            self::assertStringContainsString($key, $upgrade);
        }
    }

    public function testFreshAndUpgradeSchemasContainPhaseThreeFields(): void
    {
        $install = (string) file_get_contents(self::ROOT . 'administrator/sql/install.mysql.utf8.sql');
        $upgrade = (string) file_get_contents(self::ROOT . 'administrator/sql/updates/mysql/0.12.0.sql');

        foreach (['`request_key` char(64) DEFAULT NULL', '`request_hash` char(64) DEFAULT NULL', 'UNIQUE KEY `idx_kaar_booking_request` (`request_key`)', '`claimed_at` datetime DEFAULT NULL', '#__kaar_rate_limits'] as $marker) {
            self::assertStringContainsString($marker, $install);
            self::assertStringContainsString($marker, $upgrade);
        }
    }

    public function testFreshAndUpgradeSchemasContainPhaseFourFields(): void
    {
        $install = (string) file_get_contents(self::ROOT . 'administrator/sql/install.mysql.utf8.sql');
        $upgrade = (string) file_get_contents(self::ROOT . 'administrator/sql/updates/mysql/0.13.0.sql');

        foreach (['deposit_amount', 'amount_paid', 'amount_refunded', 'price_reduction'] as $column) {
            self::assertStringContainsString('`' . $column . '` decimal(14,2) NOT NULL DEFAULT 0', $install);
            self::assertStringContainsString('`' . $column . '` decimal(14,2) NOT NULL DEFAULT 0', $upgrade);
        }

        foreach (['idx_kaar_payment_order', 'idx_kaar_payment_provider', 'idx_kaar_refund_provider', '#__kaar_invoice_counters'] as $marker) {
            self::assertStringContainsString($marker, $install);
            self::assertStringContainsString($marker, $upgrade);
        }
    }

    /** These texts are chosen by a stored code, so the search for written-out keys below cannot see them. */
    public function testEveryStoredCodeHasAText(): void
    {
        $statuses = array_column(BookingStatus::cases(), 'value');
        $lines = ['base_fare', 'distance', 'driver_allowance', 'tolls', 'discount', 'package', 'price_reduction'];
        $families = [
            'administrator' => [
                'STATUS_' => $statuses, 'QUEUE_' => array_column(BookingQueue::cases(), 'value'),
                'PAPERS_' => ['pending', 'verified', 'expiring', 'non_compliant'], 'N_PAPERS_' => ['blocked', 'expiring', 'blocked_1', 'expiring_1'],
                'ATTENTION_' => ['cancel_requested', 'credit_note_due', 'refund_failed', 'refund_unconfirmed', 'duplicate_payment', 'payment_after_close', 'payment_mismatch', 'refund_due', 'resource_non_compliant'],
                'TODO_' => ['paper_missing', 'paper_expired', 'paper_expiring', 'vehicle_maintenance', 'vehicle_blocked', 'driver_pending', 'inspection_overdue'],
                'OPERATIONAL_' => ['active', 'maintenance', 'blocked'], 'DRIVER_STATUS_' => ['active', 'pending', 'inactive'],
                'DOCUMENT_STATUS_' => ['uploaded', 'under_review', 'needs_review', 'verified', 'expiring', 'expired', 'rejected', 'resubmission_required'],
                'EMPTY_' => ['bookings', 'vehicles', 'drivers', 'companies', 'packages', 'vehicletypes', 'priceplans', 'inspections', 'kyc', 'customers'],
                '' => ['bookings', 'vehicles', 'drivers', 'companies', 'packages', 'vehicletypes', 'priceplans', 'inspections', 'kyc', 'customers'],
                'MAIL_BOOKING_' => ['payment_received_customer_subject', 'payment_received_customer_body', 'payment_received_operator_subject', 'payment_received_operator_body', 'refunded_customer_subject', 'refunded_customer_body', 'invoiced_customer_subject', 'invoiced_customer_body', 'cancel_requested_operator_subject', 'cancel_requested_operator_body', 'customer_cancelled_operator_subject', 'customer_cancelled_operator_body'],
                'PAYMENT_' => ['unpaid', 'part_paid', 'paid', 'part_refunded', 'refunded'], 'REFUND_STATUS_' => ['created', 'pending', 'processed', 'failed'], 'BUYER_' => ['name', 'address', 'taxid'],
                'INVOICE_LINE_' => $lines, 'INVOICE_' => ['seller', 'buyer'],
                'MESSAGE_BOOKING_' => ['payment_received', 'refunded', 'invoiced', 'cancel_requested', 'customer_cancelled'],
            ],
            'site' => ['SHORT_' => [...$statuses, 'cancel_requested'], 'TRIP_HEADING_' => $statuses, 'TRIP_TEXT_' => [...$statuses, 'pending_deposit'], 'INVOICE_LINE_' => $lines, 'INVOICE_' => ['seller', 'buyer', 'tax_id', 'booking', 'service_code', 'item', 'amount', 'taxable', 'tax', 'total', 'print'], 'PAY_ONLINE_' => ['deposit', 'full', 'balance']],
        ];

        foreach ($families as $area => $prefixes) {
            $texts = parse_ini_file(self::ROOT . $area . '/language/en-GB/com_kaarbooking.ini', false, INI_SCANNER_RAW);

            foreach ($prefixes as $prefix => $codes) {
                foreach ($codes as $code) {
                    self::assertArrayHasKey('COM_KAARBOOKING_' . $prefix . strtoupper($code), $texts);
                }
            }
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
