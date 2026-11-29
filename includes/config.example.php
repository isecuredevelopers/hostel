<?php
// Copy this file to includes/config.php on the server and fill in your database credentials
// (or set DB_HOST, DB_USER, DB_PASS, DB_NAME environment variables).
$servername = getenv('DB_HOST') ?: 'localhost:3306';
$username   = getenv('DB_USER') ?: 'YOUR_DB_USERNAME';
$password   = getenv('DB_PASS') ?: 'YOUR_DB_PASSWORD';
$dbname     = getenv('DB_NAME') ?: 'YOUR_DB_NAME';

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set character set to UTF-8 for proper handling of Indian languages/symbols
if (!$conn->set_charset("utf8mb4")) {
    // Optional: Log or display error if character set fails
    // printf("Error loading character set utf8mb4: %s\n", $conn->error);
}

// --- Load Application Settings for global use ---
$app_settings = [];
$settings_sql = "SELECT setting_key, setting_value FROM app_settings";
$settings_result = $conn->query($settings_sql);

if ($settings_result) {
    while ($row = $settings_result->fetch_assoc()) {
        $app_settings[$row['setting_key']] = $row['setting_value'];
    }
}

// Global Variables
$site_name = $app_settings['site_name'] ?? 'Default Hostel Name';
$site_logo = $app_settings['site_logo_path'] ?? 'assets/img/default-logo.png';
$site_address = $app_settings['site_address'] ?? 'Default Address, City, Pin';
$site_contact_email = $app_settings['site_contact_email'] ?? '';
$site_contact_phone = $app_settings['site_contact_phone'] ?? '';
// --- End Load Application Settings ---
?>
