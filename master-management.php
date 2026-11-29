<?php
session_start();
include 'includes/config.php'; // Database connection

// --- SECURITY CHECK ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), ['admin', 'superadmin'])) {
    header("Location: staff-login.php");
    exit();
}
$user_name = isset($_SESSION['ADMIN_NAME']) ? htmlspecialchars($_SESSION['ADMIN_NAME']) : 'Admin'; 
$page_title = "Master Management (KYC) | Admin Dashboard";

$message = '';
$message_type = '';

// --- CSRF: ensure token exists ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

// helper sanitize
function sv($v) { return is_string($v) ? trim($v) : $v; }

// --- Handle Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings'])) {
    
    // CSRF check
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        // invalid request
        header("HTTP/1.1 400 Bad Request");
        $message = "Invalid request.";
        $message_type = 'danger';
    } else {
        $conn->begin_transaction();
        $success = true;

        try {
            // 1. Handle regular text settings (allow empty updates)
            $settings_to_update = [
                'site_name'          => sv($_POST['site_name'] ?? ''),
                'site_address'       => sv($_POST['site_address'] ?? ''),
                'site_contact_email' => sv($_POST['site_contact_email'] ?? ''),
                'site_contact_phone' => sv($_POST['site_contact_phone'] ?? '')
            ];

            // basic validation
            if (!empty($settings_to_update['site_contact_email']) && !filter_var($settings_to_update['site_contact_email'], FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid contact email.");
            }
            if (!empty($settings_to_update['site_contact_phone'])) {
                $digits = preg_replace('/\D+/', '', $settings_to_update['site_contact_phone']);
                if (strlen($digits) < 7 || strlen($digits) > 15) {
                    throw new Exception("Invalid contact phone number.");
                }
                // normalize to stored phone (optional)
                $settings_to_update['site_contact_phone'] = $digits;
            }

            $stmt_update = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            if (!$stmt_update) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            foreach ($settings_to_update as $key => $value) {
                // allow empty string updates (user may clear a field)
                $stmt_update->bind_param("ss", $key, $value);
                if (!$stmt_update->execute()) {
                    throw new Exception("Error updating setting: $key");
                }
            }
            $stmt_update->close();
            
            // 2. Handle Logo Upload (secure)
            if (isset($_FILES['site_logo_path']) && $_FILES['site_logo_path']['error'] === UPLOAD_ERR_OK && is_uploaded_file($_FILES['site_logo_path']['tmp_name'])) {
                $maxSize = 5 * 1024 * 1024; // 5MB
                if ($_FILES['site_logo_path']['size'] > $maxSize) {
                    throw new Exception("Logo file too large (max 5MB).");
                }

                // verify image using getimagesize
                $imgInfo = @getimagesize($_FILES['site_logo_path']['tmp_name']);
                if ($imgInfo === false) {
                    throw new Exception("Uploaded file is not a valid image.");
                }
                $mime = $imgInfo['mime'];
                $allowed_mimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'];
                if (!isset($allowed_mimes[$mime])) {
                    throw new Exception("Only JPG, PNG, GIF images are allowed.");
                }
                $ext = $allowed_mimes[$mime];

                // prepare directories and filenames
                $web_dir = 'assets/img/';
                $abs_dir = __DIR__ . '/' . $web_dir;
                if (!is_dir($abs_dir)) {
                    if (!mkdir($abs_dir, 0755, true) && !is_dir($abs_dir)) {
                        throw new Exception("Unable to create upload directory.");
                    }
                }

                // generate unique file name
                $new_basename = 'app_logo_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
                $target_rel = $web_dir . $new_basename;
                $target_abs = $abs_dir . $new_basename;

                if (!move_uploaded_file($_FILES['site_logo_path']['tmp_name'], $target_abs)) {
                    throw new Exception("Failed to move uploaded file.");
                }

                // Optionally delete old logo file if it's not the default
                $old_logo = $current_settings['site_logo_path'] ?? '';
                if (!empty($old_logo) && $old_logo !== ($web_dir . 'default-logo.png')) {
                    $old_abs = __DIR__ . '/' . $old_logo;
                    if (is_file($old_abs) && strpos(realpath($old_abs), realpath($abs_dir)) === 0) {
                        @unlink($old_abs);
                    }
                }

                // Update DB with relative path
                $logo_key = 'site_logo_path';
                $stmt_logo = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                if (!$stmt_logo) {
                    throw new Exception("Prepare failed (logo): " . $conn->error);
                }
                $stmt_logo->bind_param("ss", $logo_key, $target_rel);
                if (!$stmt_logo->execute()) {
                    throw new Exception("Error updating logo path in database.");
                }
                $stmt_logo->close();
            }

            $conn->commit();
            $message = "Application settings updated successfully!";
            $message_type = 'success';
            // IMPORTANT: Redirect and reload to see changes and prevent resubmission
            header("Location: master-management.php?msg=" . urlencode($message) . "&type=" . $message_type);
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $message = "Update failed: " . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// --- Fetch Current Settings from Database ---
$current_settings = [];
$settings_sql = "SELECT setting_key, setting_value FROM app_settings";
$settings_result = $conn->query($settings_sql);

if ($settings_result) {
    while ($row = $settings_result->fetch_assoc()) {
        $current_settings[$row['setting_key']] = $row['setting_value'];
    }
}

// Set variables for the form
$site_name = htmlspecialchars($current_settings['site_name'] ?? '');
$site_logo_path = htmlspecialchars($current_settings['site_logo_path'] ?? 'assets/img/default-logo.png');
$site_address = htmlspecialchars($current_settings['site_address'] ?? '');
$site_contact_email = htmlspecialchars($current_settings['site_contact_email'] ?? '');
$site_contact_phone = htmlspecialchars($current_settings['site_contact_phone'] ?? '');

// Check for message in URL after redirect
if (isset($_GET['msg']) && isset($_GET['type'])) {
    $message = htmlspecialchars($_GET['msg']);
    $message_type = htmlspecialchars($_GET['type']);
}

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-md-10 ms-sm-auto px-md-4 main-content">
            <div class="d-flex justify-content-between align-items-center mt-4 mb-4 flex-wrap gap-2">
                <div>
                    <h2 class="mb-1">Master Management (Application KYC)</h2>
                    <p class="text-muted mb-0">Manage core application details like site name, logo, address, and contact information.</p>
                </div>
                <a href="notification-settings.php" class="btn btn-primary"><i class="bi bi-bell-fill me-1"></i>Email & SMS Notification Settings</a>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <?= $message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm mb-5">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">General Application Settings</h5>
                </div>
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data" action="master-management.php">
                        <input type="hidden" name="update_settings" value="1">
                        <!-- CSRF token -->
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                        <div class="mb-3">
                            <label for="site_name" class="form-label">Application Name / Header Text</label>
                            <input type="text" class="form-control" id="site_name" name="site_name" value="<?= $site_name ?>" required>
                            <div class="form-text">This name appears in the header and title of the application.</div>
                        </div>

                        <hr>

                        <div class="row mb-3 align-items-center">
                            <div class="col-md-8">
                                <label for="site_logo_path" class="form-label">Application Logo (PNG/JPG)</label>
                                <input type="file" class="form-control" id="site_logo_path" name="site_logo_path" accept="image/*">
                                <div class="form-text">Upload a new logo file (Max 5MB). Existing logo will be replaced.</div>
                            </div>
                            <div class="col-md-4 text-center">
                                <label class="form-label">Current Logo</label><br>
                                <img src="<?= $site_logo_path ?>" alt="Current Logo" style="max-width: 100px; max-height: 100px; border: 1px solid #ccc; padding: 5px; border-radius: 5px;">
                            </div>
                        </div>

                        <hr>

                        <div class="mb-3">
                            <label for="site_address" class="form-label">Full Address / Footer Information</label>
                            <textarea class="form-control" id="site_address" name="site_address" rows="3" required><?= $site_address ?></textarea>
                            <div class="form-text">This text usually appears in the footer, bills, and contact sections.</div>
                        </div>
                        
                        <hr>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="site_contact_email" class="form-label">Contact Email</label>
                                <input type="email" class="form-control" id="site_contact_email" name="site_contact_email" value="<?= $site_contact_email ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="site_contact_phone" class="form-label">Contact Phone Number</label>
                                <input type="tel" class="form-control" id="site_contact_phone" name="site_contact_phone" value="<?= $site_contact_phone ?>">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary mt-3 w-100"><i class="bi bi-save"></i> Save All Settings</button>
                    </form>
                </div>
            </div>

        </main>
    </div>
</div>

<?php 
include 'includes/footer.php';
?>