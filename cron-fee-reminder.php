<?php
/**
 * CLI / Cron Automated Fee Reminder Runner
 * Usage via CLI: php cron-fee-reminder.php
 * Usage via Web: http://localhost/hostel/cron-fee-reminder.php?key=YOUR_CRON_KEY (or authenticated admin)
 */

if (php_sapi_name() !== 'cli') {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $is_admin = isset($_SESSION['ADMIN_ID']) || isset($_SESSION['user_role']);
    $cron_key = $_GET['key'] ?? '';
    if (!$is_admin && $cron_key !== 'hostel_cron_secret_2026') {
        http_response_code(403);
        die("Access Denied: Run from CLI or provide valid access key.");
    }
}

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/notification_engine.php';

$isCli = (php_sapi_name() === 'cli');
$nl = $isCli ? "\n" : "<br>\n";

echo "==========================================================" . $nl;
echo "HOSTEL AUTOMATED 7-DAY FEE REMINDER CRON TASK" . $nl;
echo "Executed at: " . date('Y-m-d H:i:s') . $nl;
echo "Target Due Date: " . date('Y-m-d', strtotime('+7 days')) . " (" . formatUIDate(date('Y-m-d', strtotime('+7 days'))) . ")" . $nl;
echo "==========================================================" . $nl;

$result = trigger7DayFeeReminders($conn);

echo "Status: " . ($result['count'] > 0 ? "SUCCESS" : "NO_RECORDS") . $nl;
echo "Details: " . $result['message'] . $nl;
echo "Done." . $nl;
