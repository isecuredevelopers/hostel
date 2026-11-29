<?php
// due-reminder.php - Automated 7-Day Fee Reminder Runner & Historic due checker
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/notification_engine.php';

$isCli = (php_sapi_name() === 'cli');
$nl = $isCli ? "\n" : "<br>\n";

echo "Running 7-Day Fee Reminder Check..." . $nl;
$res7d = trigger7DayFeeReminders($conn);
echo $res7d['message'] . $nl;
