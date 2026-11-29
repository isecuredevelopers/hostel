<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

// ----------------------------------------------------
// AJAX Endpoint: Real-time Mobile Duplicate Check
// ----------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'check_mobile') {
    header('Content-Type: application/json; charset=utf-8');
    $mobile = trim($_GET['mobile'] ?? '');
    $res = checkMobileDuplicateStatus($conn, $mobile);
    echo json_encode($res);
    exit();
}

// ----------------------------------------------------
// CSRF Token Management
// ----------------------------------------------------
if (empty($_SESSION['public_admission_csrf'])) {
    $_SESSION['public_admission_csrf'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['public_admission_csrf'];

$page_title = "Online Student Admission Form — Dnyanashree Girls Hostel";
$error_message = "";
$success_app = null;

// Handle Success View
if (isset($_GET['success']) && !empty($_SESSION['last_submitted_app_no'])) {
    $app_no = $_SESSION['last_submitted_app_no'];
    $stmt = $conn->prepare("SELECT * FROM admission_applications WHERE application_no = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $app_no);
        $stmt->execute();
        $success_app = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

// ----------------------------------------------------
// Form Submission Processing
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['success'])) {
    $post_csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrf_token, $post_csrf)) {
        $error_message = "Invalid security token. Please refresh the page and try again.";
    } else {
        // Collect and sanitize fields
        $full_name = trim($_POST['full_name'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        $whatsapp = trim($_POST['whatsapp'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $dob_raw = trim($_POST['dob'] ?? '');
        $gender = trim($_POST['gender'] ?? 'Female');
        $religion = trim($_POST['religion'] ?? '');
        $cast = trim($_POST['cast'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $college = trim($_POST['college'] ?? '');
        $field = trim($_POST['field'] ?? '');
        $years = trim($_POST['years'] ?? '');
        $father_name = trim($_POST['father_name'] ?? '');
        $father_mobile = trim($_POST['father_mobile'] ?? '');
        $father_occupation = trim($_POST['father_occupation'] ?? '');
        $mother_name = trim($_POST['mother_name'] ?? '');
        $mother_mobile = trim($_POST['mother_mobile'] ?? '');
        $mother_occupation = trim($_POST['mother_occupation'] ?? '');
        $guardian_name = trim($_POST['guardian_name'] ?? '');
        $guardian_contact = trim($_POST['guardian_contact'] ?? '');
        $emergency_mobile = trim($_POST['emergency_mobile'] ?? '');
        $blood_group = trim($_POST['blood_group'] ?? '');
        $aadhar = trim($_POST['aadhar'] ?? '');
        $joining_date_raw = trim($_POST['joining_date'] ?? date('Y-m-d'));
        $admin_remarks = trim($_POST['remarks'] ?? '');

        // Dates
        $dob = !empty($dob_raw) ? parseUIDateToDB($dob_raw) : null;
        $joining_date = parseUIDateToDB($joining_date_raw) ?: date('Y-m-d');

        // Validation
        $norm_contact = normalizeMobileNumber($contact);
        if (empty($full_name)) {
            $error_message = "Please enter applicant's Full Name.";
        } elseif (empty($norm_contact) || strlen($norm_contact) !== 10) {
            $error_message = "Please provide a valid 10-digit mobile number.";
        } else {
            // Duplicate mobile check across database
            $dup_check = checkMobileDuplicateStatus($conn, $norm_contact);
            if ($dup_check['status'] === 'registered_student') {
                $error_message = "This mobile number is already registered with an active student (" . htmlspecialchars($dup_check['student']['full_name'] ?? '') . "). If you have questions, please contact the hostel office directly.";
            } elseif ($dup_check['status'] === 'pending_application') {
                $error_message = "An admission application with this mobile number is already under review (" . htmlspecialchars($dup_check['application']['application_no'] ?? '') . "). Please wait for admin approval.";
            } elseif ($dup_check['status'] === 'approved_application') {
                $error_message = "An admission application with this mobile number has already been approved. Please contact the hostel office.";
            } else {
                // Handle file uploads
                $allowed_img_exts = ['jpg', 'jpeg', 'png', 'webp'];
                $allowed_doc_exts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
                $max_size = 5 * 1024 * 1024; // 5MB

                $upload_errors = [];
                $photo_path = '';
                $signature_path = '';
                $guardian_photo_path = '';
                $aadhar_front_path = '';
                $aadhar_back_path = '';

                $upload_fn = function($field_name, $dest_dir, $allowed_exts, $prefix = 'doc_') use (&$upload_errors, $max_size) {
                    if (!isset($_FILES[$field_name]) || $_FILES[$field_name]['error'] === UPLOAD_ERR_NO_FILE) {
                        return '';
                    }
                    $file = $_FILES[$field_name];
                    if ($file['error'] !== UPLOAD_ERR_OK) {
                        $upload_errors[] = "Upload failed for {$field_name}. (Error code: {$file['error']})";
                        return '';
                    }
                    if ($file['size'] > $max_size) {
                        $upload_errors[] = "File {$field_name} exceeds maximum allowed size (5MB).";
                        return '';
                    }
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowed_exts, true)) {
                        $upload_errors[] = "Invalid file type for {$field_name}. Allowed: " . implode(', ', $allowed_exts);
                        return '';
                    }

                    if (!is_dir($dest_dir)) {
                        mkdir($dest_dir, 0755, true);
                    }
                    $new_filename = $prefix . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $target_file = rtrim($dest_dir, '/\\') . DIRECTORY_SEPARATOR . $new_filename;
                    if (!move_uploaded_file($file['tmp_name'], $target_file)) {
                        $upload_errors[] = "Failed to save uploaded file for {$field_name}.";
                        return '';
                    }
                    // Return relative path for web access
                    $rel_dir = basename(dirname($dest_dir)) . '/' . basename($dest_dir);
                    return 'uploads/' . basename($dest_dir) . '/' . $new_filename;
                };

                $photo_path = $upload_fn('photo', __DIR__ . '/uploads/photos', $allowed_img_exts, 'stu_');
                $signature_path = $upload_fn('signature', __DIR__ . '/uploads/signatures', $allowed_img_exts, 'sig_');
                $guardian_photo_path = $upload_fn('guardian_photo', __DIR__ . '/uploads/guardian', $allowed_img_exts, 'grd_');
                $aadhar_front_path = $upload_fn('aadhar_front', __DIR__ . '/uploads/aadhar', $allowed_doc_exts, 'aaf_');
                $aadhar_back_path = $upload_fn('aadhar_back', __DIR__ . '/uploads/aadhar', $allowed_doc_exts, 'aab_');

                if (!empty($upload_errors)) {
                    $error_message = implode('<br>', $upload_errors);
                } else {
                    // Generate Unique Application Number: APP-YYYYMMDD-XXXX
                    $date_part = date('Ymd');
                    $prefix = "APP-{$date_part}-";
                    $seq_stmt = $conn->prepare("SELECT MAX(CAST(RIGHT(application_no, 4) AS UNSIGNED)) as max_seq FROM admission_applications WHERE application_no LIKE ?");
                    $like_arg = $prefix . '%';
                    $seq_stmt->bind_param("s", $like_arg);
                    $seq_stmt->execute();
                    $seq_row = $seq_stmt->get_result()->fetch_assoc();
                    $seq_stmt->close();
                    $next_seq = ($seq_row && $seq_row['max_seq']) ? ((int)$seq_row['max_seq'] + 1) : 1;
                    $application_no = sprintf("APP-%s-%04d", $date_part, $next_seq);

                    // Insert application record
                    $ins_stmt = $conn->prepare("
                        INSERT INTO admission_applications (
                            application_no, full_name, contact, whatsapp, email, dob, gender, religion, cast, address,
                            college, field, years, father_name, father_mobile, father_occupation, mother_name,
                            mother_mobile, mother_occupation, guardian_name, guardian_contact, emergency_mobile,
                            blood_group, aadhar, joining_date, photo, signature, guardian_photo, aadhar_front,
                            aadhar_back, status, admin_remarks, created_at, updated_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, NOW(), NOW())
                    ");

                    if (!$ins_stmt) {
                        $error_message = "Database preparation error: " . $conn->error;
                    } else {
                        $ins_stmt->bind_param(
                            "sssssssssssssssssssssssssssssss",
                            $application_no, $full_name, $norm_contact, $whatsapp, $email, $dob, $gender, $religion, $cast, $address,
                            $college, $field, $years, $father_name, $father_mobile, $father_occupation, $mother_name,
                            $mother_mobile, $mother_occupation, $guardian_name, $guardian_contact, $emergency_mobile,
                            $blood_group, $aadhar, $joining_date, $photo_path, $signature_path, $guardian_photo_path,
                            $aadhar_front_path, $aadhar_back_path, $admin_remarks
                        );

                        if ($ins_stmt->execute()) {
                            $_SESSION['last_submitted_app_no'] = $application_no;
                            $_SESSION['public_admission_csrf'] = bin2hex(random_bytes(32)); // Rotate token
                            header("Location: public-admission.php?success=1");
                            exit();
                        } else {
                            $error_message = "Failed to save application: " . $ins_stmt->error;
                        }
                        $ins_stmt->close();
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?= htmlspecialchars($page_title) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/vendor/flatpickr/flatpickr.min.css">
<style>
:root {
    --primary-gradient: linear-gradient(135deg, #4f46e5 0%, #3b82f6 50%, #06b6d4 100%);
    --bg-page: #f1f5f9;
    --card-shadow: 0 10px 30px rgba(0,0,0,0.08);
}
body {
    font-family: 'Poppins', sans-serif;
    background: var(--bg-page);
    color: #1e293b;
    margin: 0;
    padding: 0;
    min-height: 100vh;
}
.header-hero {
    background: var(--primary-gradient);
    color: #fff;
    padding: 3rem 1rem 4rem;
    text-align: center;
    position: relative;
    overflow: hidden;
}
.header-hero::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    height: 30px;
    background: var(--bg-page);
    border-radius: 30px 30px 0 0;
}
.hero-title {
    font-size: 2rem;
    font-weight: 700;
    letter-spacing: -0.5px;
}
.hero-sub {
    font-size: 1rem;
    opacity: 0.9;
    max-width: 650px;
    margin: 0.5rem auto 0;
}
.form-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: var(--card-shadow);
    border: none;
    margin-top: -20px;
    margin-bottom: 50px;
}
.section-badge {
    background: #eef2ff;
    color: #4338ca;
    font-weight: 600;
    font-size: 0.85rem;
    padding: 4px 12px;
    border-radius: 50px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 8px;
}
.form-section-title {
    font-size: 1.15rem;
    font-weight: 600;
    color: #0f172a;
    border-bottom: 2px solid #e2e8f0;
    padding-bottom: 8px;
    margin-bottom: 20px;
}
.form-label {
    font-size: 0.88rem;
    font-weight: 500;
    color: #334155;
    margin-bottom: 4px;
}
.form-control, .form-select {
    font-size: 0.95rem;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    padding: 0.6rem 0.85rem;
    transition: all 0.2s;
}
.form-control:focus, .form-select:focus {
    border-color: #6366f1;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
}
.live-feedback {
    font-size: 0.82rem;
    margin-top: 4px;
}
.notice-box {
    background: #eff6ff;
    border-left: 4px solid #3b82f6;
    border-radius: 8px;
    padding: 14px 16px;
    margin-bottom: 24px;
    font-size: 0.9rem;
    color: #1e3a8a;
}
.btn-submit-app {
    background: var(--primary-gradient);
    border: none;
    color: #fff;
    font-size: 1.1rem;
    font-weight: 600;
    padding: 0.9rem 2.5rem;
    border-radius: 10px;
    box-shadow: 0 4px 14px rgba(79, 70, 229, 0.35);
    transition: transform 0.2s, box-shadow 0.2s;
}
.btn-submit-app:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(79, 70, 229, 0.45);
    color: #fff;
}
.success-card {
    background: #fff;
    border-radius: 18px;
    box-shadow: var(--card-shadow);
    padding: 2.5rem;
    text-align: center;
}
.app-id-pill {
    background: #eef2ff;
    border: 2px dashed #6366f1;
    color: #3730a3;
    font-size: 1.6rem;
    font-weight: 700;
    letter-spacing: 1px;
    padding: 12px 24px;
    border-radius: 12px;
    display: inline-flex;
    align-items: center;
    gap: 12px;
    margin: 1.5rem 0;
}
@media print {
    body { background: #fff !important; }
    .header-hero, .no-print { display: none !important; }
    .form-card, .success-card { box-shadow: none !important; border: 1px solid #ccc !important; }
}
</style>
</head>
<body>

<!-- Header Banner -->
<header class="header-hero">
    <div class="container">
        <div class="d-inline-flex align-items-center justify-content-center bg-white bg-opacity-25 rounded-circle p-3 mb-3">
            <i class="bi bi-buildings-fill fs-2"></i>
        </div>
        <h1 class="hero-title">Dnyanashree Girls Hostel</h1>
        <p class="hero-sub">Student Admission Application Portal • Safe, Modern & Secure Accommodation</p>
    </div>
</header>

<main class="container">
    <div class="row justify-content-center">
        <div class="col-lg-10 col-xl-9">

            <?php if ($success_app): ?>
                <!-- SUCCESS ACKNOWLEDGEMENT VIEW -->
                <div class="success-card my-4">
                    <div class="text-success mb-2" style="font-size: 3.5rem;">
                        <i class="bi bi-check-circle-fill"></i>
                    </div>
                    <h2 class="fw-bold text-dark mb-1">Application Submitted Successfully!</h2>
                    <p class="text-muted mb-3">Your admission application has been registered in the hostel system.</p>

                    <div class="d-flex justify-content-center">
                        <div class="app-id-pill">
                            <span id="appIdText"><?= htmlspecialchars($success_app['application_no']) ?></span>
                            <button type="button" class="btn btn-sm btn-outline-primary no-print" onclick="copyAppId()" title="Copy Application ID">
                                <i class="bi bi-clipboard"></i> Copy
                            </button>
                        </div>
                    </div>

                    <div class="alert alert-warning d-inline-block text-start px-4 py-3 rounded-3 mb-4" style="max-width: 680px;">
                        <div class="d-flex gap-2">
                            <i class="bi bi-hourglass-split fs-4 text-warning mt-1"></i>
                            <div>
                                <strong class="d-block text-dark">Status: Pending Admin Approval</strong>
                                <span class="small text-secondary">
                                    Your admission application has been submitted successfully.<br>
                                    <strong>Application ID: <?= htmlspecialchars($success_app['application_no']) ?></strong><br>
                                    Our hostel management will review your submitted details, verify room & bed availability, and allocate your room and bed shortly. You will be notified once approved.
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Application Summary -->
                    <div class="card bg-light border text-start mb-4">
                        <div class="card-header bg-white fw-bold py-3">
                            <i class="bi bi-file-earmark-person me-2 text-primary"></i>Submitted Application Summary
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <span class="text-muted small d-block">Full Name</span>
                                    <strong class="text-dark"><?= htmlspecialchars($success_app['full_name']) ?></strong>
                                </div>
                                <div class="col-md-6">
                                    <span class="text-muted small d-block">Contact Number</span>
                                    <strong class="text-dark"><?= htmlspecialchars($success_app['contact']) ?></strong>
                                </div>
                                <div class="col-md-6">
                                    <span class="text-muted small d-block">Preferred Joining Date</span>
                                    <strong class="text-dark"><?= formatUIDate($success_app['joining_date']) ?></strong>
                                </div>
                                <div class="col-md-6">
                                    <span class="text-muted small d-block">Submission Time</span>
                                    <strong class="text-dark"><?= formatUIDatetime($success_app['created_at']) ?></strong>
                                </div>
                                <div class="col-md-6">
                                    <span class="text-muted small d-block">College / Institute</span>
                                    <strong class="text-dark"><?= htmlspecialchars($success_app['college'] ?: 'Not Provided') ?></strong>
                                </div>
                                <div class="col-md-6">
                                    <span class="text-muted small d-block">Email Address</span>
                                    <strong class="text-dark"><?= htmlspecialchars($success_app['email'] ?: 'Not Provided') ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-center gap-3 flex-wrap no-print">
                        <button type="button" class="btn btn-outline-secondary px-4 py-2" onclick="window.print()">
                            <i class="bi bi-printer me-2"></i>Print Acknowledgement
                        </button>
                        <a href="public-admission.php" class="btn btn-primary px-4 py-2">
                            <i class="bi bi-plus-circle me-2"></i>Submit Another Application
                        </a>
                    </div>
                </div>

                <script>
                function copyAppId() {
                    const text = document.getElementById('appIdText').innerText.trim();
                    navigator.clipboard.writeText(text).then(() => {
                        alert('Application ID copied: ' + text);
                    }).catch(() => {
                        prompt('Copy Application ID:', text);
                    });
                }
                </script>

            <?php else: ?>

                <!-- ADMISSION APPLICATION FORM -->
                <div class="card form-card p-4 p-md-5">

                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i>
                            <?= $error_message ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <div class="notice-box d-flex gap-3 align-items-center">
                        <i class="bi bi-info-circle-fill fs-3 text-primary"></i>
                        <div>
                            <strong>Application & Allotment Information:</strong>
                            <div class="small">
                                This form registers your admission application with the hostel. Room selection, bed allocation, and monthly rent will be configured and approved directly by the hostel administration upon review.
                            </div>
                        </div>
                    </div>

                    <form action="public-admission.php" method="POST" enctype="multipart/form-data" id="publicAdmissionForm" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                        <!-- SECTION 1: PERSONAL DETAILS -->
                        <div class="mb-4">
                            <span class="section-badge"><i class="bi bi-person"></i> Step 1 of 5</span>
                            <h5 class="form-section-title">Personal Information</h5>

                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label" for="full_name">Full Name of Student <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="full_name" name="full_name" placeholder="First Name Middle Name Surname" required value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="contact">Mobile / Contact Number <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted">+91</span>
                                        <input type="tel" class="form-control" id="contact" name="contact" maxlength="10" placeholder="10-digit mobile" required value="<?= htmlspecialchars($_POST['contact'] ?? '') ?>" autocomplete="tel">
                                    </div>
                                    <div id="mobileFeedback" class="live-feedback"></div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="whatsapp">WhatsApp Number</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light text-muted">+91</span>
                                        <input type="tel" class="form-control" id="whatsapp" name="whatsapp" maxlength="10" placeholder="WhatsApp mobile" value="<?= htmlspecialchars($_POST['whatsapp'] ?? '') ?>">
                                    </div>
                                    <div class="form-check mt-1">
                                        <input class="form-check-input" type="checkbox" id="sameAsContact" onchange="syncWhatsApp()">
                                        <label class="form-check-label small text-muted" for="sameAsContact">Same as mobile number</label>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="email">Email Address <span class="text-muted small">(Optional)</span></label>
                                    <input type="email" class="form-control" id="email" name="email" placeholder="student@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                                    <div class="form-text small">Not mandatory. You can leave this blank if you do not have an email.</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="dob">Date of Birth</label>
                                    <input type="text" class="form-control date-picker-input" id="dob" name="dob" placeholder="DD/MM/YYYY" value="<?= htmlspecialchars($_POST['dob'] ?? '') ?>">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="gender">Gender <span class="text-danger">*</span></label>
                                    <select class="form-select" id="gender" name="gender" required>
                                        <option value="Female" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Female') ? 'selected' : 'selected' ?>>Female</option>
                                        <option value="Male" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Male') ? 'selected' : '' ?>>Male</option>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="blood_group">Blood Group</label>
                                    <select class="form-select" id="blood_group" name="blood_group">
                                        <option value="">-- Select Blood Group --</option>
                                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'] as $bg): ?>
                                            <option value="<?= $bg ?>" <?= (isset($_POST['blood_group']) && $_POST['blood_group'] === $bg) ? 'selected' : '' ?>><?= $bg ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="aadhar">Aadhar Card Number</label>
                                    <input type="text" class="form-control" id="aadhar" name="aadhar" maxlength="14" placeholder="12-digit Aadhar" value="<?= htmlspecialchars($_POST['aadhar'] ?? '') ?>">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="religion">Religion</label>
                                    <input type="text" class="form-control" id="religion" name="religion" placeholder="e.g. Hindu, Muslim, Christian" value="<?= htmlspecialchars($_POST['religion'] ?? '') ?>">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="cast">Caste / Category</label>
                                    <input type="text" class="form-control" id="cast" name="cast" placeholder="e.g. General, OBC, SC, ST" value="<?= htmlspecialchars($_POST['cast'] ?? '') ?>">
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 2: ADDRESS INFORMATION -->
                        <div class="mb-4">
                            <span class="section-badge"><i class="bi bi-geo-alt"></i> Step 2 of 5</span>
                            <h5 class="form-section-title">Address Information</h5>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label" for="address">Permanent Residential Address</label>
                                    <textarea class="form-control" id="address" name="address" rows="3" placeholder="House/Flat No, Street, Village/Town, Taluka, District, State, PIN Code"><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 3: ACADEMIC DETAILS -->
                        <div class="mb-4">
                            <span class="section-badge"><i class="bi bi-mortarboard"></i> Step 3 of 5</span>
                            <h5 class="form-section-title">Academic & College Details</h5>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="college">College / Institution Name</label>
                                    <input type="text" class="form-control" id="college" name="college" placeholder="e.g. Dnyanashree Institute" value="<?= htmlspecialchars($_POST['college'] ?? '') ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="field">Course / Field of Study</label>
                                    <input type="text" class="form-control" id="field" name="field" placeholder="e.g. B.Tech Computer, B.Com, MBA" value="<?= htmlspecialchars($_POST['field'] ?? '') ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="years">Academic Year</label>
                                    <select class="form-select" id="years" name="years">
                                        <option value="">-- Select Year --</option>
                                        <option value="1st Year" <?= (isset($_POST['years']) && $_POST['years'] === '1st Year') ? 'selected' : '' ?>>1st Year</option>
                                        <option value="2nd Year" <?= (isset($_POST['years']) && $_POST['years'] === '2nd Year') ? 'selected' : '' ?>>2nd Year</option>
                                        <option value="3rd Year" <?= (isset($_POST['years']) && $_POST['years'] === '3rd Year') ? 'selected' : '' ?>>3rd Year</option>
                                        <option value="4th Year" <?= (isset($_POST['years']) && $_POST['years'] === '4th Year') ? 'selected' : '' ?>>4th Year</option>
                                        <option value="Other" <?= (isset($_POST['years']) && $_POST['years'] === 'Other') ? 'selected' : '' ?>>Other</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 4: PARENTS & GUARDIAN DETAILS -->
                        <div class="mb-4">
                            <span class="section-badge"><i class="bi bi-people"></i> Step 4 of 5</span>
                            <h5 class="form-section-title">Parents & Guardian Information</h5>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label" for="father_name">Father's Name</label>
                                    <input type="text" class="form-control" id="father_name" name="father_name" value="<?= htmlspecialchars($_POST['father_name'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="father_mobile">Father's Mobile Number</label>
                                    <input type="tel" class="form-control" id="father_mobile" name="father_mobile" maxlength="10" placeholder="10-digit mobile" value="<?= htmlspecialchars($_POST['father_mobile'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="father_occupation">Father's Occupation</label>
                                    <input type="text" class="form-control" id="father_occupation" name="father_occupation" value="<?= htmlspecialchars($_POST['father_occupation'] ?? '') ?>">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="mother_name">Mother's Name</label>
                                    <input type="text" class="form-control" id="mother_name" name="mother_name" value="<?= htmlspecialchars($_POST['mother_name'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="mother_mobile">Mother's Mobile Number</label>
                                    <input type="tel" class="form-control" id="mother_mobile" name="mother_mobile" maxlength="10" placeholder="10-digit mobile" value="<?= htmlspecialchars($_POST['mother_mobile'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="mother_occupation">Mother's Occupation</label>
                                    <input type="text" class="form-control" id="mother_occupation" name="mother_occupation" value="<?= htmlspecialchars($_POST['mother_occupation'] ?? '') ?>">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_name">Local Guardian Name</label>
                                    <input type="text" class="form-control" id="guardian_name" name="guardian_name" value="<?= htmlspecialchars($_POST['guardian_name'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_contact">Local Guardian Contact</label>
                                    <input type="tel" class="form-control" id="guardian_contact" name="guardian_contact" maxlength="10" placeholder="10-digit mobile" value="<?= htmlspecialchars($_POST['guardian_contact'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="emergency_mobile">Emergency Contact Number <span class="text-danger">*</span></label>
                                    <input type="tel" class="form-control" id="emergency_mobile" name="emergency_mobile" maxlength="10" placeholder="Emergency mobile" required value="<?= htmlspecialchars($_POST['emergency_mobile'] ?? '') ?>">
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 5: JOINING PREFERENCE & DOCUMENTS -->
                        <div class="mb-4">
                            <span class="section-badge"><i class="bi bi-calendar-event"></i> Step 5 of 5</span>
                            <h5 class="form-section-title">Joining Preference & Document Uploads</h5>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="joining_date">Preferred Joining Date <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control date-picker-input" id="joining_date" name="joining_date" placeholder="DD/MM/YYYY" required value="<?= htmlspecialchars($_POST['joining_date'] ?? date('d/m/Y')) ?>">
                                    <div class="form-text small">Date you intend to check-in to the hostel.</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="remarks">Special Preferences / Remarks</label>
                                    <input type="text" class="form-control" id="remarks" name="remarks" placeholder="e.g. Preferred roommate, AC preference, ground floor preference" value="<?= htmlspecialchars($_POST['remarks'] ?? '') ?>">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="photo">Student Passport Photo</label>
                                    <input type="file" class="form-control" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
                                    <div class="form-text small">JPG, PNG or WebP (Max 5MB).</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="signature">Student Signature</label>
                                    <input type="file" class="form-control" id="signature" name="signature" accept="image/jpeg,image/png,image/webp">
                                    <div class="form-text small">JPG, PNG or WebP (Max 5MB).</div>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="guardian_photo">Parent / Guardian Photo</label>
                                    <input type="file" class="form-control" id="guardian_photo" name="guardian_photo" accept="image/jpeg,image/png,image/webp">
                                    <div class="form-text small">JPG, PNG or WebP.</div>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="aadhar_front">Aadhar Card (Front)</label>
                                    <input type="file" class="form-control" id="aadhar_front" name="aadhar_front" accept="image/jpeg,image/png,image/webp,application/pdf">
                                    <div class="form-text small">JPG, PNG or PDF.</div>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label" for="aadhar_back">Aadhar Card (Back)</label>
                                    <input type="file" class="form-control" id="aadhar_back" name="aadhar_back" accept="image/jpeg,image/png,image/webp,application/pdf">
                                    <div class="form-text small">JPG, PNG or PDF.</div>
                                </div>
                            </div>
                        </div>

                        <!-- SUBMIT BUTTON -->
                        <div class="text-center pt-3 border-top">
                            <button type="submit" class="btn btn-submit-app px-5 py-3" id="submitBtn">
                                <i class="bi bi-send-fill me-2"></i>Submit Admission Application
                            </button>
                            <div class="small text-muted mt-2">
                                By submitting, you confirm that all information provided is accurate and true.
                            </div>
                        </div>
                    </form>
                </div>

            <?php endif; ?>

        </div>
    </div>
</main>

<footer class="text-center py-4 text-muted small">
    <div class="container">
        &copy; <?= date('Y') ?> Dnyanashree Girls Hostel. All rights reserved. •
        <a href="staff-login.php" class="text-decoration-none text-muted">Hostel Staff Login</a>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/vendor/flatpickr/flatpickr.min.js"></script>
<script>
// Flatpickr for DD/MM/YYYY date inputs
document.addEventListener('DOMContentLoaded', function() {
    flatpickr('.date-picker-input', {
        dateFormat: 'd/m/Y',
        allowInput: true
    });
});

// Sync WhatsApp
function syncWhatsApp() {
    const contact = document.getElementById('contact');
    const wa = document.getElementById('whatsapp');
    const chk = document.getElementById('sameAsContact');
    if (chk && chk.checked && contact && wa) {
        wa.value = contact.value;
    }
}

// Live Duplicate Mobile Check
const contactInput = document.getElementById('contact');
const mobileFeedback = document.getElementById('mobileFeedback');
const submitBtn = document.getElementById('submitBtn');

if (contactInput) {
    contactInput.addEventListener('blur', function() {
        const val = this.value.trim();
        if (!val || val.length < 10) {
            mobileFeedback.innerHTML = '';
            if (submitBtn) submitBtn.disabled = false;
            return;
        }

        mobileFeedback.innerHTML = '<span class="text-muted"><i class="bi bi-arrow-repeat spin"></i> Checking mobile availability...</span>';

        fetch('public-admission.php?action=check_mobile&mobile=' + encodeURIComponent(val))
            .then(res => res.json())
            .then(data => {
                if (data.status === 'registered_student') {
                    mobileFeedback.innerHTML = '<div class="alert alert-danger py-1 px-2 mt-1 mb-0 small"><i class="bi bi-x-circle me-1"></i><strong>Already Admitted:</strong> ' + data.message + '</div>';
                    if (submitBtn) submitBtn.disabled = true;
                } else if (data.status === 'pending_application') {
                    mobileFeedback.innerHTML = '<div class="alert alert-warning py-1 px-2 mt-1 mb-0 small"><i class="bi bi-hourglass-split me-1"></i><strong>Pending Application:</strong> ' + data.message + '</div>';
                    if (submitBtn) submitBtn.disabled = true;
                } else if (data.status === 'approved_application') {
                    mobileFeedback.innerHTML = '<div class="alert alert-info py-1 px-2 mt-1 mb-0 small"><i class="bi bi-check-circle me-1"></i><strong>Application Approved:</strong> ' + data.message + '</div>';
                    if (submitBtn) submitBtn.disabled = true;
                } else if (data.status === 'rejected_application') {
                    mobileFeedback.innerHTML = '<div class="text-info mt-1 small"><i class="bi bi-info-circle me-1"></i>Previous application was rejected. You may submit a new application.</div>';
                    if (submitBtn) submitBtn.disabled = false;
                } else if (data.status === 'available') {
                    mobileFeedback.innerHTML = '<span class="text-success small"><i class="bi bi-check-circle-fill me-1"></i>Mobile number is available.</span>';
                    if (submitBtn) submitBtn.disabled = false;
                } else {
                    mobileFeedback.innerHTML = '';
                    if (submitBtn) submitBtn.disabled = false;
                }
            })
            .catch(() => {
                mobileFeedback.innerHTML = '';
                if (submitBtn) submitBtn.disabled = false;
            });
    });
}
</script>
</body>
</html>
