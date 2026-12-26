-- The key a client sends with a booking request is saved with the booking, so a repeated request cannot create a second one.
ALTER TABLE `#__kaar_bookings` ADD `request_key` char(64) DEFAULT NULL, ADD `request_hash` char(64) DEFAULT NULL, ADD UNIQUE KEY `idx_kaar_booking_request` (`request_key`);

-- Lets a payment event be handled again when the first attempt was cut off.
ALTER TABLE `#__kaar_webhook_events` ADD `claimed_at` datetime DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `#__kaar_rate_limits` (
  `bucket` char(64) NOT NULL, `hits` int unsigned NOT NULL DEFAULT 0, `expires_at` datetime NOT NULL,
  PRIMARY KEY (`bucket`), KEY `idx_kaar_rate_limit_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
