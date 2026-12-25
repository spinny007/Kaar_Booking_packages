ALTER TABLE `#__kaar_vehicle_types` ADD COLUMN `operator_id` int unsigned NOT NULL DEFAULT 1 AFTER `id`;
ALTER TABLE `#__kaar_companies` ADD COLUMN `operator_id` int unsigned NOT NULL DEFAULT 1 AFTER `id`;
ALTER TABLE `#__kaar_vehicles` ADD COLUMN `operator_id` int unsigned NOT NULL DEFAULT 1 AFTER `id`;
ALTER TABLE `#__kaar_drivers` ADD COLUMN `operator_id` int unsigned NOT NULL DEFAULT 1 AFTER `id`, ADD COLUMN `phone` varchar(40) NOT NULL DEFAULT '' AFTER `phone_masked`, ADD COLUMN `email` varchar(190) NOT NULL DEFAULT '' AFTER `phone`;
ALTER TABLE `#__kaar_customers` ADD COLUMN `operator_id` int unsigned NOT NULL DEFAULT 1 AFTER `id`;
ALTER TABLE `#__kaar_packages` ADD COLUMN `operator_id` int unsigned NOT NULL DEFAULT 1 AFTER `id`;
ALTER TABLE `#__kaar_bookings` ADD COLUMN `operator_id` int unsigned NOT NULL DEFAULT 1 AFTER `id`, ADD COLUMN `access_nonce` char(32) DEFAULT NULL AFTER `currency`;
ALTER TABLE `#__kaar_quotes` ADD COLUMN `booking_id` bigint unsigned DEFAULT NULL AFTER `id`, ADD COLUMN `status` varchar(24) NOT NULL DEFAULT 'active' AFTER `currency`, ADD COLUMN `created_by` int unsigned NOT NULL DEFAULT 0 AFTER `created`, ADD KEY `idx_kaar_quote_booking` (`booking_id`,`status`);
UPDATE `#__kaar_drivers` SET `phone` = `phone_masked` WHERE `phone_masked` REGEXP '^[+0-9 ()-]{7,}$';

CREATE TABLE IF NOT EXISTS `#__kaar_price_plans` (
  `id` int unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1, `title` varchar(190) NOT NULL,
  `vehicle_type_id` int unsigned NOT NULL, `service_type` varchar(40) NOT NULL DEFAULT '',
  `base_fare` decimal(14,2) NOT NULL DEFAULT 0, `per_km` decimal(10,2) NOT NULL DEFAULT 0, `min_km_per_day` decimal(10,2) NOT NULL DEFAULT 0,
  `driver_allowance` decimal(14,2) NOT NULL DEFAULT 0, `tax_percent` decimal(5,2) NOT NULL DEFAULT 0,
  `state` tinyint NOT NULL DEFAULT 1, `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_price_plan_match` (`vehicle_type_id`,`service_type`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
