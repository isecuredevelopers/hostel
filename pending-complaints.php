<?php
session_start();
include 'includes/config.php';

// --- UPDATED ACCESS CONTROL: Allow Student and all relevant Staff roles ---
$allowed_staff_roles = ['admin', 'superadmin', 'warden'];
$allowed_roles = array_merge(['student'], $allowed_staff_roles); // ['student', 'admin', 'superadmin', 'warden']

// Check the session key
if(!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], $allowed_roles)){
    // Note: If staff login uses ADMIN_ROLE, you should change the check to $_SESSION['ADMIN_ROLE'] 
    // and update the $user_role variable accordingly.
    header("Location: staff-login.php");
    exit();
}

$user_role = $_SESSION['user_role'];
// Ensure $student_id is an integer or null
$student_id = ($user_role=='student' && isset($_SESSION['user_id'])) ? intval($_SESSION['user_id']) : null;
$msg = '';
$error = '';

// --- Handle Admin Action Updates (SECURED with Prepared Statements) ---
// Staff roles can resolve complaints
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action_id']) && in_array($user_role, $allowed_staff_roles)){
    $action_id = intval($_POST['action_id']);
    $status = trim($_POST['status']);
    $remark = trim($_POST['remark']);

    // Input validation for status (optional but recommended)
    $valid_statuses = ['accepted', 'rejected', 'resolved'];
    if (!in_array($status, $valid_statuses)) {
        $error = "❌ Invalid status value provided.";
    } elseif ($action_id <= 0) {
        $error = "❌ Invalid complaint ID.";
    } else {
        // Use prepared statement for secure update
        $stmt = $conn->prepare("UPDATE student_complaints SET status=?, remark=?, updated_at=NOW() WHERE id=?");
        $stmt->bind_param("ssi", $status, $remark, $action_id);
        
        if($stmt->execute()){
            $msg = "✅ Complaint updated successfully!";
        } else {
            $error = "❌ Failed to update complaint: " . $stmt->error;
        }
        $stmt->close();
    }
}

// --- Fetch Complaints (Secured) ---
if($user_role=='student'){
    // Student: Fetch only their complaints
    $stmt = $conn->prepare("SELECT * FROM student_complaints WHERE student_id=? ORDER BY created_at DESC");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $complaints = $stmt->get_result();
    $stmt->close();
} else {
    // Staff: Fetch all complaints with student name
    $complaints = $conn->query("
        SELECT sc.*, s.full_name 
        FROM student_complaints sc
        JOIN students s ON sc.student_id = s.id
        ORDER BY sc.created_at DESC
    ");
}
?>

<?php include 'includes/header.php'; ?>

<style>
/* Basic Styles */
.main-content { padding: 20px; }
.card { border-radius:12px; box-shadow:0 6px 18px rgba(0,0,0,0.08); margin-bottom:24px; }
.card-body h2 { margin-bottom: 20px; }

/* Complaint List Item */
.complaint-item { border:1px solid #ddd; border-radius:10px; padding:14px; margin-bottom:12px; background:#fff; }
.complaint-item strong { display:block; margin-bottom:4px; font-weight:600; }
.complaint-item small { color: #666; }

/* Status Badges */
.status-pending { background-color: #ffc107; color: #343a40; font-weight:bold; padding: 4px 8px; border-radius: 4px; } /* Warning */
.status-accepted { background-color: #007bff; color: white; font-weight:bold; padding: 4px 8px; border-radius: 4px; } /* Primary */
.status-rejected { background-color: #dc3545; color: white; font-weight:bold; padding: 4px 8px; border-radius: 4px; } /* Danger */
.status-resolved { background-color: #28a745; color: white; font-weight:bold; padding: 4px 8px; border-radius: 4px; } /* Success */

/* Admin Form */
.admin-action { margin-top:12px; padding-top: 10px; border-top: 1px dashed #eee; }
.form-select, .form-control { border-radius: 8px; font-size: 0.9rem; }
.btn-primary { background-color: #0d6efd; border-color: #0d6efd; }

@media(max-width: 768px) {
    .admin-action .row > div { margin-bottom: 8px; }
}
</style>

<div class="main-content">
    <h2>Complaints History</h2>

    <?php if($msg != ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>
    <?php if($error != ''): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body" style="max-height:600px; overflow-y:auto; padding: 15px;">
            <?php
            if($complaints->num_rows > 0){
                while($c = $complaints->fetch_assoc()){
                    echo "<div class='complaint-item'>";
                    
                    // Display Student Name for Staff
                    if(!empty($c['full_name'])) echo "<strong>Student: ".htmlspecialchars($c['full_name'])." (ID: {$c['student_id']})</strong>";
                    
                    // Display Status
                    echo "<strong>Status: <span class='status-".htmlspecialchars($c['status'])."'>".ucfirst($c['status'])."</span></strong>";
                    
                    // Display Remark if present
                    if(!empty($c['remark'])) echo "<p><strong>Remark:</strong> ".nl2br(htmlspecialchars($c['remark']))."</p>";
                    
                    // Display Complaint
                    echo "<p>".nl2br(htmlspecialchars($c['complaint']))."</p>";
                    
                    // Display Submission Time
                    echo "<small>Submitted: ".date("d-m-Y h:i A", strtotime($c['created_at']))."</small>";

                    // --- Admin Action Form ---
                    if(in_array($user_role, $allowed_staff_roles)){
                        echo "
                        <form method='post' class='admin-action'>
                            <input type='hidden' name='action_id' value='{$c['id']}'>
                            <div class='row g-2 mt-2 align-items-end'>
                                <div class='col-md-3 col-6'>
                                    <label class='form-label d-block d-md-none'>Status</label>
                                    <select name='status' class='form-select' required>
                                        <option value='pending' ".($c['status']=='pending'?'selected':'').">Pending</option>
                                        <option value='accepted' ".($c['status']=='accepted'?'selected':'').">Accept</option>
                                        <option value='rejected' ".($c['status']=='rejected'?'selected':'').">Reject</option>
                                        <option value='resolved' ".($c['status']=='resolved'?'selected':'').">Resolved</option>
                                    </select>
                                </div>
                                <div class='col-md-6 col-12'>
                                    <label class='form-label d-block d-md-none'>Remark</label>
                                    <input type='text' name='remark' class='form-control' placeholder='Add remark for student' value='".htmlspecialchars($c['remark'])."'>
                                </div>
                                <div class='col-md-3 col-6'>
                                    <button type='submit' class='btn btn-primary w-100'><i class='bi bi-check-circle'></i> Update</button>
                                </div>
                            </div>
                        </form>";
                    }

                    echo "</div>";
                }
            } else {
                echo "<p>No complaints submitted.</p>";
            }
            ?>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<?php include 'includes/footer.php'; ?>