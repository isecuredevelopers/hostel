<?php
session_start();
include 'includes/config.php'; 

// --- 1. Security Check (FIXED and Robust) ---
// If STUDENT_ID is not set OR STUDENT_ROLE is not 'student', redirect.
if (!isset($_SESSION['STUDENT_ID']) || strtolower($_SESSION['STUDENT_ROLE'] ?? '') !== 'student') {
    // If user is not logged in as a student, destroy session and redirect.
    session_unset();
    session_destroy();
    header("Location: student-login.php");
    exit();
}

$page_title = "My Complaints | Dnyanashree Girls Hostel";

// Using the correct session key
$student_user_id = (int)$_SESSION['STUDENT_ID']; 

$success_message = '';
$error_message = '';
$complaint_history = [];

// --- 2. Get students.id (Profile ID) ---
$student_profile_id = 0;
// Fetch the student's primary ID (from students table) using the user_id (from session)
$profile_sql = "SELECT id FROM students WHERE user_id = ?"; 
$stmt_profile = $conn->prepare($profile_sql);

if ($stmt_profile && $stmt_profile->bind_param("i", $student_user_id) && $stmt_profile->execute()) {
    $profile_result = $stmt_profile->get_result();
    if ($profile_data = $profile_result->fetch_assoc()) {
        $student_profile_id = $profile_data['id'];
    } else {
        // This case indicates a valid user_id in session but no corresponding student profile
        $error_message = "Student profile not found. Cannot proceed with complaints.";
    }
    $stmt_profile->close();
} else {
    $error_message = "Database error during profile check: " . $conn->error;
}

// ----------------------------------------------------------------------
// --- 3. Handle New Complaint Submission (POST Request) ---
// ----------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_complaint']) && $student_profile_id > 0) {
    
    $new_complaint_text = trim($_POST['complaint_text'] ?? '');
    
    if (empty($new_complaint_text)) {
        $error_message = "Complaint text cannot be empty.";
    } elseif (strlen($new_complaint_text) < 10) {
        $error_message = "Please provide a more detailed complaint (at least 10 characters).";
    } else {
        $initial_status = 'Pending';
        $current_datetime = date('Y-m-d H:i:s');

        $insert_sql = "INSERT INTO student_complaints (student_id, complaint, status, created_at) VALUES (?, ?, ?, ?)";
        $stmt_insert = $conn->prepare($insert_sql);
        
        if ($stmt_insert && $stmt_insert->bind_param("isss", $student_profile_id, $new_complaint_text, $initial_status, $current_datetime) && $stmt_insert->execute()) {
            // Post/Redirect/Get (PRG) pattern to prevent form resubmission
            header("Location: complaints.php?success=1");
            exit();
        } else {
            $error_message = "Error registering complaint: " . $conn->error;
        }
        $stmt_insert->close();
    }
}

// Check for success message after PRG pattern redirect
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $success_message = "Complaint registered successfully! The administration will look into it shortly.";
}


// ----------------------------------------------------------------------
// --- 4. Fetch Complaint History ---
// ----------------------------------------------------------------------
if ($student_profile_id > 0) {
    $history_sql = "
        SELECT 
            id, 
            complaint, 
            status, 
            remark, 
            DATE_FORMAT(created_at, '%d/%m/%Y %h:%i A') as created_on 
        FROM student_complaints 
        WHERE student_id = ? 
        ORDER BY created_at DESC
    ";
    $stmt_history = $conn->prepare($history_sql);

    if ($stmt_history && $stmt_history->bind_param("i", $student_profile_id) && $stmt_history->execute()) {
        $history_result = $stmt_history->get_result();
        $complaint_history = $history_result->fetch_all(MYSQLI_ASSOC);
        $stmt_history->close();
    } else {
        $error_message .= (empty($error_message) ? "" : " ") . "Error fetching history: " . $conn->error;
    }
}


include 'includes/header-2.php'; 
?>

<style>
/* --- Layout Fix for Footer --- */
html, body {
    height: 100%;
    margin: 0;
    display: flex;
    flex-direction: column;
}
.main-content { 
    padding: 30px; 
    background-color: #f8f9fa;
    flex-grow: 1; 
} 
/* --- Complaint Specific Styles --- */
.card-complaint {
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}
.status-badge {
    padding: 5px 10px;
    border-radius: 10px;
    font-size: 0.9rem;
    font-weight: 600;
    white-space: nowrap;
}
/* Ensure these classes match your table status values exactly (e.g., 'Pending', 'In Progress' -> 'In_Progress') */
.status-Pending { background-color: #ffc107; color: #343a40; }
.status-In_Progress { background-color: #0dcaf0; color: #343a40; }
.status-Resolved { background-color: #198754; color: #fff; }
.status-Rejected { background-color: #dc3545; color: #fff; }

.table-complaint td, .table-complaint th {
    vertical-align: middle;
    font-size: 0.95rem;
}
.table-complaint td:nth-child(2) {
    max-width: 350px;
    white-space: normal;
}
</style>

<div class="main-content">
    <div class="container-fluid">
        <h2 class="mb-4 text-danger"><i class="bi bi-megaphone-fill me-2"></i> Register & Track Complaints</h2>
        
        <?php if ($success_message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= htmlspecialchars($success_message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?= htmlspecialchars($error_message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="card card-complaint mb-5">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0"><i class="bi bi-file-earmark-plus-fill me-2"></i> Submit a New Complaint</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="complaints.php"> 
                    <div class="mb-3">
                        <label for="complaint_text" class="form-label fw-bold">Describe Your Issue (Minimum 10 characters)</label>
                        <textarea class="form-control" id="complaint_text" name="complaint_text" rows="4" required></textarea>
                        <div class="form-text">Please be clear and provide details about the location (e.g., Room No. 205, Mess Hall, etc.)</div>
                    </div>
                    <button type="submit" name="submit_complaint" class="btn btn-danger"><i class="bi bi-send-fill me-2"></i> Register Complaint</button>
                </form>
            </div>
        </div>

        <h4 class="mb-3 text-primary"><i class="bi bi-list-columns-reverse me-2"></i> Complaint History & Status</h4>
        
        <?php if (empty($complaint_history)): ?>
            <div class="alert alert-info">
                No previous complaints found. Use the form above to submit your first complaint.
            </div>
        <?php else: ?>
            <div class="card card-complaint">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0 table-complaint">
                            <thead>
                                <tr>
                                    <th style="width: 10%;">ID</th>
                                    <th style="width: 35%;">Complaint</th>
                                    <th style="width: 15%;">Date Submitted</th>
                                    <th style="width: 15%;">Status</th>
                                    <th style="width: 25%;">Admin Remark</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($complaint_history as $complaint): 
                                    // Replace spaces with underscores for CSS class matching
                                    $status_class = 'status-' . str_replace(' ', '_', htmlspecialchars($complaint['status']));
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($complaint['id']) ?></td>
                                        <td><?= htmlspecialchars($complaint['complaint']) ?></td>
                                        <td><?= htmlspecialchars($complaint['created_on']) ?></td>
                                        <td>
                                            <span class="status-badge <?= $status_class ?>">
                                                <?= htmlspecialchars($complaint['status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            $remark = htmlspecialchars($complaint['remark'] ?? 'N/A');
                                            // Provide a default "Action taken" message if resolved but no specific remark is stored
                                            if ($complaint['status'] === 'Resolved' && trim($remark) === 'N/A') {
                                                echo 'Action taken.';
                                            } else {
                                                echo $remark;
                                            }
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </div>
</div>

<?php 
include 'includes/footer.php'; 
?>