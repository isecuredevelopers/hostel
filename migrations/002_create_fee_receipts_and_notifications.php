<?php
require_once __DIR__ . '/../includes/config.php';

echo "Running Migration 002: Fee Receipts & Student Notifications...\n";

// 1. Create fee_receipts table
$sql1 = "
CREATE TABLE IF NOT EXISTS `fee_receipts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `receipt_no` varchar(50) NOT NULL,
  `payment_submission_id` int(11) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `student_name` varchar(150) NOT NULL,
  `room_no` varchar(20) DEFAULT NULL,
  `bed_no` varchar(20) DEFAULT NULL,
  `monthly_rate` decimal(10,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `amount_in_words` varchar(255) DEFAULT NULL,
  `payment_mode` varchar(50) NOT NULL DEFAULT 'Other',
  `transaction_reference` varchar(100) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `approval_date` datetime NOT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approved_by_name` varchar(100) DEFAULT NULL,
  `billing_months_json` text NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_receipt_no` (`receipt_no`),
  KEY `idx_receipt_submission` (`payment_submission_id`),
  KEY `idx_receipt_student` (`student_id`),
  KEY `idx_receipt_date` (`payment_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
";
if ($conn->query($sql1)) {
    echo "✅ Table `fee_receipts` ensured.\n";
} else {
    die("❌ Error creating `fee_receipts`: " . $conn->error . "\n");
}

// 2. Add receipt_no & receipt_id columns to fee_payment_submissions if missing
$chk1 = $conn->query("SHOW COLUMNS FROM `fee_payment_submissions` LIKE 'receipt_no'");
if ($chk1 && $chk1->num_rows == 0) {
    $conn->query("ALTER TABLE `fee_payment_submissions` ADD COLUMN `receipt_no` varchar(50) DEFAULT NULL AFTER `status`");
    $conn->query("ALTER TABLE `fee_payment_submissions` ADD COLUMN `receipt_id` int(11) DEFAULT NULL AFTER `receipt_no`");
    echo "✅ Added `receipt_no` and `receipt_id` columns to `fee_payment_submissions`.\n";
} else {
    echo "✅ Columns `receipt_no` already exist in `fee_payment_submissions`.\n";
}

// 3. Create student_notifications table
$sql2 = "
CREATE TABLE IF NOT EXISTS `student_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `type` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `link_url` varchar(255) DEFAULT NULL,
  `related_id` int(11) DEFAULT NULL,
  `month_key` varchar(50) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `browser_notified` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `read_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_notif_student` (`student_id`),
  KEY `idx_notif_read` (`is_read`),
  KEY `idx_notif_browser` (`browser_notified`),
  KEY `idx_notif_month_key` (`student_id`, `month_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
";
if ($conn->query($sql2)) {
    echo "✅ Table `student_notifications` ensured.\n";
} else {
    die("❌ Error creating `student_notifications`: " . $conn->error . "\n");
}

echo "Migration 002 completed successfully!\n";
