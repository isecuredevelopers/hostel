-- Database Migration v4: Dual Admission System, Bed Booking & Admin Approval
-- 1. Create table admission_applications
CREATE TABLE IF NOT EXISTS `admission_applications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `application_no` VARCHAR(50) NOT NULL UNIQUE,
    `full_name` VARCHAR(100) NOT NULL,
    `contact` VARCHAR(15) NOT NULL,
    `whatsapp` VARCHAR(15) NULL,
    `email` VARCHAR(100) NULL,
    `dob` DATE NULL,
    `gender` ENUM('Male', 'Female') NOT NULL DEFAULT 'Female',
    `religion` VARCHAR(50) NULL,
    `cast` VARCHAR(50) NULL,
    `address` VARCHAR(255) NULL,
    `college` VARCHAR(150) NULL,
    `field` VARCHAR(100) NULL,
    `years` VARCHAR(50) NULL,
    `father_name` VARCHAR(100) NULL,
    `father_mobile` VARCHAR(15) NULL,
    `father_occupation` VARCHAR(100) NULL,
    `mother_name` VARCHAR(100) NULL,
    `mother_mobile` VARCHAR(15) NULL,
    `mother_occupation` VARCHAR(100) NULL,
    `guardian_name` VARCHAR(100) NULL,
    `guardian_contact` VARCHAR(15) NULL,
    `emergency_mobile` VARCHAR(15) NULL,
    `blood_group` VARCHAR(10) NULL,
    `aadhar` VARCHAR(20) NULL,
    `joining_date` DATE NOT NULL,
    `photo` VARCHAR(255) NULL,
    `signature` VARCHAR(255) NULL,
    `guardian_photo` VARCHAR(255) NULL,
    `aadhar_front` VARCHAR(255) NULL,
    `aadhar_back` VARCHAR(255) NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `rejection_reason` TEXT NULL,
    `allocated_room_id` INT NULL,
    `allocated_room_no` VARCHAR(20) NULL,
    `allocated_bed_no` INT NULL,
    `agreed_monthly_fee` DECIMAL(10,2) NULL DEFAULT 0.00,
    `created_student_id` INT NULL,
    `approved_by` INT NULL,
    `approved_by_name` VARCHAR(100) NULL,
    `approved_at` DATETIME NULL,
    `admin_remarks` TEXT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_app_contact` (`contact`),
    KEY `idx_app_status` (`status`),
    KEY `idx_app_room_bed` (`allocated_room_id`, `allocated_bed_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Add whatsapp column to students table if not exists
SET @exist := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'whatsapp');
SET @sqlstmt := IF(@exist = 0, 'ALTER TABLE `students` ADD COLUMN `whatsapp` VARCHAR(15) NULL AFTER `contact`', 'SELECT 1');
PREPARE stmt FROM @sqlstmt;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Add admission_application_id column to students table to cross-reference
SET @exist2 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'admission_application_id');
SET @sqlstmt2 := IF(@exist2 = 0, 'ALTER TABLE `students` ADD COLUMN `admission_application_id` INT NULL AFTER `user_id`', 'SELECT 1');
PREPARE stmt2 FROM @sqlstmt2;
EXECUTE stmt2;
DEALLOCATE PREPARE stmt2;
