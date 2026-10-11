<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;

/** Repairs databases from the 0.1.0 package, whose registered component could lack its tables. */
final class Com_KaarbookingInstallerScript
{
    public function postflight(string $type, InstallerAdapter $parent): bool
    {
        if (!in_array($type, ['install', 'update'], true)) {
            return true;
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $tables = array_map('strtolower', $db->getTableList());
        $required = strtolower($db->replacePrefix('#__kaar_documents'));

        if (!in_array($required, $tables, true)) {
            $path = JPATH_ADMINISTRATOR . '/components/com_kaarbooking/sql/install.mysql.utf8.sql';
            $sql = is_file($path) ? file_get_contents($path) : false;
            if ($sql === false) {
                throw new RuntimeException('Kaar Booking database schema file is unavailable.');
            }
            foreach ($db->splitSql($sql) as $query) {
                if (trim($query) !== '') {
                    $db->setQuery($query)->execute();
                }
            }
        }

        $vehicleColumns = $db->getTableColumns($db->replacePrefix('#__kaar_vehicles'), false);
        if (!isset($vehicleColumns['company_id'])) {
            $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kaar_vehicles') . ' ADD ' . $db->quoteName('company_id') . ' BIGINT UNSIGNED DEFAULT NULL AFTER ' . $db->quoteName('id'))->execute();
        }
        $driverColumns = $db->getTableColumns($db->replacePrefix('#__kaar_drivers'), false);
        if (!isset($driverColumns['company_id'])) {
            $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kaar_drivers') . ' ADD ' . $db->quoteName('company_id') . ' BIGINT UNSIGNED DEFAULT NULL AFTER ' . $db->quoteName('user_id'))->execute();
        }
        if (!isset($driverColumns['licence_number_masked'])) {
            $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kaar_drivers') . ' ADD ' . $db->quoteName('licence_number_masked') . " VARCHAR(32) NOT NULL DEFAULT '' AFTER " . $db->quoteName('company_id'))->execute();
        }
        if (!isset($driverColumns['licence_number_hash'])) {
            $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kaar_drivers') . ' ADD ' . $db->quoteName('licence_number_hash') . ' CHAR(64) DEFAULT NULL AFTER ' . $db->quoteName('licence_number_masked'))->execute();
        }
        if (!isset($driverColumns['date_of_birth'])) {
            $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kaar_drivers') . ' ADD ' . $db->quoteName('date_of_birth') . ' DATE DEFAULT NULL AFTER ' . $db->quoteName('display_name'))->execute();
        }
        $inspectionColumns = $db->getTableColumns($db->replacePrefix('#__kaar_vehicle_inspections'), false);
        if (!isset($inspectionColumns['driver_id'])) {
            $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kaar_vehicle_inspections') . ' ADD ' . $db->quoteName('driver_id') . ' BIGINT UNSIGNED DEFAULT NULL AFTER ' . $db->quoteName('vehicle_id'))->execute();
        }

        $customerColumns = $db->getTableColumns($db->replacePrefix('#__kaar_customers'), false);
        $customerAdditions = [
            'date_of_birth' => "DATE DEFAULT NULL AFTER " . $db->quoteName('display_name'),
            'approval_status' => "VARCHAR(32) NOT NULL DEFAULT 'pending' AFTER " . $db->quoteName('kyc_status'),
            'city' => "VARCHAR(100) NOT NULL DEFAULT '' AFTER " . $db->quoteName('approval_status'),
            'state_region' => "VARCHAR(100) NOT NULL DEFAULT '' AFTER " . $db->quoteName('city'),
            'country_code' => "CHAR(2) NOT NULL DEFAULT 'IN' AFTER " . $db->quoteName('state_region'),
            'postal_code' => "VARCHAR(20) NOT NULL DEFAULT '' AFTER " . $db->quoteName('country_code'),
        ];
        foreach ($customerAdditions as $column => $definition) {
            if (!isset($customerColumns[$column])) {
                $db->setQuery('ALTER TABLE ' . $db->quoteName('#__kaar_customers') . ' ADD ' . $db->quoteName($column) . ' ' . $definition)->execute();
            }
        }
        $bookingColumns=$db->getTableColumns($db->replacePrefix('#__kaar_bookings'),false);
        if(isset($bookingColumns['reference'])&&(int)($bookingColumns['reference']->Length??0)<64){
            $db->setQuery('ALTER TABLE '.$db->quoteName('#__kaar_bookings').' MODIFY '.$db->quoteName('reference').' VARCHAR(64) NOT NULL')->execute();
        }

        // Old package releases saved language keys as module instance titles. Titles are data,
        // so installing the correct language file alone cannot repair those existing rows.
        foreach ([
            'mod_kaarbooking_booking_form' => ['MOD_KAARBOOKING_BOOKING_FORM', 'Kaar Booking Form'],
            'mod_kaarbooking_package_grid' => ['MOD_KAARBOOKING_PACKAGE_GRID', 'Kaar Package Grid'],
        ] as $module => [$brokenTitle, $displayTitle]) {
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__modules'))
                ->set($db->quoteName('title') . ' = ' . $db->quote($displayTitle))
                ->where($db->quoteName('module') . ' = ' . $db->quote($module))
                ->where($db->quoteName('title') . ' = ' . $db->quote($brokenTitle));
            $db->setQuery($query)->execute();
        }

        $db->setQuery("CREATE TABLE IF NOT EXISTS `#__kaar_webhook_events` (`id` bigint unsigned NOT NULL AUTO_INCREMENT,`provider` varchar(64) NOT NULL,`event_id` varchar(190) NOT NULL,`event_type` varchar(100) NOT NULL,`payload_hash` char(64) NOT NULL,`status` varchar(32) NOT NULL DEFAULT 'received',`processed_at` datetime DEFAULT NULL,`created` datetime NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_kaar_webhook_provider_event` (`provider`,`event_id`),KEY `idx_kaar_webhook_status` (`status`,`created`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci")->execute();
        $db->setQuery("CREATE TABLE IF NOT EXISTS `#__kaar_booking_passengers` (`id` bigint unsigned NOT NULL AUTO_INCREMENT,`booking_id` bigint unsigned NOT NULL,`full_name` varchar(190) NOT NULL,`date_of_birth` date NOT NULL,`passenger_type` varchar(24) NOT NULL DEFAULT 'adult',`created` datetime NOT NULL,PRIMARY KEY (`id`),KEY `idx_kaar_passenger_booking` (`booking_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci")->execute();
        $db->setQuery("CREATE TABLE IF NOT EXISTS `#__kaar_refunds` (`id` bigint unsigned NOT NULL AUTO_INCREMENT,`payment_id` bigint unsigned NOT NULL,`provider_refund_id` varchar(190) NOT NULL DEFAULT '',`idempotency_key` varchar(100) NOT NULL,`amount` decimal(14,2) NOT NULL,`currency` char(3) NOT NULL DEFAULT 'INR',`status` varchar(32) NOT NULL DEFAULT 'created',`reason` varchar(500) NOT NULL DEFAULT '',`created_by` int unsigned NOT NULL DEFAULT 0,`created` datetime NOT NULL,`modified` datetime DEFAULT NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_kaar_refund_idem` (`idempotency_key`),KEY `idx_kaar_refund_payment` (`payment_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci")->execute();
        $db->setQuery("CREATE TABLE IF NOT EXISTS `#__kaar_invoices` (`id` bigint unsigned NOT NULL AUTO_INCREMENT,`booking_id` bigint unsigned NOT NULL,`invoice_number` varchar(64) NOT NULL,`snapshot_json` longtext NOT NULL,`total_amount` decimal(14,2) NOT NULL,`currency` char(3) NOT NULL DEFAULT 'INR',`issued_at` datetime NOT NULL,`created` datetime NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_kaar_invoice_number` (`invoice_number`),UNIQUE KEY `idx_kaar_invoice_booking` (`booking_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci")->execute();

        return true;
    }
}
