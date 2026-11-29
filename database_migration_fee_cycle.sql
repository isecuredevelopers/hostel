-- ============================================================================
-- DATABASE MIGRATION SCRIPT
-- Project: Dnyanashree Girls Hostel Management System
-- Feature: Room-wise Monthly Fee & Individual Monthly Billing Cycle
-- Date: 2026-11-24
-- Compatibility: MariaDB 10.4+ / MySQL 5.7+ / MySQL 8.0+
-- ============================================================================

-- 1. Update `rooms` table to support room-wise monthly fee configuration
ALTER TABLE `rooms` 
    ADD COLUMN IF NOT EXISTS `monthly_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `capacity`;

-- 2. Update `students` table to store agreed monthly fee snapshot, anchor day, and email notification status
ALTER TABLE `students` 
    ADD COLUMN IF NOT EXISTS `monthly_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `bed_no`,
    ADD COLUMN IF NOT EXISTS `billing_anchor_day` TINYINT(2) NULL DEFAULT NULL AFTER `monthly_fee`,
    ADD COLUMN IF NOT EXISTS `email_error` TEXT NULL DEFAULT NULL AFTER `email_sent`,
    ADD COLUMN IF NOT EXISTS `email_sent_at` DATETIME NULL DEFAULT NULL AFTER `email_error`;

-- 3. Update `room_allotments` table to store agreed monthly fee at the time of allocation
ALTER TABLE `room_allotments` 
    ADD COLUMN IF NOT EXISTS `monthly_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `bed_no`;

-- 4. Update `fees` table to store individual billing cycle dates, payment status, and automated reminder tracking
ALTER TABLE `fees` 
    ADD COLUMN IF NOT EXISTS `cycle_start_date` DATE NULL DEFAULT NULL AFTER `admission_date`,
    ADD COLUMN IF NOT EXISTS `cycle_end_date` DATE NULL DEFAULT NULL AFTER `cycle_start_date`,
    ADD COLUMN IF NOT EXISTS `payment_status` ENUM('paid', 'partial', 'pending', 'overdue') NOT NULL DEFAULT 'pending' AFTER `yearly_due`,
    ADD COLUMN IF NOT EXISTS `reminder_sent_before` TINYINT(1) NOT NULL DEFAULT 0 AFTER `payment_status`,
    ADD COLUMN IF NOT EXISTS `reminder_sent_due` TINYINT(1) NOT NULL DEFAULT 0 AFTER `reminder_sent_before`,
    ADD COLUMN IF NOT EXISTS `reminder_sent_overdue` TINYINT(1) NOT NULL DEFAULT 0 AFTER `reminder_sent_due`;

-- 5. Add helpful indexes for high performance query lookups
CREATE INDEX IF NOT EXISTS `idx_students_admission_date` ON `students` (`admission_date`);
CREATE INDEX IF NOT EXISTS `idx_room_allotments_student_status` ON `room_allotments` (`student_id`, `status`);
CREATE INDEX IF NOT EXISTS `idx_fees_student_due` ON `fees` (`student_id`, `due_date`);
CREATE INDEX IF NOT EXISTS `idx_fees_cycle` ON `fees` (`student_id`, `cycle_start_date`, `cycle_end_date`);
CREATE INDEX IF NOT EXISTS `idx_fees_payment_status` ON `fees` (`payment_status`);

-- 6. Insert default settings in `app_settings` for email/SMTP & payments (if not existing)
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`, `description`) VALUES
('smtp_enabled', '0', 'Enable SMTP for sending emails (1 = yes, 0 = use PHP mail)'),
('smtp_host', 'smtp.gmail.com', 'SMTP Host server address'),
('smtp_port', '587', 'SMTP Port (e.g. 587 for TLS, 465 for SSL)'),
('smtp_user', '', 'SMTP Username / Sender email'),
('smtp_pass', '', 'SMTP Password / App Password'),
('smtp_secure', 'tls', 'SMTP Encryption (tls or ssl)'),
('smtp_from_email', 'contact@hostel.com', 'From Email Address displayed to recipients'),
('smtp_from_name', 'Dnyanashree Girls Hostel & Academics', 'From Name displayed in outgoing emails'),
('payment_instructions', 'Payments can be made via UPI, Net Banking, or Cash at the Hostel Administrative Office. Please share the payment screenshot/reference after online transfer.', 'Fee payment instructions displayed on invoices and emails');

-- Update any default room monthly fees for existing sample rooms if they are currently 0.00
UPDATE `rooms` SET `monthly_fee` = 6000.00 WHERE `monthly_fee` = 0.00 AND `capacity` <= 4;
UPDATE `rooms` SET `monthly_fee` = 5000.00 WHERE `monthly_fee` = 0.00 AND `capacity` > 4;

-- ============================================================================
-- ROLLBACK SCRIPT (Guidance if rollback is required)
-- ============================================================================
-- ALTER TABLE `rooms` DROP COLUMN `monthly_fee`;
-- ALTER TABLE `students` DROP COLUMN `monthly_fee`, DROP COLUMN `billing_anchor_day`, DROP COLUMN `email_error`, DROP COLUMN `email_sent_at`;
-- ALTER TABLE `room_allotments` DROP COLUMN `monthly_fee`;
-- ALTER TABLE `fees` DROP COLUMN `cycle_start_date`, DROP COLUMN `cycle_end_date`, DROP COLUMN `payment_status`, DROP COLUMN `reminder_sent_before`, DROP COLUMN `reminder_sent_due`, DROP COLUMN `reminder_sent_overdue`;
-- DELETE FROM `app_settings` WHERE `setting_key` IN ('smtp_enabled','smtp_host','smtp_port','smtp_user','smtp_pass','smtp_secure','smtp_from_email','smtp_from_name','payment_instructions');
