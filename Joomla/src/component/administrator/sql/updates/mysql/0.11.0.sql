-- Joomla uses these columns to stop two people editing the same record at once.
ALTER TABLE `#__kaar_vehicle_types` ADD `checked_out` int unsigned DEFAULT NULL, ADD `checked_out_time` datetime DEFAULT NULL;
ALTER TABLE `#__kaar_companies` ADD `checked_out` int unsigned DEFAULT NULL, ADD `checked_out_time` datetime DEFAULT NULL;
ALTER TABLE `#__kaar_vehicles` ADD `checked_out` int unsigned DEFAULT NULL, ADD `checked_out_time` datetime DEFAULT NULL;
ALTER TABLE `#__kaar_drivers` ADD `checked_out` int unsigned DEFAULT NULL, ADD `checked_out_time` datetime DEFAULT NULL;
ALTER TABLE `#__kaar_packages` ADD `checked_out` int unsigned DEFAULT NULL, ADD `checked_out_time` datetime DEFAULT NULL;
ALTER TABLE `#__kaar_price_plans` ADD `checked_out` int unsigned DEFAULT NULL, ADD `checked_out_time` datetime DEFAULT NULL;

-- For "My bookings", the bookings list and the calendar.
ALTER TABLE `#__kaar_bookings` ADD KEY `idx_kaar_booking_creator` (`created_by`,`departure_at`), ADD KEY `idx_kaar_booking_departure` (`departure_at`);
