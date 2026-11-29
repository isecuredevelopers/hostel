<?php
ob_start();
session_start();
include 'includes/config.php';

// ✅ Access Control
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') ||
            (isset($_SESSION['ADMIN_ROLE']) && in_array(strtolower($_SESSION['ADMIN_ROLE']), ['admin','superadmin','warden']));

if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

// ✅ Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $message = trim($_POST['message']);
    $audience = trim($_POST['audience'] ?? 'All');
    $target_user_id = !empty($_POST['target_user_id']) ? trim($_POST['target_user_id']) : null;
    if ($audience !== 'Individual') $target_user_id = null;

    $posted_by = $_SESSION['user_id'] ?? null;
    $file_path = null;
    $file_name = null;

    // ✅ File Upload
    if (!empty($_FILES['attachment']['name'])) {
        $target_dir = "uploads/notifications/";
        if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
        $original_filename = basename($_FILES['attachment']['name']);
        $extension = pathinfo($original_filename, PATHINFO_EXTENSION);
        $safe_filename = time() . "_" . hash('sha256', $original_filename) . '.' . $extension;
        $target_file = $target_dir . $safe_filename;

        if ($_FILES['attachment']['size'] > 2097152) {
            $_SESSION['flash_error'] = "File size exceeds 2MB limit.";
            header("Location: send-notification.php");
            exit();
        }
        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $target_file)) {
            $file_path = $target_file;
            $file_name = $original_filename;
        } else {
            $_SESSION['flash_error'] = "File upload failed. Check permissions.";
            header("Location: send-notification.php");
            exit();
        }
    }

    // ✅ Insert Notification
    $stmt = $conn->prepare("
        INSERT INTO notifications (title, message, audience, target_user_id, file_path, file_name, posted_by, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->bind_param("ssssssi", $title, $message, $audience, $target_user_id, $file_path, $file_name, $posted_by);
    if ($stmt->execute()) {
        $_SESSION['flash_success'] = "Notification posted successfully!";
    } else {
        $_SESSION['flash_error'] = "Database error: " . $stmt->error;
        error_log("Notification Error: " . $stmt->error);
    }
    $stmt->close();
    header("Location: notifications-all.php");
    exit();
}

// ✅ Fetch Students & Staff
$students_res = $conn->query("SELECT id, full_name FROM students ORDER BY full_name ASC");
$students = $students_res ? $students_res->fetch_all(MYSQLI_ASSOC) : [];

$staff_res = $conn->query("SELECT id, name, designation FROM hostel_staff ORDER BY name ASC");
$staff = $staff_res ? $staff_res->fetch_all(MYSQLI_ASSOC) : [];

$page_title = "Send Notification | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<!-- ✅ PAGE CONTENT -->
<div class="container-fluid py-4" style="min-height:100vh; background:#f8f9fa;">
    <div class="row justify-content-center">
        <div class="col-xl-7 col-lg-8 col-md-10 col-sm-12">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white fw-semibold">
                    <i class="bi bi-send-check-fill me-2"></i> Send New Notification
                </div>
                <div class="card-body p-4">

                    <!-- ✅ Alert Messages -->
                    <?php if (!empty($_SESSION['flash_success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show">
                            <?= $_SESSION['flash_success']; unset($_SESSION['flash_success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($_SESSION['flash_error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show">
                            <?= $_SESSION['flash_error']; unset($_SESSION['flash_error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- ✅ Form -->
                    <form method="post" enctype="multipart/form-data" class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control" required placeholder="Enter notification title">
                        </div>

                        <div class="col-12">
                            <label class="form-label">Message</label>
                            <textarea name="message" rows="4" class="form-control" placeholder="Write your message here..."></textarea>
                        </div>

                        <div class="col-md-6 col-sm-12">
                            <label class="form-label">Audience</label>
                            <select name="audience" id="audienceSelect" class="form-select" required>
                                <option value="All">All Users</option>
                                <option value="Students">All Students</option>
                                <option value="Staff">All Staff</option>
                                <option value="Individual">Individual (Specific Person)</option>
                            </select>
                        </div>

                        <div class="col-md-6 col-sm-12" id="individualTargetSelect" style="display:none;">
                            <label class="form-label">Select Individual Target</label>
                            <select class="form-select searchable" name="target_user_id" id="targetUserIdSelect" data-placeholder="Type to search student or staff..." required>
                                <option value="">Select Student or Staff...</option>

                                <optgroup label="Students">
                                    <?php foreach ($students as $s): ?>
                                        <option value="STU-<?= $s['id']; ?>"><?= htmlspecialchars($s['full_name']); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>

                                <optgroup label="Hostel Staff">
                                    <?php foreach ($staff as $s): ?>
                                        <option value="STF-<?= $s['id']; ?>"><?= htmlspecialchars($s['name']) . " (" . htmlspecialchars($s['designation'] ?? 'Staff') . ")"; ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>

                        <div class="col-md-6 col-sm-12">
                            <label class="form-label">Attach Document</label>
                            <input type="file" name="attachment" class="form-control" accept=".pdf,.doc,.docx,.jpg,.png,.jpeg">
                            <small class="text-muted">Optional — PDF, DOC, or image files only. Max 2MB.</small>
                        </div>

                        <div class="col-12 text-end mt-3">
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="bi bi-send"></i> Send Notification
                            </button>
                            <a href="notifications-all.php" class="btn btn-outline-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ✅ Styles for Responsiveness -->
<style>
@media (max-width: 768px) {
    .card-body { padding: 1rem; }
    .btn { width: 100%; margin-bottom: 10px; }
    .card-header { font-size: 1rem; text-align: center; }
}
@media (max-width: 576px) {
    .form-label { font-size: 0.9rem; }
    input, textarea, select { font-size: 0.9rem; }
}
</style>

<!-- ✅ JS & Plugins -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
$(document).ready(function(){
    // Enable searchable dropdown
    $('#targetUserIdSelect').select2({
        width: '100%',
        placeholder: function(){ return $(this).data('placeholder'); }
    });

    // Show/hide individual target selector
    $('#audienceSelect').on('change', function(){
        const val = $(this).val();
        const targetSelectContainer = $('#individualTargetSelect');
        const targetSelectElement = $('#targetUserIdSelect');
        if (val === 'Individual') {
            targetSelectContainer.show();
            targetSelectElement.prop('required', true);
        } else {
            targetSelectContainer.hide();
            targetSelectElement.prop('required', false).val('').trigger('change');
        }
    }).trigger('change');
});
</script>

<?php include 'includes/footer.php'; ob_end_flush(); ?>
