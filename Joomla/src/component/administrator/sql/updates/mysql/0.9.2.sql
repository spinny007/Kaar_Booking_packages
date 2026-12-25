ALTER TABLE `#__kaar_vehicles` ADD COLUMN `compliance_blocked` tinyint NOT NULL DEFAULT 1 AFTER `compliance_status`;
ALTER TABLE `#__kaar_drivers` ADD COLUMN `compliance_blocked` tinyint NOT NULL DEFAULT 1 AFTER `compliance_status`;
ALTER TABLE `#__kaar_bookings` ADD COLUMN `attention_code` varchar(64) DEFAULT NULL AFTER `admin_notes`, ADD COLUMN `attention_details` text AFTER `attention_code`;
ALTER TABLE `#__kaar_notifications` ADD COLUMN `dedupe_key` char(64) DEFAULT NULL AFTER `payload_json`, ADD UNIQUE KEY `idx_kaar_notification_dedupe` (`dedupe_key`);

CREATE TABLE IF NOT EXISTS `#__kaar_compliance_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `subject_type` varchar(32) NOT NULL, `subject_id` bigint unsigned NOT NULL,
  `from_status` varchar(32) DEFAULT NULL, `to_status` varchar(32) NOT NULL, `event_type` varchar(64) NOT NULL,
  `details_json` text, `actor_id` int unsigned NOT NULL DEFAULT 0, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_compliance_subject` (`subject_type`,`subject_id`,`created`), KEY `idx_kaar_compliance_event` (`event_type`,`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
