-- Database Migration v3: 12-Month Schedule, Payment Approvals, Numeric Bed Capacity
-- Table: student_fee_schedules
CREATE TABLE IF NOT EXISTS `student_fee_schedules` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT NOT NULL,
    `month_number` TINYINT NOT NULL,
    `cycle_label` VARCHAR(100) NOT NULL,
    `cycle_start_date` DATE NOT NULL,
    `cycle_end_date` DATE NOT NULL,
    `due_date` DATE NOT NULL,
    `fee_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `paid_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('unpaid', 'submitted', 'paid', 'rejected') NOT NULL DEFAULT 'unpaid',
    `payment_submission_id` INT NULL,
    `notes` VARCHAR(255) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_sched_student` (`student_id`),
    KEY `idx_sched_status` (`status`),
    KEY `idx_sched_sub` (`payment_submission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Table: fee_payment_submissions
CREATE TABLE IF NOT EXISTS `fee_payment_submissions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT NOT NULL,
    `room_no` VARCHAR(20) NULL,
    `bed_no` VARCHAR(20) NULL,
    `amount_submitted` DECIMAL(10,2) NOT NULL,
    `payment_date` DATE NOT NULL,
    `payment_mode` VARCHAR(50) NOT NULL DEFAULT 'Other',
    `transaction_reference` VARCHAR(100) NULL,
    `proof_path` VARCHAR(255) NULL,
    `billing_months_json` TEXT NOT NULL,
    `submitted_by` VARCHAR(100) NOT NULL,
    `status` ENUM('submitted', 'approved', 'rejected') NOT NULL DEFAULT 'submitted',
    `admin_remarks` TEXT NULL,
    `rejection_reason` TEXT NULL,
    `approved_by` INT NULL,
    `approved_by_name` VARCHAR(100) NULL,
    `approved_at` DATETIME NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_fps_student` (`student_id`),
    KEY `idx_fps_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ensure rooms table capacity default is 10
ALTER TABLE `rooms` ALTER COLUMN `capacity` SET DEFAULT 10;
