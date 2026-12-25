CREATE TABLE IF NOT EXISTS `#__kaar_driver_vehicle_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `driver_id` bigint unsigned NOT NULL, `vehicle_id` bigint unsigned NOT NULL,
  `assigned_by` int unsigned NOT NULL, `starts_at` datetime NOT NULL, `ends_at` datetime DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'active', `notes` text,
  `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_assignment_driver` (`driver_id`,`status`,`starts_at`),
  KEY `idx_kaar_assignment_vehicle` (`vehicle_id`,`status`,`starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
