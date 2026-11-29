<?php
// staff-view.php

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Configuration file must define $conn (mysqli connection)
include 'includes/config.php';

/* --------------------------
   ✅ Access Control
---------------------------*/
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), array_map('strtolower', $allowed_roles))) {
    header("Location: staff-login.php");
    exit();
}

/* --------------------------
   ✅ Validate Staff ID
---------------------------*/
// Tries to get the staff ID from the URL (e.g., ?id=123)
$staff_id = isset($_GET['id']) && is_numeric($_GET['id']) ? intval($_GET['id']) : 0;
if ($staff_id <= 0) {
    // If ID is missing or invalid, display an error and exit
    $page_title = "Error | Dnyanashree Girls Hostel";
    include 'includes/header.php'; // Include header for consistent styling
    echo "<div class='container mt-5'><div class='alert alert-danger m-4'>
          ⚠️ **Invalid or missing staff ID.** Please ensure the URL contains a valid staff ID (e.g., staff-view.php?id=1). 
          <a href='staff-list-profiles.php' class='btn btn-sm btn-primary ms-2'>Go Back to Staff List</a>
          </div></div>";
    include 'includes/footer.php';
    exit();
}

$page_title = "View Staff Profile | Dnyanashree Girls Hostel";
include 'includes/header.php'; // Include header only if validation succeeds

/* --------------------------
   1️⃣ Fetch Staff Basic Info
---------------------------*/
// Use prepared statement to prevent SQL Injection
$stmt = $conn->prepare("SELECT * FROM hostel_staff WHERE id = ?");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$staff) {
    // If ID is valid but no record is found, display a warning
    echo "<div class='container mt-5'><div class='alert alert-warning m-4'>
          ❌ **Staff record not found.** The ID **#$staff_id** does not exist.
          <a href='staff-list-profiles.php' class='btn btn-sm btn-secondary ms-2'>Back to List</a>
          </div></div>";
    include 'includes/footer.php';
    exit();
}

/* --------------------------
   2️⃣ Attendance (Last 5 Records)
---------------------------*/
$q1 = $conn->prepare("
    SELECT attendance_date, in_time, out_time, status 
    FROM staff_attendance 
    WHERE staff_id = ? 
    ORDER BY attendance_date DESC 
    LIMIT 5
");
$q1->bind_param("i", $staff_id);
$q1->execute();
$attendance_data = $q1->get_result()->fetch_all(MYSQLI_ASSOC);
$q1->close();

/* --------------------------
   3️⃣ Leave Requests (Last 5 Records)
---------------------------*/
$q2 = $conn->prepare("
    SELECT leave_start_date, leave_end_date, leave_type, approval_status, reason 
    FROM staff_leave 
    WHERE staff_id = ? 
    ORDER BY request_date DESC 
    LIMIT 5
");
$q2->bind_param("i", $staff_id);
$q2->execute();
$leave_data = $q2->get_result()->fetch_all(MYSQLI_ASSOC);
$q2->close();

/* --------------------------
   4️⃣ Payroll (Last Record)
---------------------------*/
$q3 = $conn->prepare("
    SELECT pay_month, basic_salary AS payroll_basic_salary, days_present, days_absent, net_payable, payment_method, payment_date 
    FROM staff_payroll 
    WHERE staff_id = ? 
    ORDER BY payment_date DESC 
    LIMIT 1
");
$q3->bind_param("i", $staff_id);
$q3->execute();
$payroll = $q3->get_result()->fetch_assoc();
$q3->close();

/* --------------------------
   5️⃣ Complaints (Last 5 Records)
---------------------------*/
$q4 = $conn->prepare("
    SELECT ticket_id, subject, status, created_at 
    FROM staff_complaints 
    WHERE staff_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$q4->bind_param("i", $staff_id);
$q4->execute();
$complaints = $q4->get_result()->fetch_all(MYSQLI_ASSOC);
$q4->close();
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <div class="d-flex justify-content-between align-items-center my-3">
                <h2>👩‍💼 Staff Profile - **<?php echo htmlspecialchars($staff['name']); ?>**</h2>
                <a href="staff-list-profiles.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to List</a>
            </div>

            <div class="card shadow-sm mb-4 p-4">
                <h4>Basic Details</h4>
                <div class="row g-3">
                    <div class="col-md-3"><strong>Staff Code:</strong><br><?php echo htmlspecialchars($staff['staff_code']); ?></div>
                    <div class="col-md-3"><strong>Designation:</strong><br><?php echo htmlspecialchars($staff['designation']); ?></div>
                    <div class="col-md-3"><strong>Mobile:</strong><br><?php echo htmlspecialchars($staff['mobile']); ?></div>
                    <div class="col-md-3"><strong>Status:</strong><br>
                        <span class="badge bg-<?php echo $staff['status'] == 'Active' ? 'success' : 'secondary'; ?>">
                            <?php echo htmlspecialchars($staff['status']); ?>
                        </span>
                    </div>
                </div>
                <hr>
                <div class="row g-3">
                    <div class="col-md-4"><strong>Joining Date:</strong><br><?php echo htmlspecialchars($staff['joining_date']); ?></div>
                    <div class="col-md-4"><strong>Current Basic Salary:</strong><br>₹<?php echo number_format($staff['basic_salary'], 2); ?></div>
                    <div class="col-md-4"><strong>Assigned Block:</strong><br><?php echo htmlspecialchars($staff['assigned_block'] ?? 'N/A'); ?></div>
                </div>
                <hr>
                <div><strong>Address:</strong><br><?php echo nl2br(htmlspecialchars($staff['address'])); ?></div>
                <div class="mt-3">
                    <a href="staff-edit-details.php?id=<?php echo $staff_id; ?>" class="btn btn-warning btn-sm"><i class="bi bi-pencil"></i> Edit Details</a>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-4">
                    <div class="card shadow-sm p-3">
                        <h5>🕓 Recent Attendance</h5>
                        <table class="table table-sm table-striped">
                            <thead><tr><th>Date</th><th>In</th><th>Out</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php if ($attendance_data): ?>
                                    <?php foreach ($attendance_data as $a): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($a['attendance_date']); ?></td>
                                            <td><?php echo htmlspecialchars($a['in_time'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($a['out_time'] ?? '-'); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $a['status'] == 'Present' ? 'success' : 'danger'; ?>">
                                                    <?php echo htmlspecialchars($a['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="text-center text-muted">No recent attendance records found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="col-md-6 mb-4">
                    <div class="card shadow-sm p-3">
                        <h5>💰 Last Payroll</h5>
                        <?php if ($payroll): ?>
                            <p><strong>Month Paid:</strong> **<?php echo htmlspecialchars($payroll['pay_month']); ?>**</p>
                            <p><strong>Salary (for period):</strong> ₹<?php echo number_format($payroll['payroll_basic_salary'], 2); ?></p>
                            <p><strong>Days Present:</strong> <?php echo htmlspecialchars($payroll['days_present']); ?></p>
                            <p><strong>Days Absent:</strong> <?php echo htmlspecialchars($payroll['days_absent']); ?></p>
                            <p><strong>Net Payable:</strong> **₹<?php echo number_format($payroll['net_payable'], 2); ?>**</p>
                            <p><strong>Payment Method:</strong> <?php echo htmlspecialchars($payroll['payment_method']); ?></p>
                            <p><strong>Payment Date:</strong> <?php echo htmlspecialchars($payroll['payment_date']); ?></p>
                        <?php else: ?>
                            <p class="text-muted">No payroll record found.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6 mb-4">
                    <div class="card shadow-sm p-3">
                        <h5>🏖️ Recent Leave Requests</h5>
                        <table class="table table-sm table-striped">
                            <thead><tr><th>From</th><th>To</th><th>Type</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php if ($leave_data): ?>
                                    <?php foreach ($leave_data as $l): 
                                        $badge_class = 'secondary';
                                        if ($l['approval_status'] == 'Approved') $badge_class = 'success';
                                        elseif ($l['approval_status'] == 'Pending') $badge_class = 'warning';
                                        elseif ($l['approval_status'] == 'Rejected') $badge_class = 'danger';
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($l['leave_start_date']); ?></td>
                                            <td><?php echo htmlspecialchars($l['leave_end_date']); ?></td>
                                            <td><?php echo htmlspecialchars($l['leave_type']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $badge_class; ?>">
                                                    <?php echo htmlspecialchars($l['approval_status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="text-center text-muted">No leave records found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="col-md-6 mb-4">
                    <div class="card shadow-sm p-3">
                        <h5>📋 Recent Complaints</h5>
                        <table class="table table-sm table-striped">
                            <thead><tr><th>ID</th><th>Subject</th><th>Status</th><th>Date</th></tr></thead>
                            <tbody>
                                <?php if ($complaints): ?>
                                    <?php foreach ($complaints as $c): 
                                        $badge_class = $c['status'] == 'Closed' ? 'success' : ($c['status'] == 'In Progress' ? 'info' : 'danger');
                                    ?>
                                        <tr>
                                            <td>#<?php echo htmlspecialchars($c['ticket_id']); ?></td>
                                            <td><?php echo htmlspecialchars($c['subject']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $badge_class; ?>">
                                                    <?php echo htmlspecialchars($c['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('Y-m-d', strtotime($c['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="text-center text-muted">No complaints filed.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>

<?php include 'includes/footer.php'; ?>