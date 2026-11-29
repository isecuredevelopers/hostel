<?php
require_once dirname(__DIR__) . '/includes/config.php';

echo "=== STARTING ROOM & BED MANAGEMENT DATABASE MIGRATION ===\n";

// 1. Add description and is_active to rooms if not present
$cols_res = $conn->query("SHOW COLUMNS FROM `rooms` LIKE 'description'");
if ($cols_res && $cols_res->num_rows == 0) {
    $conn->query("ALTER TABLE `rooms` ADD COLUMN `description` TEXT DEFAULT NULL AFTER `floor`");
    echo "Added 'description' column to rooms table.\n";
} else {
    echo "'description' column already exists in rooms table.\n";
}

$cols_res2 = $conn->query("SHOW COLUMNS FROM `rooms` LIKE 'is_active'");
if ($cols_res2 && $cols_res2->num_rows == 0) {
    $conn->query("ALTER TABLE `rooms` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `status`");
    echo "Added 'is_active' column to rooms table.\n";
} else {
    echo "'is_active' column already exists in rooms table.\n";
}

// 2. Create room_beds table
$create_table_sql = "
CREATE TABLE IF NOT EXISTS `room_beds` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `room_id` int(11) NOT NULL,
  `bed_no` int(11) NOT NULL,
  `bed_label` varchar(50) NOT NULL DEFAULT '',
  `custom_monthly_fee` decimal(10,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_room_bed` (`room_id`, `bed_no`),
  KEY `idx_room_beds_room` (`room_id`),
  CONSTRAINT `fk_room_beds_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
";

if ($conn->query($create_table_sql)) {
    echo "Table 'room_beds' created or already exists.\n";
} else {
    die("Error creating room_beds table: " . $conn->error . "\n");
}

// 3. Populate existing rooms with beds (1 to capacity)
$rooms_res = $conn->query("SELECT id, room_no, capacity, monthly_fee FROM rooms");
$seeded_beds = 0;
if ($rooms_res) {
    $stmt_bed = $conn->prepare("INSERT IGNORE INTO room_beds (room_id, bed_no, bed_label, custom_monthly_fee, is_active) VALUES (?, ?, ?, NULL, 1)");
    while ($room = $rooms_res->fetch_assoc()) {
        $r_id = (int)$room['id'];
        $cap = max(1, (int)$room['capacity']);
        for ($b = 1; $b <= $cap; $b++) {
            $label = "Bed " . $b;
            $stmt_bed->bind_param("iis", $r_id, $b, $label);
            $stmt_bed->execute();
            if ($stmt_bed->affected_rows > 0) {
                $seeded_beds++;
            }
        }
    }
    $stmt_bed->close();
}

echo "Seeded/verified room beds for existing rooms. New beds inserted: {$seeded_beds}\n";

$total_beds = $conn->query("SELECT COUNT(*) FROM room_beds")->fetch_row()[0];
echo "Total beds now in room_beds: {$total_beds}\n";
echo "=== MIGRATION COMPLETED SUCCESSFULLY ===\n";
