CREATE TABLE IF NOT EXISTS `#__kaar_vehicle_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1,
  `title` varchar(190) NOT NULL,
  `alias` varchar(190) NOT NULL,
  `passenger_capacity` smallint unsigned NOT NULL DEFAULT 4,
  `luggage_capacity` smallint unsigned NOT NULL DEFAULT 2,
  `with_driver` tinyint NOT NULL DEFAULT 1,
  `self_drive` tinyint NOT NULL DEFAULT 0,
  `state` tinyint NOT NULL DEFAULT 1,
  `ordering` int NOT NULL DEFAULT 0,
  `checked_out` int unsigned DEFAULT NULL, `checked_out_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_vehicle_types_alias` (`alias`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_companies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1, `name` varchar(190) NOT NULL, `organisation_type` varchar(64) NOT NULL DEFAULT 'touring_company', `legal_type` varchar(64) NOT NULL DEFAULT '',
  `registration_number` varchar(100) DEFAULT NULL, `owner_name` varchar(190) NOT NULL DEFAULT '',
  `email` varchar(190) NOT NULL DEFAULT '', `phone` varchar(40) NOT NULL DEFAULT '', `address` text NOT NULL,
  `logo_path` varchar(500) DEFAULT NULL, `status` varchar(24) NOT NULL DEFAULT 'pending',
  `created_by` int unsigned NOT NULL DEFAULT 0, `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  `checked_out` int unsigned DEFAULT NULL, `checked_out_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_company_registration` (`registration_number`), KEY `idx_kaar_company_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_vehicles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1,
  `company_id` bigint unsigned DEFAULT NULL,
  `vehicle_type_id` int unsigned NOT NULL,
  `registration_number` varchar(64) NOT NULL,
  `make` varchar(100) NOT NULL DEFAULT '', `model` varchar(100) NOT NULL DEFAULT '', `model_year` smallint unsigned DEFAULT NULL,
  `condition_status` varchar(32) NOT NULL DEFAULT 'good', `operational_status` varchar(32) NOT NULL DEFAULT 'active',
  `compliance_status` varchar(32) NOT NULL DEFAULT 'pending', `compliance_blocked` tinyint NOT NULL DEFAULT 1, `odometer_km` decimal(12,2) DEFAULT NULL,
  `state` tinyint NOT NULL DEFAULT 1, `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  `checked_out` int unsigned DEFAULT NULL, `checked_out_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_vehicle_registration` (`registration_number`), KEY `idx_kaar_vehicle_type` (`vehicle_type_id`), KEY `idx_kaar_vehicle_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_drivers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1, `user_id` int unsigned DEFAULT NULL, `company_id` bigint unsigned DEFAULT NULL,
  `licence_number_masked` varchar(32) NOT NULL DEFAULT '', `licence_number_hash` char(64) DEFAULT NULL,
  `display_name` varchar(190) NOT NULL, `date_of_birth` date DEFAULT NULL, `phone_masked` varchar(32) NOT NULL DEFAULT '', `phone` varchar(40) NOT NULL DEFAULT '', `email` varchar(190) NOT NULL DEFAULT '',
  `status` varchar(32) NOT NULL DEFAULT 'pending', `compliance_status` varchar(32) NOT NULL DEFAULT 'pending', `compliance_blocked` tinyint NOT NULL DEFAULT 1,
  `online_state` varchar(16) NOT NULL DEFAULT 'offline', `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  `checked_out` int unsigned DEFAULT NULL, `checked_out_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_driver_user` (`user_id`), UNIQUE KEY `idx_kaar_driver_licence` (`licence_number_hash`), KEY `idx_kaar_driver_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_customers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1, `user_id` int unsigned NOT NULL,
  `display_name` varchar(190) NOT NULL, `date_of_birth` date DEFAULT NULL, `email_verified_at` datetime DEFAULT NULL,
  `kyc_status` varchar(32) NOT NULL DEFAULT 'not_started', `approval_status` varchar(32) NOT NULL DEFAULT 'pending',
  `city` varchar(100) NOT NULL DEFAULT '', `state_region` varchar(100) NOT NULL DEFAULT '', `country_code` char(2) NOT NULL DEFAULT 'IN', `postal_code` varchar(20) NOT NULL DEFAULT '',
  `marketing_consent` tinyint NOT NULL DEFAULT 0,
  `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_customer_user` (`user_id`), KEY `idx_kaar_customer_kyc` (`kyc_status`), KEY `idx_kaar_customer_approval` (`approval_status`), KEY `idx_kaar_customer_geo` (`country_code`,`state_region`,`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_otp_challenges` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `subject_type` varchar(32) NOT NULL, `subject_id` bigint unsigned NOT NULL,
  `purpose` varchar(64) NOT NULL, `destination_hash` char(64) NOT NULL, `otp_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL, `attempts` smallint unsigned NOT NULL DEFAULT 0, `max_attempts` smallint unsigned NOT NULL DEFAULT 5,
  `consumed_at` datetime DEFAULT NULL, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_otp_lookup` (`subject_type`,`subject_id`,`purpose`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_api_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `family_id` char(36) NOT NULL, `user_id` int unsigned NOT NULL,
  `access_hash` char(64) NOT NULL, `refresh_hash` char(64) NOT NULL, `device_name` varchar(120) NOT NULL DEFAULT 'Mobile app',
  `access_expires` datetime NOT NULL, `refresh_expires` datetime NOT NULL, `last_used` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL, `revoke_reason` varchar(64) DEFAULT NULL, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_access_hash` (`access_hash`), UNIQUE KEY `idx_kaar_refresh_hash` (`refresh_hash`),
  KEY `idx_kaar_session_user` (`user_id`,`revoked_at`,`refresh_expires`), KEY `idx_kaar_session_family` (`family_id`,`revoked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `subject_type` varchar(32) NOT NULL, `subject_id` bigint unsigned NOT NULL,
  `document_type` varchar(64) NOT NULL, `masked_reference` varchar(100) NOT NULL DEFAULT '', `file_key` varchar(500) DEFAULT NULL,
  `file_hash` char(64) DEFAULT NULL, `mime_type` varchar(100) DEFAULT NULL, `issue_date` date DEFAULT NULL, `expiry_date` date DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'uploaded', `scan_status` varchar(32) NOT NULL DEFAULT 'pending',
  `verified_by` int unsigned DEFAULT NULL, `verified_at` datetime DEFAULT NULL, `deleted_at` datetime DEFAULT NULL,
  `created_by` int unsigned NOT NULL, `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_document_subject` (`subject_type`,`subject_id`), KEY `idx_kaar_document_expiry` (`status`,`expiry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_document_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT, `title` varchar(190) NOT NULL, `code` varchar(64) NOT NULL,
  `subject_type` varchar(32) NOT NULL, `expiry_required` tinyint NOT NULL DEFAULT 0,
  `required_for_compliance` tinyint NOT NULL DEFAULT 1, `state` tinyint NOT NULL DEFAULT 1, `ordering` int NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_document_type` (`subject_type`,`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `#__kaar_document_types` (`title`,`code`,`subject_type`,`expiry_required`,`required_for_compliance`,`state`,`ordering`) VALUES
('Address proof','address_proof','customer',0,1,1,1),
('Driving licence','driving_licence','driver',1,1,1,1),
('Address proof','address_proof','driver',0,1,1,2),
('Aadhaar / government identity proof','identity_proof','driver',0,1,1,3),
('Police verification','police_verification','driver',1,0,1,4),
('Registration certificate','registration_certificate','vehicle',0,1,1,1),
('Commercial permit','commercial_permit','vehicle',1,1,1,2),
('Commercial insurance','commercial_insurance','vehicle',1,1,1,3),
('Fitness certificate','fitness_certificate','vehicle',1,1,1,4),
('Pollution Under Control','puc','vehicle',1,1,1,5);

CREATE TABLE IF NOT EXISTS `#__kaar_document_reviews` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `document_id` bigint unsigned NOT NULL, `reviewer_id` int unsigned NOT NULL,
  `decision` varchar(32) NOT NULL, `reason` text, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_review_document` (`document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_compliance_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `subject_type` varchar(32) NOT NULL, `subject_id` bigint unsigned NOT NULL,
  `from_status` varchar(32) DEFAULT NULL, `to_status` varchar(32) NOT NULL, `event_type` varchar(64) NOT NULL,
  `details_json` text, `actor_id` int unsigned NOT NULL DEFAULT 0, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_compliance_subject` (`subject_type`,`subject_id`,`created`), KEY `idx_kaar_compliance_event` (`event_type`,`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_vehicle_inspections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `vehicle_id` bigint unsigned NOT NULL, `driver_id` bigint unsigned DEFAULT NULL, `inspector_id` int unsigned NOT NULL,
  `inspection_date` date NOT NULL, `result` varchar(24) NOT NULL, `odometer_km` decimal(12,2) DEFAULT NULL,
  `checklist_json` longtext NOT NULL, `notes` text, `next_due_date` date DEFAULT NULL,
  `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_inspection_vehicle` (`vehicle_id`,`inspection_date`), KEY `idx_kaar_inspection_driver` (`driver_id`,`inspection_date`), KEY `idx_kaar_inspection_due` (`result`,`next_due_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_driver_vehicle_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `driver_id` bigint unsigned NOT NULL, `vehicle_id` bigint unsigned NOT NULL,
  `assigned_by` int unsigned NOT NULL, `starts_at` datetime NOT NULL, `ends_at` datetime DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'active', `notes` text,
  `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_assignment_driver` (`driver_id`,`status`,`starts_at`),
  KEY `idx_kaar_assignment_vehicle` (`vehicle_id`,`status`,`starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_media` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `subject_type` varchar(32) NOT NULL, `subject_id` bigint unsigned NOT NULL,
  `purpose` varchar(32) NOT NULL DEFAULT 'gallery', `path` varchar(500) NOT NULL, `mime_type` varchar(100) NOT NULL,
  `file_hash` char(64) NOT NULL, `alt_text` varchar(255) NOT NULL DEFAULT '', `ordering` int NOT NULL DEFAULT 0,
  `created_by` int unsigned NOT NULL DEFAULT 0, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_media_subject` (`subject_type`,`subject_id`,`purpose`,`ordering`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_packages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1, `title` varchar(190) NOT NULL, `alias` varchar(190) NOT NULL,
  `summary` text, `description` mediumtext, `duration_days` smallint unsigned NOT NULL DEFAULT 1, `duration_nights` smallint unsigned NOT NULL DEFAULT 0,
  `booking_mode` varchar(32) NOT NULL DEFAULT 'whole_vehicle', `vehicle_type_id` int unsigned DEFAULT NULL,
  `capacity` smallint unsigned DEFAULT NULL, `base_price` decimal(14,2) NOT NULL DEFAULT 0, `currency` char(3) NOT NULL DEFAULT 'INR',
  `sale_start` datetime DEFAULT NULL, `sale_end` datetime DEFAULT NULL, `state` tinyint NOT NULL DEFAULT 1,
  `ordering` int NOT NULL DEFAULT 0, `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  `checked_out` int unsigned DEFAULT NULL, `checked_out_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_package_alias` (`alias`), KEY `idx_kaar_package_state` (`state`,`ordering`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_package_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `package_id` bigint unsigned NOT NULL,
  `item_type` varchar(24) NOT NULL DEFAULT 'included', `title` varchar(255) NOT NULL, `description` text,
  `ordering` int NOT NULL DEFAULT 0, `state` tinyint NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`), KEY `idx_kaar_package_item` (`package_id`,`item_type`,`ordering`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_departures` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `package_id` bigint unsigned NOT NULL, `departure_at` datetime NOT NULL, `return_at` datetime DEFAULT NULL,
  `capacity` smallint unsigned NOT NULL DEFAULT 0, `held` smallint unsigned NOT NULL DEFAULT 0, `sold` smallint unsigned NOT NULL DEFAULT 0,
  `state` tinyint NOT NULL DEFAULT 1, PRIMARY KEY (`id`), KEY `idx_kaar_departure` (`package_id`,`departure_at`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_quotes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `booking_id` bigint unsigned DEFAULT NULL, `public_token` char(36) NOT NULL, `customer_id` bigint unsigned DEFAULT NULL,
  `product_type` varchar(40) NOT NULL, `pricing_snapshot` longtext NOT NULL, `total_amount` decimal(14,2) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'INR', `status` varchar(24) NOT NULL DEFAULT 'active', `expires_at` datetime NOT NULL, `created` datetime NOT NULL, `created_by` int unsigned NOT NULL DEFAULT 0, `deposit_amount` decimal(14,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_quote_token` (`public_token`), KEY `idx_kaar_quote_booking` (`booking_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_bookings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1, `reference` varchar(64) NOT NULL, `source` varchar(32) NOT NULL DEFAULT 'website',
  `product_type` varchar(40) NOT NULL, `service_type` varchar(40) NOT NULL, `customer_id` bigint unsigned DEFAULT NULL,
  `customer_name` varchar(190) NOT NULL, `customer_email` varchar(190) NOT NULL, `customer_phone` varchar(40) NOT NULL DEFAULT '',
  `package_id` bigint unsigned DEFAULT NULL, `departure_id` bigint unsigned DEFAULT NULL, `vehicle_type_id` int unsigned DEFAULT NULL,
  `origin_text` varchar(500) NOT NULL DEFAULT '', `destination_text` varchar(500) NOT NULL DEFAULT '', `stops_json` text,
  `departure_at` datetime NOT NULL, `return_at` datetime DEFAULT NULL, `passengers` smallint unsigned NOT NULL DEFAULT 1,
  `driver_mode` varchar(24) NOT NULL DEFAULT 'with_driver', `status` varchar(40) NOT NULL DEFAULT 'pending_admin_review',
  `payment_status` varchar(32) NOT NULL DEFAULT 'unpaid', `pricing_snapshot` longtext, `total_amount` decimal(14,2) NOT NULL DEFAULT 0,
  `currency` char(3) NOT NULL DEFAULT 'INR', `access_nonce` char(32) DEFAULT NULL, `admin_notes` text, `attention_code` varchar(64) DEFAULT NULL, `attention_details` text, `created_by` int unsigned NOT NULL DEFAULT 0,
  `created` datetime NOT NULL, `modified_by` int unsigned NOT NULL DEFAULT 0, `modified` datetime DEFAULT NULL, `version` int unsigned NOT NULL DEFAULT 1,
  `request_key` char(64) DEFAULT NULL, `request_hash` char(64) DEFAULT NULL,
  `deposit_amount` decimal(14,2) NOT NULL DEFAULT 0, `amount_paid` decimal(14,2) NOT NULL DEFAULT 0, `amount_refunded` decimal(14,2) NOT NULL DEFAULT 0, `price_reduction` decimal(14,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_booking_reference` (`reference`), UNIQUE KEY `idx_kaar_booking_request` (`request_key`),
  KEY `idx_kaar_booking_queue` (`status`,`departure_at`), KEY `idx_kaar_booking_customer` (`customer_id`,`created`), KEY `idx_kaar_booking_creator` (`created_by`,`departure_at`), KEY `idx_kaar_booking_departure` (`departure_at`), KEY `idx_kaar_booking_package` (`package_id`,`departure_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_booking_resources` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `booking_id` bigint unsigned NOT NULL, `resource_type` varchar(24) NOT NULL,
  `resource_id` bigint unsigned NOT NULL, `status` varchar(24) NOT NULL DEFAULT 'allocated', `hold_expires_at` datetime DEFAULT NULL,
  `created` datetime NOT NULL, PRIMARY KEY (`id`), KEY `idx_kaar_resource_booking` (`booking_id`),
  KEY `idx_kaar_resource_conflict` (`resource_type`,`resource_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_booking_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `booking_id` bigint unsigned NOT NULL, `from_status` varchar(40) DEFAULT NULL,
  `to_status` varchar(40) NOT NULL, `actor_id` int unsigned NOT NULL DEFAULT 0, `reason` text, `correlation_id` varchar(64) NOT NULL DEFAULT '', `created` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_history_booking` (`booking_id`,`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_booking_passengers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `booking_id` bigint unsigned NOT NULL, `full_name` varchar(190) NOT NULL,
  `date_of_birth` date NOT NULL, `passenger_type` varchar(24) NOT NULL DEFAULT 'adult', `created` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_passenger_booking` (`booking_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `booking_id` bigint unsigned NOT NULL, `provider` varchar(64) NOT NULL,
  `provider_order_id` varchar(190) NOT NULL DEFAULT '', `provider_payment_id` varchar(190) NOT NULL DEFAULT '', `idempotency_key` varchar(100) NOT NULL,
  `amount` decimal(14,2) NOT NULL, `currency` char(3) NOT NULL, `status` varchar(32) NOT NULL DEFAULT 'created', `verified_at` datetime DEFAULT NULL,
  `created` datetime NOT NULL, `modified` datetime DEFAULT NULL, PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_payment_idem` (`idempotency_key`), KEY `idx_kaar_payment_booking` (`booking_id`), KEY `idx_kaar_payment_order` (`provider_order_id`), KEY `idx_kaar_payment_provider` (`provider_payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_webhook_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `provider` varchar(64) NOT NULL, `event_id` varchar(190) NOT NULL,
  `event_type` varchar(100) NOT NULL, `payload_hash` char(64) NOT NULL, `status` varchar(32) NOT NULL DEFAULT 'received',
  `processed_at` datetime DEFAULT NULL, `created` datetime NOT NULL, `claimed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_webhook_provider_event` (`provider`,`event_id`), KEY `idx_kaar_webhook_status` (`status`,`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_refunds` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `payment_id` bigint unsigned NOT NULL, `provider_refund_id` varchar(190) NOT NULL DEFAULT '',
  `idempotency_key` varchar(100) NOT NULL, `amount` decimal(14,2) NOT NULL, `currency` char(3) NOT NULL DEFAULT 'INR',
  `status` varchar(32) NOT NULL DEFAULT 'created', `reason` varchar(500) NOT NULL DEFAULT '', `created_by` int unsigned NOT NULL DEFAULT 0,
  `created` datetime NOT NULL, `modified` datetime DEFAULT NULL, `price_reduction` decimal(14,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_refund_idem` (`idempotency_key`), KEY `idx_kaar_refund_payment` (`payment_id`), KEY `idx_kaar_refund_provider` (`provider_refund_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `booking_id` bigint unsigned NOT NULL, `invoice_number` varchar(64) NOT NULL,
  `snapshot_json` longtext NOT NULL, `total_amount` decimal(14,2) NOT NULL, `currency` char(3) NOT NULL DEFAULT 'INR',
  `issued_at` datetime NOT NULL, `created` datetime NOT NULL, PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_invoice_number` (`invoice_number`), UNIQUE KEY `idx_kaar_invoice_booking` (`booking_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_invoice_counters` (
  `series` varchar(16) NOT NULL, `last_number` int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (`series`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_rides` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `booking_id` bigint unsigned NOT NULL, `driver_id` bigint unsigned DEFAULT NULL, `vehicle_id` bigint unsigned DEFAULT NULL,
  `dispatch_status` varchar(32) NOT NULL DEFAULT 'requested', `pickup_lat` decimal(10,7) DEFAULT NULL, `pickup_lng` decimal(10,7) DEFAULT NULL,
  `drop_lat` decimal(10,7) DEFAULT NULL, `drop_lng` decimal(10,7) DEFAULT NULL, `trip_pin_hash` varchar(255) DEFAULT NULL,
  `requested_at` datetime NOT NULL, `accepted_at` datetime DEFAULT NULL, `arrived_at` datetime DEFAULT NULL, `started_at` datetime DEFAULT NULL, `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_ride_booking` (`booking_id`), KEY `idx_kaar_ride_dispatch` (`dispatch_status`,`requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_driver_locations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `driver_id` bigint unsigned NOT NULL, `ride_id` bigint unsigned DEFAULT NULL,
  `latitude` decimal(10,7) NOT NULL, `longitude` decimal(10,7) NOT NULL, `accuracy_m` decimal(8,2) DEFAULT NULL, `recorded_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_location_driver` (`driver_id`,`recorded_at`), KEY `idx_kaar_location_ride` (`ride_id`,`recorded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `user_id` int unsigned DEFAULT NULL, `channel` varchar(24) NOT NULL,
  `event_type` varchar(64) NOT NULL, `subject_type` varchar(32) NOT NULL DEFAULT '', `subject_id` bigint unsigned DEFAULT NULL,
  `payload_json` text NOT NULL, `dedupe_key` char(64) DEFAULT NULL, `status` varchar(24) NOT NULL DEFAULT 'queued', `attempts` smallint unsigned NOT NULL DEFAULT 0,
  `available_at` datetime NOT NULL, `sent_at` datetime DEFAULT NULL, `last_error` text, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_notification_dedupe` (`dedupe_key`), KEY `idx_kaar_notification_queue` (`status`,`available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_app_layouts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `platform` varchar(24) NOT NULL DEFAULT 'all', `locale` varchar(12) NOT NULL DEFAULT '*',
  `version` int unsigned NOT NULL, `status` varchar(20) NOT NULL DEFAULT 'draft', `schema_json` longtext NOT NULL,
  `published_at` datetime DEFAULT NULL, `created_by` int unsigned NOT NULL, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `idx_kaar_layout_version` (`platform`,`locale`,`version`), KEY `idx_kaar_layout_status` (`status`,`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_audit_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT, `actor_id` int unsigned NOT NULL DEFAULT 0, `action` varchar(100) NOT NULL,
  `subject_type` varchar(32) NOT NULL, `subject_id` bigint unsigned DEFAULT NULL, `correlation_id` varchar(64) NOT NULL DEFAULT '',
  `ip_hash` char(64) DEFAULT NULL, `metadata_json` text, `created` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_audit_subject` (`subject_type`,`subject_id`,`created`), KEY `idx_kaar_audit_action` (`action`,`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_price_plans` (
  `id` int unsigned NOT NULL AUTO_INCREMENT, `operator_id` int unsigned NOT NULL DEFAULT 1, `title` varchar(190) NOT NULL,
  `vehicle_type_id` int unsigned NOT NULL, `service_type` varchar(40) NOT NULL DEFAULT '',
  `base_fare` decimal(14,2) NOT NULL DEFAULT 0, `per_km` decimal(10,2) NOT NULL DEFAULT 0, `min_km_per_day` decimal(10,2) NOT NULL DEFAULT 0,
  `driver_allowance` decimal(14,2) NOT NULL DEFAULT 0, `tax_percent` decimal(5,2) NOT NULL DEFAULT 0,
  `state` tinyint NOT NULL DEFAULT 1, `created` datetime NOT NULL, `modified` datetime DEFAULT NULL,
  `checked_out` int unsigned DEFAULT NULL, `checked_out_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), KEY `idx_kaar_price_plan_match` (`vehicle_type_id`,`service_type`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kaar_rate_limits` (
  `bucket` char(64) NOT NULL, `hits` int unsigned NOT NULL DEFAULT 0, `expires_at` datetime NOT NULL,
  PRIMARY KEY (`bucket`), KEY `idx_kaar_rate_limit_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
