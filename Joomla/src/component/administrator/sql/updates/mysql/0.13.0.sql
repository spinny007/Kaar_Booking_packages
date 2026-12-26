-- Deposits, balances and refunds. The sums on a booking are copies of its payment and refund rows.
ALTER TABLE `#__kaar_bookings` ADD `deposit_amount` decimal(14,2) NOT NULL DEFAULT 0, ADD `amount_paid` decimal(14,2) NOT NULL DEFAULT 0, ADD `amount_refunded` decimal(14,2) NOT NULL DEFAULT 0, ADD `price_reduction` decimal(14,2) NOT NULL DEFAULT 0;
ALTER TABLE `#__kaar_quotes` ADD `deposit_amount` decimal(14,2) NOT NULL DEFAULT 0;
ALTER TABLE `#__kaar_refunds` ADD `price_reduction` decimal(14,2) NOT NULL DEFAULT 0, ADD KEY `idx_kaar_refund_provider` (`provider_refund_id`);
ALTER TABLE `#__kaar_payments` ADD KEY `idx_kaar_payment_order` (`provider_order_id`), ADD KEY `idx_kaar_payment_provider` (`provider_payment_id`);

CREATE TABLE IF NOT EXISTS `#__kaar_invoice_counters` (
  `series` varchar(16) NOT NULL, `last_number` int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (`series`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

-- Bookings that an earlier version marked as paid without a payment row get one, so their sums stay right from now on.
INSERT INTO `#__kaar_payments` (`booking_id`, `provider`, `provider_payment_id`, `idempotency_key`, `amount`, `currency`, `status`, `verified_at`, `created`)
SELECT b.`id`, 'legacy', '', CONCAT('legacy:', b.`id`), b.`total_amount`, b.`currency`, 'verified', COALESCE(b.`modified`, b.`created`), COALESCE(b.`modified`, b.`created`) FROM `#__kaar_bookings` b
WHERE b.`payment_status` = 'paid' AND b.`total_amount` > 0 AND NOT EXISTS (SELECT 1 FROM `#__kaar_payments` p WHERE p.`booking_id` = b.`id` AND p.`status` IN ('captured', 'verified'));

UPDATE `#__kaar_bookings` b INNER JOIN (SELECT `booking_id`, SUM(`amount`) AS `paid` FROM `#__kaar_payments` WHERE `status` IN ('captured', 'verified') GROUP BY `booking_id`) p ON p.`booking_id` = b.`id`
SET b.`amount_paid` = p.`paid`, b.`payment_status` = IF(p.`paid` >= b.`total_amount`, 'paid', 'part_paid');
