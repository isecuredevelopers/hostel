<?php
session_start();
include 'includes/config.php'; 

// --- START: SECURITY CHECK (Student Access - FIXED) ---
// Redirect if not logged in as a student (using correct session keys)
if (!isset($_SESSION['STUDENT_ID']) || strtolower($_SESSION['STUDENT_ROLE'] ?? '') !== 'student') {
    // Defensive coding: Destroy session and redirect
    session_unset();
    session_destroy();
    header("Location: student-login.php");
    exit();
}
// --- END: SECURITY CHECK ---

// Current Logged in Student's User ID (from users table / session) - FIXED
$student_user_id = (int)$_SESSION['STUDENT_ID'];
$page_title = "Apply for Leave (Gate Pass) | Dnyanashree Girls Hostel";

// --- 1. Fetch Student Profile ID and Name ---
$student_profile_id = 0;
// Use user_name from session if available, otherwise default
$full_name = $_SESSION['STUDENT_NAME'] ?? 'Student'; // Assuming STUDENT_NAME is set, or defaulting
$profile_sql = "SELECT id, full_name FROM students WHERE user_id = ?"; 
$stmt_profile = $conn->prepare($profile_sql);

if ($stmt_profile && $stmt_profile->bind_param("i", $student_user_id) && $stmt_profile->execute()) {
    $profile_result = $stmt_profile->get_result();
    $profile = $profile_result->fetch_assoc() ?? [];
    $student_profile_id = $profile['id'] ?? 0;
    // Update full_name with the one from the profile if found
    $full_name = $profile['full_name'] ?? $full_name; 
    $stmt_profile->close();
}

$message = '';
$message_type = '';

// Default values for form persistence in case of error
$reason = $_POST['reason'] ?? '';
$out_date = $_POST['out_date'] ?? date('Y-m-d');
$in_date = $_POST['in_date'] ?? date('Y-m-d', strtotime('+1 day'));
$out_time = $_POST['out_time'] ?? '10:00';
$in_time = $_POST['in_time'] ?? '18:00';

// ----------------------------------------------------------------------
// --- 2. Handle Form Submission ---
// ----------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $student_profile_id > 0) {
    
    // Get and sanitize form data
    $reason = trim($_POST['reason'] ?? '');
    $out_date = trim($_POST['out_date'] ?? '');
    $in_date = trim($_POST['in_date'] ?? '');
    // Ensure HH:MM:SS format for database insertion
    $out_time_db = trim($_POST['out_time'] ?? '10:00') . ':00'; 
    $in_time_db = trim($_POST['in_time'] ?? '18:00') . ':00'; 
    
    // Simple validation
    if (empty($reason) || empty($out_date) || empty($in_date)) {
        $message = "Please fill in all required fields (Reason, Out Date, and Return Date).";
        $message_type = 'danger';
    } elseif (strtotime($out_date . ' ' . $out_time_db) >= strtotime($in_date . ' ' . $in_time_db)) {
        $message = "Return date/time must be after the departure date/time.";
        $message_type = 'danger';
    } else {
        // Form is valid, proceed with insertion
        $status = 'Pending'; // Default status for a new leave request
        
        // Use students.id ($student_profile_id) for the student_id foreign key
        $insert_sql = "
            INSERT INTO student_leaves 
            (student_id, reason, out_date, out_time, in_date, in_time, status, requested_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ";
        $stmt_insert = $conn->prepare($insert_sql);
        
        if ($stmt_insert) {
            $stmt_insert->bind_param("issssss", 
                $student_profile_id, 
                $reason, 
                $out_date, 
                $out_time_db, 
                $in_date, 
                $in_time_db, 
                $status
            );
            
            if ($stmt_insert->execute()) {
                $message = "Gate Pass request submitted successfully! Please wait for approval.";
                $message_type = 'success';
                // Clear form persistence variables after successful submission
                $reason = $out_date = $in_date = $out_time = $in_time = ''; 
            } else {
                $message = "Error submitting request: " . $conn->error;
                $message_type = 'danger';
            }
            $stmt_insert->close();
        } else {
             $message = "Database error preparing statement.";
             $message_type = 'danger';
        }
    }
}

include 'includes/header-2.php'; 
?>

<style>
/* CSS Styles (Unchanged) */
.main-content { padding: 20px; }
.form-card {
    background: #ffffff;
    border-radius: 15px;
    padding: 30px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
}
.form-header h2 {
    font-weight: 700;
    color: #6a11cb;
    margin-bottom: 5px;
}
.form-header p {
    color: #6c757d;
    margin-bottom: 25px;
}
.form-control, .form-select {
    border-radius: 8px;
    padding: 10px 15px;
}
.btn-primary {
    background: linear-gradient(135deg, #667eea, #764ba2);
    border: none;
    transition: all 0.3s ease;
}
.btn-primary:hover {
    box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
}
.alert {
    border-radius: 8px;
}

/* Responsive adjustments */
@media (max-width: 576px) {
    .form-card {
        padding: 20px;
        border-radius: 10px;
        margin: 10px;
    }
    .form-header h2 {
        font-size: 1.5rem;
    }
}
</style>

<div class="main-content">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="form-card">
                    <div class="form-header text-center">
                        <i class="bi bi-geo-alt-fill text-danger mb-3" style="font-size: 3rem;"></i>
                        <h2>Apply for Gate Pass</h2>
                        <p>Welcome, <?= htmlspecialchars($full_name) ?>. Complete this form to request permission to leave the hostel premises.</p>
                    </div>

                    <?php if ($message): ?>
                        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="out_date" class="form-label">Departure Date *</label>
                                <input type="date" class="form-control" id="out_date" name="out_date" value="<?= htmlspecialchars($out_date) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="out_time" class="form-label">Departure Time</label>
                                <input type="time" class="form-control" id="out_time" name="out_time" value="<?= htmlspecialchars($out_time) ?>">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="in_date" class="form-label">Return Date *</label>
                                <input type="date" class="form-control" id="in_date" name="in_date" value="<?= htmlspecialchars($in_date) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="in_time" class="form-label">Return Time</label>
                                <input type="time" class="form-control" id="in_time" name="in_time" value="<?= htmlspecialchars($in_time) ?>">
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="reason" class="form-label">Reason for Leave *</label>
                            <textarea class="form-control" id="reason" name="reason" rows="3" placeholder="e.g., Family function, Doctor's appointment, Home Visit" required><?= htmlspecialchars($reason) ?></textarea>
                            <div class="form-text">Please provide a clear and detailed reason.</div>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="bi bi-send-fill me-2"></i> Submit Leave Request
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>