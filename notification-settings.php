<?php
session_start();
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/notification_engine.php';

// Access Control
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') || 
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'admin') ||
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'warden') ||
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'superadmin');

if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Notification & Communication Settings | Admin Dashboard";

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

$message = '';
$message_type = '';

// Handle AJAX actions (Test Email, Test SMS, Run Cron)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');
    $action = $_POST['ajax_action'];

    // Verify CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'CSRF security token mismatch.']);
        exit();
    }

    if ($action === 'test_email') {
        $testEmail = trim($_POST['test_email'] ?? '');
        if (empty($testEmail) || !filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Please enter a valid recipient email address for testing.']);
            exit();
        }

        $err = null;
        $smtpLog = null;
        $testSubject = "Test Email – Hostel Management System";
        $testHtml = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #4f46e5; border-radius: 8px;'>
            <h3 style='color: #4f46e5; margin-top: 0;'>Hostel Notification System – SMTP Test</h3>
            <p>Congratulations! Your email notification system is configured and working properly.</p>
            <p><strong>Sent at:</strong> " . date('d/m/Y H:i:s') . "</p>
            <p><strong>Environment:</strong> " . htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'Localhost') . "</p>
            <hr style='border: none; border-top: 1px solid #e2e8f0;'>
            <small style='color: #64748b;'>Dnyanashree Girls Hostel Management System</small>
        </div>";

        $meta = [
            'student_id' => null,
            'student_name' => 'Admin Tester',
            'recipient_type' => 'student',
            'recipient_name' => 'Administrator',
            'notification_type' => 'test_email'
        ];

        $sent = sendEngineEmail($conn, $testEmail, 'Administrator', $testSubject, $testHtml, $meta, $err, $smtpLog);
        if ($sent) {
            echo json_encode([
                'success' => true,
                'message' => "Success! Test email was successfully delivered to {$testEmail}.",
                'log' => $smtpLog
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => "Email delivery failed: " . ($err ?: 'Unknown SMTP failure. Check credentials and server logs.'),
                'log' => $smtpLog
            ]);
        }
        exit();
    }

    if ($action === 'test_sms') {
        $testPhone = trim($_POST['test_phone'] ?? '');
        $testMsg = trim($_POST['test_message'] ?? 'Test SMS from Dnyanashree Hostel Management System. Notification system is active!');

        if (empty($testPhone)) {
            echo json_encode(['success' => false, 'message' => 'Please enter a valid recipient mobile number.']);
            exit();
        }

        $err = null;
        $providerRaw = null;
        $meta = [
            'student_id' => null,
            'student_name' => 'Admin Tester',
            'recipient_type' => 'student',
            'recipient_name' => 'Administrator',
            'notification_type' => 'test_sms'
        ];

        $sent = sendEngineSMS($conn, $testPhone, $testMsg, $meta, $err, $providerRaw);
        if ($sent) {
            echo json_encode([
                'success' => true,
                'message' => "Success! Test SMS accepted by SMS provider for number {$testPhone}.",
                'provider_raw' => $providerRaw
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => "SMS delivery failed: " . ($err ?: 'Provider error.'),
                'provider_raw' => $providerRaw
            ]);
        }
        exit();
    }

    if ($action === 'run_cron_now') {
        $res = trigger7DayFeeReminders($conn);
        echo json_encode([
            'success' => true,
            'message' => $res['message']
        ]);
        exit();
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit();
}

// Handle Form Submissions (Email, SMS, Switches, Templates)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_section'])) {
    // CSRF check
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid security token. Please refresh and try again.";
        $message_type = 'danger';
    } else {
        $section = $_POST['save_section'];

        if ($section === 'email_settings') {
            $settings = [
                'smtp_enabled'    => isset($_POST['smtp_enabled']) ? '1' : '0',
                'smtp_host'       => trim($_POST['smtp_host'] ?? ''),
                'smtp_port'       => trim($_POST['smtp_port'] ?? '587'),
                'smtp_user'       => trim($_POST['smtp_user'] ?? ''),
                'smtp_secure'     => trim($_POST['smtp_secure'] ?? 'tls'),
                'smtp_from_email' => trim($_POST['smtp_from_email'] ?? ''),
                'smtp_from_name'  => trim($_POST['smtp_from_name'] ?? '')
            ];

            // Only update password if a new one is provided (password masking protection)
            if (!empty($_POST['smtp_pass'])) {
                $settings['smtp_pass'] = trim($_POST['smtp_pass']);
            }

            $stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            foreach ($settings as $k => $v) {
                $stmt->bind_param("ss", $k, $v);
                $stmt->execute();
            }
            $stmt->close();

            $message = "Email & SMTP configuration updated successfully!";
            $message_type = 'success';
        }

        if ($section === 'sms_settings') {
            $settings = [
                'sms_enabled'     => isset($_POST['sms_enabled']) ? '1' : '0',
                'sms_provider'    => trim($_POST['sms_provider'] ?? 'fast2sms'),
                'sms_api_url'     => trim($_POST['sms_api_url'] ?? ''),
                'sms_sender_id'   => trim($_POST['sms_sender_id'] ?? 'FSTSMS'),
                'sms_route'       => trim($_POST['sms_route'] ?? 'q'),
                'sms_http_method' => trim($_POST['sms_http_method'] ?? 'POST')
            ];

            if (!empty($_POST['sms_api_key'])) {
                $settings['sms_api_key'] = trim($_POST['sms_api_key']);
            }
            if (isset($_POST['sms_api_secret'])) {
                $settings['sms_api_secret'] = trim($_POST['sms_api_secret']);
            }

            $stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            foreach ($settings as $k => $v) {
                $stmt->bind_param("ss", $k, $v);
                $stmt->execute();
            }
            $stmt->close();

            $message = "SMS Provider configuration updated successfully!";
            $message_type = 'success';
        }

        if ($section === 'notification_switches') {
            $switches = [
                'notif_admission_enabled'        => isset($_POST['notif_admission_enabled']) ? '1' : '0',
                'notif_fee_reminder_7d_enabled'  => isset($_POST['notif_fee_reminder_7d_enabled']) ? '1' : '0',
                'notif_payment_confirmed_enabled'=> isset($_POST['notif_payment_confirmed_enabled']) ? '1' : '0',
                'notif_overdue_enabled'          => isset($_POST['notif_overdue_enabled']) ? '1' : '0',
                'notif_student_enabled'          => isset($_POST['notif_student_enabled']) ? '1' : '0',
                'notif_parent_enabled'           => isset($_POST['notif_parent_enabled']) ? '1' : '0',
                'notif_email_enabled'            => isset($_POST['notif_email_enabled']) ? '1' : '0',
                'notif_sms_enabled'              => isset($_POST['notif_sms_enabled']) ? '1' : '0'
            ];

            $stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            foreach ($switches as $k => $v) {
                $stmt->bind_param("ss", $k, $v);
                $stmt->execute();
            }
            $stmt->close();

            $message = "Notification switches and event triggers saved successfully!";
            $message_type = 'success';
        }

        if ($section === 'template_save') {
            $tplId = (int)($_POST['template_id'] ?? 0);
            $tplSubject = trim($_POST['template_subject'] ?? '');
            $tplBody = trim($_POST['template_body'] ?? '');

            if ($tplId > 0 && !empty($tplBody)) {
                $stmt = $conn->prepare("UPDATE notification_templates SET subject = ?, body = ?, updated_at = NOW() WHERE id = ?");
                $stmt->bind_param("ssi", $tplSubject, $tplBody, $tplId);
                $stmt->execute();
                $stmt->close();
                $message = "Message template updated successfully!";
                $message_type = 'success';
            } else {
                $message = "Template body cannot be empty.";
                $message_type = 'warning';
            }
        }
    }
}

// Load current settings
$currentSettings = getNotificationSettings($conn);

// Load message templates
$templatesRes = $conn->query("SELECT * FROM notification_templates ORDER BY channel ASC, id ASC");
$templates = [];
if ($templatesRes) {
    while ($row = $templatesRes->fetch_assoc()) {
        $templates[] = $row;
    }
}

// Load notification logs (with filters and pagination)
$filterChannel = $_GET['log_channel'] ?? '';
$filterStatus = $_GET['log_status'] ?? '';
$filterType = $_GET['log_type'] ?? '';
$searchQuery = trim($_GET['log_search'] ?? '');

$whereClauses = ["1=1"];
$params = [];
$types = "";

if (!empty($filterChannel)) {
    $whereClauses[] = "channel = ?";
    $params[] = $filterChannel;
    $types .= "s";
}
if (!empty($filterStatus)) {
    $whereClauses[] = "status = ?";
    $params[] = $filterStatus;
    $types .= "s";
}
if (!empty($filterType)) {
    $whereClauses[] = "notification_type = ?";
    $params[] = $filterType;
    $types .= "s";
}
if (!empty($searchQuery)) {
    $whereClauses[] = "(student_name LIKE ? OR recipient_contact LIKE ? OR subject LIKE ? OR message_body LIKE ?)";
    $like = "%{$searchQuery}%";
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= "ssss";
}

$whereSql = implode(" AND ", $whereClauses);

// Count total matching logs
$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM notification_logs WHERE {$whereSql}");
if (!empty($params)) {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalLogs = $countStmt->get_result()->fetch_assoc()['total'] ?? 0;
$countStmt->close();

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 25;
$offset = ($page - 1) * $limit;
$totalPages = ceil($totalLogs / $limit);

$logsStmt = $conn->prepare("SELECT * FROM notification_logs WHERE {$whereSql} ORDER BY id DESC LIMIT ? OFFSET ?");
if (!empty($params)) {
    $typesLimit = $types . "ii";
    $paramsLimit = array_merge($params, [$limit, $offset]);
    $logsStmt->bind_param($typesLimit, ...$paramsLimit);
} else {
    $logsStmt->bind_param("ii", $limit, $offset);
}
$logsStmt->execute();
$logs = $logsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$logsStmt->close();

// Active tab
$activeTab = $_GET['tab'] ?? 'switches';
include 'includes/header.php';
?>

<main class="main-content app-main-layout">
<div class="container-fluid py-4 px-md-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-bell-fill text-primary me-2"></i>Notification & Communication System</h3>
            <p class="text-muted mb-0">Configure real-time Email SMTP, SMS Gateways, Automated 7-Day Fee Reminders, Templates & Audit Logs.</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary" id="btnRunCronNow"><i class="bi bi-clock-history me-1"></i>Run 7-Day Fee Reminder Cron Now</button>
            <a href="admin-dashboard.php" class="btn btn-secondary"><i class="bi bi-arrow-left me-1"></i>Dashboard</a>
        </div>
    </div>

    <!-- Alert Message -->
    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show shadow-sm" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Navigation Tabs -->
    <ul class="nav nav-pills mb-4 bg-white p-2 rounded shadow-sm border" id="notifTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= ($activeTab === 'switches') ? 'active' : '' ?>" id="switches-tab" data-bs-toggle="pill" href="#tab-switches" role="tab">
                <i class="bi bi-toggle-on me-1"></i>Notification Switches
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= ($activeTab === 'email') ? 'active' : '' ?>" id="email-tab" data-bs-toggle="pill" href="#tab-email" role="tab">
                <i class="bi bi-envelope-at-fill me-1"></i>Email & SMTP Settings
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= ($activeTab === 'sms') ? 'active' : '' ?>" id="sms-tab" data-bs-toggle="pill" href="#tab-sms" role="tab">
                <i class="bi bi-chat-dots-fill me-1"></i>SMS Gateway Settings
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= ($activeTab === 'templates') ? 'active' : '' ?>" id="templates-tab" data-bs-toggle="pill" href="#tab-templates" role="tab">
                <i class="bi bi-file-earmark-code-fill me-1"></i>Message Templates
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= ($activeTab === 'logs') ? 'active' : '' ?>" id="logs-tab" data-bs-toggle="pill" href="#tab-logs" role="tab">
                <i class="bi bi-journal-text me-1"></i>Notification Audit Logs <span class="badge bg-secondary ms-1"><?= $totalLogs ?></span>
            </a>
        </li>
    </ul>

    <div class="tab-content" id="notifTabsContent">
        <!-- TAB 1: NOTIFICATION SWITCHES -->
        <div class="tab-pane fade <?= ($activeTab === 'switches') ? 'show active' : '' ?>" id="tab-switches" role="tabpanel">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="card-title fw-bold mb-0"><i class="bi bi-sliders text-primary me-2"></i>Real-Time Notification Event Switches</h5>
                    <small class="text-muted">Master toggles to enable or suppress real-time communications across specific events and target recipients.</small>
                </div>
                <div class="card-body p-4">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="save_section" value="notification_switches">

                        <div class="row g-4">
                            <!-- Channel Masters -->
                            <div class="col-12">
                                <h6 class="fw-bold text-uppercase text-primary border-bottom pb-2">Master Delivery Channels</h6>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch p-3 border rounded bg-light">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="notif_email_enabled" name="notif_email_enabled" value="1" <?= (($currentSettings['notif_email_enabled'] ?? '1') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="notif_email_enabled">Master Email Channel</label>
                                    <div class="text-muted small">Enable or disable all outbound Email notifications across the application.</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch p-3 border rounded bg-light">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="notif_sms_enabled" name="notif_sms_enabled" value="1" <?= (($currentSettings['notif_sms_enabled'] ?? '1') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="notif_sms_enabled">Master SMS Channel</label>
                                    <div class="text-muted small">Enable or disable all outbound SMS dispatches via configured SMS Gateway.</div>
                                </div>
                            </div>

                            <!-- Target Audiences -->
                            <div class="col-12 mt-4">
                                <h6 class="fw-bold text-uppercase text-primary border-bottom pb-2">Target Recipient Control</h6>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch p-3 border rounded">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="notif_student_enabled" name="notif_student_enabled" value="1" <?= (($currentSettings['notif_student_enabled'] ?? '1') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="notif_student_enabled">Student Notifications</label>
                                    <div class="text-muted small">Deliver alerts to student's contact mobile number and email.</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch p-3 border rounded">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="notif_parent_enabled" name="notif_parent_enabled" value="1" <?= (($currentSettings['notif_parent_enabled'] ?? '1') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="notif_parent_enabled">Parent / Guardian Notifications</label>
                                    <div class="text-muted small">Deliver alerts to parent's / father's phone number and email.</div>
                                </div>
                            </div>

                            <!-- Event Triggers -->
                            <div class="col-12 mt-4">
                                <h6 class="fw-bold text-uppercase text-primary border-bottom pb-2">Event Triggers</h6>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch p-3 border rounded">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="notif_admission_enabled" name="notif_admission_enabled" value="1" <?= (($currentSettings['notif_admission_enabled'] ?? '1') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="notif_admission_enabled">Admission Approval Confirmation</label>
                                    <div class="text-muted small">Triggered immediately when Admin approves a pending student admission and allocates bed.</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch p-3 border rounded">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="notif_fee_reminder_7d_enabled" name="notif_fee_reminder_7d_enabled" value="1" <?= (($currentSettings['notif_fee_reminder_7d_enabled'] ?? '1') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="notif_fee_reminder_7d_enabled">7-Day Fee Due Reminder</label>
                                    <div class="text-muted small">Automatically triggered exactly 7 days prior to student's fee billing cycle due date.</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch p-3 border rounded">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="notif_payment_confirmed_enabled" name="notif_payment_confirmed_enabled" value="1" <?= (($currentSettings['notif_payment_confirmed_enabled'] ?? '1') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="notif_payment_confirmed_enabled">Fee Payment Confirmation</label>
                                    <div class="text-muted small">Triggered when Admin approves a student's fee payment submission or records payment.</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch p-3 border rounded">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="notif_overdue_enabled" name="notif_overdue_enabled" value="1" <?= (($currentSettings['notif_overdue_enabled'] ?? '1') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="notif_overdue_enabled">Overdue Dues Notice</label>
                                    <div class="text-muted small">Sent when a fee payment remains unpaid past the billing due date.</div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 text-end">
                            <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Save Switches</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- TAB 2: EMAIL & SMTP SETTINGS -->
        <div class="tab-pane fade <?= ($activeTab === 'email') ? 'show active' : '' ?>" id="tab-email" role="tabpanel">
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white border-bottom py-3">
                            <h5 class="card-title fw-bold mb-0"><i class="bi bi-server text-primary me-2"></i>Admin SMTP Server Configuration</h5>
                            <small class="text-muted">Configure your transactional SMTP mail server credentials for reliable outbound notifications.</small>
                        </div>
                        <div class="card-body p-4">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="save_section" value="email_settings">

                                <div class="form-check form-switch p-3 border rounded bg-light mb-4">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="smtp_enabled" name="smtp_enabled" value="1" <?= (($currentSettings['smtp_enabled'] ?? '0') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="smtp_enabled">Enable SMTP Mail Delivery</label>
                                    <div class="text-muted small">When checked, system will authenticate directly with your configured SMTP server. If disabled, fallback to local PHP mail().</div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <label class="form-label fw-semibold">SMTP Host / Server <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="smtp_host" value="<?= htmlspecialchars($currentSettings['smtp_host'] ?? 'smtp.gmail.com') ?>" placeholder="e.g. smtp.gmail.com or mail.yourdomain.com" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">SMTP Port <span class="text-danger">*</span></label>
                                        <input type="number" class="form-control" name="smtp_port" value="<?= htmlspecialchars($currentSettings['smtp_port'] ?? '587') ?>" placeholder="587 or 465" required>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMTP Username</label>
                                        <input type="text" class="form-control" name="smtp_user" value="<?= htmlspecialchars($currentSettings['smtp_user'] ?? '') ?>" placeholder="your-email@gmail.com" autocomplete="off">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMTP Password / App Password</label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" id="smtp_pass" name="smtp_pass" placeholder="<?= !empty($currentSettings['smtp_pass']) ? '•••••••••••• (Saved)' : 'Enter SMTP password' ?>" autocomplete="new-password">
                                            <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('smtp_pass', this)"><i class="bi bi-eye"></i></button>
                                        </div>
                                        <small class="text-muted">Leave blank to keep existing password.</small>
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Encryption Protocol</label>
                                        <select class="form-select" name="smtp_secure">
                                            <option value="tls" <?= (strtolower($currentSettings['smtp_secure'] ?? 'tls') === 'tls') ? 'selected' : '' ?>>TLS (Port 587 recommended)</option>
                                            <option value="ssl" <?= (strtolower($currentSettings['smtp_secure'] ?? '') === 'ssl') ? 'selected' : '' ?>>SSL (Port 465)</option>
                                            <option value="none" <?= (strtolower($currentSettings['smtp_secure'] ?? '') === 'none') ? 'selected' : '' ?>>None (Plain Port 25)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Sender Email Address <span class="text-danger">*</span></label>
                                        <input type="email" class="form-control" name="smtp_from_email" value="<?= htmlspecialchars($currentSettings['smtp_from_email'] ?? 'contact@hostel.com') ?>" placeholder="notifications@hostel.com" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Sender Display Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="smtp_from_name" value="<?= htmlspecialchars($currentSettings['smtp_from_name'] ?? 'Dnyanashree Girls Hostel') ?>" placeholder="Hostel Administration" required>
                                    </div>
                                </div>

                                <div class="mt-4 text-end">
                                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Save SMTP Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Test Email Panel -->
                <div class="col-lg-4">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header bg-white border-bottom py-3">
                            <h5 class="card-title fw-bold mb-0 text-success"><i class="bi bi-send-check me-2"></i>Live SMTP Test</h5>
                            <small class="text-muted">Sends an actual test email using configured SMTP settings.</small>
                        </div>
                        <div class="card-body p-4 d-flex flex-column justify-content-between">
                            <div>
                                <p class="text-muted small">Enter an email address to test real SMTP connection, authentication handshake, and email delivery.</p>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Recipient Test Email</label>
                                    <input type="email" id="inputTestEmail" class="form-control" placeholder="name@example.com" value="<?= htmlspecialchars($_SESSION['ADMIN_EMAIL'] ?? 'admin@hostel.local') ?>">
                                </div>
                                <div id="testEmailResult" class="d-none alert my-3 small"></div>
                            </div>
                            <button type="button" class="btn btn-success w-100 py-2 fw-semibold" id="btnTestEmail">
                                <span class="spinner-border spinner-border-sm d-none me-1" id="testEmailSpinner"></span>
                                <i class="bi bi-envelope-paper me-1" id="testEmailIcon"></i>Send Real Test Email
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: SMS GATEWAY SETTINGS -->
        <div class="tab-pane fade <?= ($activeTab === 'sms') ? 'show active' : '' ?>" id="tab-sms" role="tabpanel">
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white border-bottom py-3">
                            <h5 class="card-title fw-bold mb-0"><i class="bi bi-chat-square-text text-primary me-2"></i>SMS Gateway Provider Configuration</h5>
                            <small class="text-muted">Configure Fast2SMS or any standard HTTP/REST SMS Gateway provider.</small>
                        </div>
                        <div class="card-body p-4">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="save_section" value="sms_settings">

                                <div class="form-check form-switch p-3 border rounded bg-light mb-4">
                                    <input class="form-check-input ms-0 me-3" type="checkbox" id="sms_enabled" name="sms_enabled" value="1" <?= (($currentSettings['sms_enabled'] ?? '0') === '1') ? 'checked' : '' ?> style="transform: scale(1.3);">
                                    <label class="form-check-label fw-bold" for="sms_enabled">Enable SMS Outbound Service</label>
                                    <div class="text-muted small">Activate live SMS dispatches for admission confirmation, 7-day fee due reminders, and payment receipts.</div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMS Provider Engine <span class="text-danger">*</span></label>
                                        <select class="form-select" name="sms_provider" id="sms_provider" onchange="adjustSmsProviderUI(this.value)">
                                            <option value="fast2sms" <?= (strtolower($currentSettings['sms_provider'] ?? 'fast2sms') === 'fast2sms') ? 'selected' : '' ?>>Fast2SMS (Quick / DLT / Bulk V2)</option>
                                            <option value="generic_post" <?= (strtolower($currentSettings['sms_provider'] ?? '') === 'generic_post') ? 'selected' : '' ?>>Generic REST API (HTTP POST)</option>
                                            <option value="generic_get" <?= (strtolower($currentSettings['sms_provider'] ?? '') === 'generic_get') ? 'selected' : '' ?>>Generic REST API (HTTP GET)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">API Endpoint URL <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="sms_api_url" id="sms_api_url" value="<?= htmlspecialchars($currentSettings['sms_api_url'] ?? 'https://www.fast2sms.com/dev/bulkV2') ?>" required>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">API Key / Authorization Token <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" id="sms_api_key" name="sms_api_key" placeholder="<?= !empty($currentSettings['sms_api_key']) ? '•••••••••••• (Saved)' : 'Enter API Key' ?>" autocomplete="new-password">
                                            <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('sms_api_key', this)"><i class="bi bi-eye"></i></button>
                                        </div>
                                        <small class="text-muted">Leave blank to keep existing key.</small>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Sender ID / Header</label>
                                        <input type="text" class="form-control" name="sms_sender_id" value="<?= htmlspecialchars($currentSettings['sms_sender_id'] ?? 'FSTSMS') ?>" placeholder="e.g. FSTSMS or your approved DLT 6-char ID">
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Route / Channel</label>
                                        <select class="form-select" name="sms_route">
                                            <option value="q" <?= (($currentSettings['sms_route'] ?? 'q') === 'q') ? 'selected' : '' ?>>Quick (q) – Fast2SMS default</option>
                                            <option value="dlt" <?= (($currentSettings['sms_route'] ?? '') === 'dlt') ? 'selected' : '' ?>>DLT Transactional</option>
                                            <option value="t" <?= (($currentSettings['sms_route'] ?? '') === 't') ? 'selected' : '' ?>>Transactional (t)</option>
                                            <option value="p" <?= (($currentSettings['sms_route'] ?? '') === 'p') ? 'selected' : '' ?>>Promotional (p)</option>
                                        </select>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">HTTP Method</label>
                                        <select class="form-select" name="sms_http_method">
                                            <option value="POST" <?= (($currentSettings['sms_http_method'] ?? 'POST') === 'POST') ? 'selected' : '' ?>>POST (Recommended)</option>
                                            <option value="GET" <?= (($currentSettings['sms_http_method'] ?? '') === 'GET') ? 'selected' : '' ?>>GET</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="mt-4 text-end">
                                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Save SMS Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Test SMS Panel -->
                <div class="col-lg-4">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header bg-white border-bottom py-3">
                            <h5 class="card-title fw-bold mb-0 text-success"><i class="bi bi-phone me-2"></i>Live Test SMS</h5>
                            <small class="text-muted">Sends an actual SMS to verified number via configured API.</small>
                        </div>
                        <div class="card-body p-4 d-flex flex-column justify-content-between">
                            <div>
                                <p class="text-muted small">Enter an Indian mobile number to trigger a live API call through your SMS provider.</p>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Recipient Mobile Number</label>
                                    <input type="text" id="inputTestPhone" class="form-control" placeholder="10-digit mobile (e.g. 9876543210)">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Test Message</label>
                                    <textarea id="inputTestMsg" class="form-control" rows="3">Test SMS from Dnyanashree Hostel Management System. Gateway active.</textarea>
                                </div>
                                <div id="testSmsResult" class="d-none alert my-3 small"></div>
                            </div>
                            <button type="button" class="btn btn-success w-100 py-2 fw-semibold" id="btnTestSms">
                                <span class="spinner-border spinner-border-sm d-none me-1" id="testSmsSpinner"></span>
                                <i class="bi bi-send me-1" id="testSmsIcon"></i>Send Real Test SMS
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 4: MESSAGE TEMPLATES -->
        <div class="tab-pane fade <?= ($activeTab === 'templates') ? 'show active' : '' ?>" id="tab-templates" role="tabpanel">
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white border-bottom py-3">
                            <h6 class="fw-bold mb-0 text-primary"><i class="bi bi-card-list me-2"></i>Available Templates</h6>
                        </div>
                        <div class="list-group list-group-flush" id="templateListGroup">
                            <?php foreach ($templates as $idx => $t): ?>
                                <button type="button" class="list-group-item list-group-item-action <?= ($idx === 0) ? 'active' : '' ?>" 
                                    onclick="loadTemplateToEditor(<?= htmlspecialchars(json_encode($t)) ?>, this)">
                                    <div class="d-flex w-100 justify-content-between">
                                        <span class="fw-semibold"><?= htmlspecialchars($t['name']) ?></span>
                                        <span class="badge <?= ($t['channel'] === 'email') ? 'bg-info' : 'bg-success' ?>"><?= strtoupper($t['channel']) ?></span>
                                    </div>
                                    <small class="text-truncate d-block opacity-75"><?= htmlspecialchars($t['template_key']) ?></small>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white border-bottom py-3">
                            <h5 class="card-title fw-bold mb-0" id="editorTitle">Edit Template</h5>
                            <small class="text-muted">Customize dynamic email and SMS text with live placeholder tags.</small>
                        </div>
                        <div class="card-body p-4">
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="save_section" value="template_save">
                                <input type="hidden" name="template_id" id="edit_template_id" value="<?= $templates[0]['id'] ?? 0 ?>">

                                <div class="mb-3" id="groupSubject">
                                    <label class="form-label fw-semibold">Email Subject</label>
                                    <input type="text" class="form-control" id="edit_template_subject" name="template_subject" value="<?= htmlspecialchars($templates[0]['subject'] ?? '') ?>">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Message Body (Supports HTML for Email / Plain Text for SMS)</label>
                                    <textarea class="form-control font-monospace" id="edit_template_body" name="template_body" rows="12"><?= htmlspecialchars($templates[0]['body'] ?? '') ?></textarea>
                                </div>

                                <div class="p-3 bg-light rounded border mb-3">
                                    <span class="fw-bold small text-primary d-block mb-1"><i class="bi bi-info-circle me-1"></i>Available Dynamic Placeholders:</span>
                                    <small class="text-muted font-monospace" id="editorPlaceholders"><?= htmlspecialchars($templates[0]['placeholders_help'] ?? '') ?></small>
                                </div>

                                <div class="text-end">
                                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Save Template Changes</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 5: NOTIFICATION AUDIT LOGS -->
        <div class="tab-pane fade <?= ($activeTab === 'logs') ? 'show active' : '' ?>" id="tab-logs" role="tabpanel">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white border-bottom py-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="card-title fw-bold mb-0"><i class="bi bi-journal-check text-primary me-2"></i>Outbound Communication Audit Logs</h5>
                        <form method="GET" class="d-flex gap-2 flex-wrap">
                            <input type="hidden" name="tab" value="logs">
                            <select name="log_channel" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="">All Channels</option>
                                <option value="email" <?= ($filterChannel === 'email') ? 'selected' : '' ?>>Email</option>
                                <option value="sms" <?= ($filterChannel === 'sms') ? 'selected' : '' ?>>SMS</option>
                            </select>
                            <select name="log_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="">All Statuses</option>
                                <option value="sent" <?= ($filterStatus === 'sent') ? 'selected' : '' ?>>Sent</option>
                                <option value="failed" <?= ($filterStatus === 'failed') ? 'selected' : '' ?>>Failed</option>
                                <option value="skipped" <?= ($filterStatus === 'skipped') ? 'selected' : '' ?>>Skipped</option>
                            </select>
                            <input type="text" name="log_search" class="form-control form-control-sm" placeholder="Search logs..." value="<?= htmlspecialchars($searchQuery) ?>">
                            <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i></button>
                            <?php if (!empty($filterChannel) || !empty($filterStatus) || !empty($searchQuery)): ?>
                                <a href="notification-settings.php?tab=logs" class="btn btn-sm btn-outline-secondary">Reset</a>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0 align-middle">
                            <thead class="table-light small text-uppercase">
                                <tr>
                                    <th>ID</th>
                                    <th>Date/Time</th>
                                    <th>Student</th>
                                    <th>Recipient</th>
                                    <th>Channel</th>
                                    <th>Type</th>
                                    <th>Billing Cycle</th>
                                    <th>Status</th>
                                    <th>Details / Response</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($logs)): ?>
                                    <tr>
                                        <td colspan="9" class="text-center py-4 text-muted">No notification logs found matching the filter criteria.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($logs as $l): ?>
                                        <tr>
                                            <td><?= $l['id'] ?></td>
                                            <td><small class="text-muted"><?= formatUIDateTime($l['created_at']) ?></small></td>
                                            <td class="fw-semibold"><?= htmlspecialchars($l['student_name'] ?: 'N/A') ?></td>
                                            <td>
                                                <div><?= htmlspecialchars($l['recipient_name'] ?: 'Recipient') ?> <span class="badge bg-light text-dark border"><?= ucfirst($l['recipient_type']) ?></span></div>
                                                <small class="text-muted font-monospace"><?= htmlspecialchars($l['recipient_contact'] ?: '') ?></small>
                                            </td>
                                            <td>
                                                <span class="badge <?= ($l['channel'] === 'email') ? 'bg-primary' : 'bg-success' ?>">
                                                    <i class="bi <?= ($l['channel'] === 'email') ? 'bi-envelope' : 'bi-chat-dots' ?> me-1"></i><?= strtoupper($l['channel']) ?>
                                                </span>
                                            </td>
                                            <td><small class="badge bg-light text-secondary border"><?= htmlspecialchars($l['notification_type']) ?></small></td>
                                            <td><small><?= htmlspecialchars($l['billing_cycle'] ?: '-') ?></small></td>
                                            <td>
                                                <?php if ($l['status'] === 'sent'): ?>
                                                    <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Sent</span>
                                                <?php elseif ($l['status'] === 'skipped'): ?>
                                                    <span class="badge bg-secondary"><i class="bi bi-dash-circle me-1"></i>Skipped</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>Failed</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-info" onclick='showLogModal(<?= htmlspecialchars(json_encode($l), ENT_QUOTES, 'UTF-8') ?>)'>
                                                    <i class="bi bi-eye"></i> View
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <div class="p-3 border-top d-flex justify-content-between align-items-center">
                            <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?> (<?= $totalLogs ?> records)</span>
                            <ul class="pagination pagination-sm mb-0">
                                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                    <li class="page-item <?= ($p === $page) ? 'active' : '' ?>">
                                        <a class="page-link" href="notification-settings.php?tab=logs&page=<?= $p ?>&log_channel=<?= urlencode($filterChannel) ?>&log_status=<?= urlencode($filterStatus) ?>&log_search=<?= urlencode($searchQuery) ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal for Viewing Log Details -->
<div class="modal fade" id="logDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="logModalTitle">Notification Log Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="logModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
const csrfToken = "<?= $_SESSION['csrf_token'] ?>";

// Password visibility toggle
function togglePasswordVisibility(fieldId, btn) {
    const input = document.getElementById(fieldId);
    const icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
    }
}

// Adjust SMS Provider URL helper
function adjustSmsProviderUI(provider) {
    const urlInput = document.getElementById('sms_api_url');
    if (provider === 'fast2sms') {
        if (!urlInput.value || urlInput.value.includes('generic')) {
            urlInput.value = 'https://www.fast2sms.com/dev/bulkV2';
        }
    }
}

// Load template into editor
function loadTemplateToEditor(tpl, elem) {
    document.querySelectorAll('#templateListGroup button').forEach(b => b.classList.remove('active'));
    elem.classList.add('active');

    document.getElementById('edit_template_id').value = tpl.id;
    document.getElementById('editorTitle').innerText = 'Edit Template: ' + tpl.name;
    document.getElementById('edit_template_subject').value = tpl.subject || '';
    document.getElementById('edit_template_body').value = tpl.body || '';
    document.getElementById('editorPlaceholders').innerText = tpl.placeholders_help || '';

    const groupSub = document.getElementById('groupSubject');
    if (tpl.channel === 'sms') {
        groupSub.style.display = 'none';
    } else {
        groupSub.style.display = 'block';
    }
}

// AJAX: Test Email
document.getElementById('btnTestEmail').addEventListener('click', function() {
    const email = document.getElementById('inputTestEmail').value.trim();
    const resBox = document.getElementById('testEmailResult');
    const spinner = document.getElementById('testEmailSpinner');
    const icon = document.getElementById('testEmailIcon');

    if (!email) {
        alert('Please enter a recipient test email address.');
        return;
    }

    spinner.classList.remove('d-none');
    icon.classList.add('d-none');
    resBox.classList.add('d-none');
    resBox.className = 'alert my-3 small';

    const formData = new FormData();
    formData.append('ajax_action', 'test_email');
    formData.append('csrf_token', csrfToken);
    formData.append('test_email', email);

    fetch('notification-settings.php', { method: 'POST', body: formData })
    .then(r => r.json())
    .then(data => {
        spinner.classList.add('d-none');
        icon.classList.remove('d-none');
        resBox.classList.remove('d-none');
        if (data.success) {
            resBox.classList.add('alert-success');
            resBox.innerHTML = '<strong>' + data.message + '</strong>' + (data.log ? '<br><small class="text-muted">' + data.log + '</small>' : '');
        } else {
            resBox.classList.add('alert-danger');
            resBox.innerHTML = '<strong>' + data.message + '</strong>' + (data.log ? '<br><small class="text-muted">' + data.log + '</small>' : '');
        }
    })
    .catch(err => {
        spinner.classList.add('d-none');
        icon.classList.remove('d-none');
        resBox.classList.remove('d-none');
        resBox.classList.add('alert-danger');
        resBox.innerText = 'Network error during test email request.';
    });
});

// AJAX: Test SMS
document.getElementById('btnTestSms').addEventListener('click', function() {
    const phone = document.getElementById('inputTestPhone').value.trim();
    const msg = document.getElementById('inputTestMsg').value.trim();
    const resBox = document.getElementById('testSmsResult');
    const spinner = document.getElementById('testSmsSpinner');
    const icon = document.getElementById('testSmsIcon');

    if (!phone) {
        alert('Please enter a test mobile number.');
        return;
    }

    spinner.classList.remove('d-none');
    icon.classList.add('d-none');
    resBox.classList.add('d-none');
    resBox.className = 'alert my-3 small';

    const formData = new FormData();
    formData.append('ajax_action', 'test_sms');
    formData.append('csrf_token', csrfToken);
    formData.append('test_phone', phone);
    formData.append('test_message', msg);

    fetch('notification-settings.php', { method: 'POST', body: formData })
    .then(r => r.json())
    .then(data => {
        spinner.classList.add('d-none');
        icon.classList.remove('d-none');
        resBox.classList.remove('d-none');
        if (data.success) {
            resBox.classList.add('alert-success');
            resBox.innerHTML = '<strong>' + data.message + '</strong>' + (data.provider_raw ? '<br><small class="text-muted">' + data.provider_raw + '</small>' : '');
        } else {
            resBox.classList.add('alert-danger');
            resBox.innerHTML = '<strong>' + data.message + '</strong>' + (data.provider_raw ? '<br><small class="text-muted">' + data.provider_raw + '</small>' : '');
        }
    })
    .catch(err => {
        spinner.classList.add('d-none');
        icon.classList.remove('d-none');
        resBox.classList.remove('d-none');
        resBox.classList.add('alert-danger');
        resBox.innerText = 'Network error during test SMS request.';
    });
});

// AJAX: Run Cron Now
document.getElementById('btnRunCronNow').addEventListener('click', function() {
    const btn = this;
    const origText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Running 7-Day Fee Reminder Check...';

    const formData = new FormData();
    formData.append('ajax_action', 'run_cron_now');
    formData.append('csrf_token', csrfToken);

    fetch('notification-settings.php', { method: 'POST', body: formData })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origText;
        alert(data.message || 'Fee reminder run completed.');
        window.location.href = 'notification-settings.php?tab=logs';
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = origText;
        alert('Network error while running cron task.');
    });
});

// Show Log Modal
function showLogModal(log) {
    document.getElementById('logModalTitle').innerText = 'Log #' + log.id + ' – ' + (log.subject || log.notification_type);
    let html = `
        <table class="table table-bordered">
            <tr><th style="width: 30%;">Date / Time</th><td>${log.created_at}</td></tr>
            <tr><th>Student</th><td>${log.student_name || 'N/A'} (ID: ${log.student_id || '-'})</td></tr>
            <tr><th>Recipient</th><td>${log.recipient_name || ''} &lt;${log.recipient_contact}&gt; (${log.recipient_type})</td></tr>
            <tr><th>Channel</th><td><span class="badge ${log.channel === 'email' ? 'bg-primary' : 'bg-success'}">${log.channel.toUpperCase()}</span></td></tr>
            <tr><th>Notification Type</th><td><code>${log.notification_type}</code></td></tr>
            <tr><th>Billing Cycle</th><td>${log.billing_cycle || 'N/A'}</td></tr>
            <tr><th>Status</th><td><strong>${log.status.toUpperCase()}</strong></td></tr>
            ${log.subject ? `<tr><th>Subject</th><td>${log.subject}</td></tr>` : ''}
            <tr><th>Message Body</th><td><pre style="white-space: pre-wrap; font-size: 13px; max-height: 200px; overflow-y: auto;">${log.message_body || ''}</pre></td></tr>
            <tr><th>Provider Response</th><td><pre style="white-space: pre-wrap; font-size: 13px; color: #166534;">${log.provider_response || 'None'}</pre></td></tr>
            <tr><th>Error Details</th><td><pre style="white-space: pre-wrap; font-size: 13px; color: #991b1b;">${log.error_details || 'None'}</pre></td></tr>
        </table>
    `;
    document.getElementById('logModalBody').innerHTML = html;
    new bootstrap.Modal(document.getElementById('logDetailModal')).show();
}
</script>
</div>
</main>

<?php include 'includes/footer.php'; ?>
