<?php
session_start();

// Include database configuration & functions
require_once 'includes/config.php';
require_once 'includes/functions.php';

// --- SECURITY CHECK (Role-Based Access Control) ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$allowed_roles = ['admin', 'superadmin', 'warden', 'staff'];
$user_role = strtolower($_SESSION['ADMIN_ROLE']);

// Enforce role access control
if (!in_array($user_role, $allowed_roles)) {
    switch ($user_role) {
        case 'warden':
        case 'staff':
            header("Location: admin-dashboard.php");
            break;
        default:
            session_unset();
            session_destroy();
            header("Location: staff-login.php");
            break;
    }
    exit();
}

// --- AJAX ACTION: GET SUBMISSION DETAILS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_approval_details') {
    header('Content-Type: application/json');
    $sub_id = intval($_POST['submission_id'] ?? 0);
    if ($sub_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid submission ID.']);
        exit();
    }

    $q = $conn->prepare("
        SELECT fps.*, s.full_name AS student_name, s.application_no, s.contact AS student_contact
        FROM fee_payment_submissions fps
        LEFT JOIN students s ON fps.student_id = s.id
        WHERE fps.id = ?
        LIMIT 1
    ");
    $q->bind_param("i", $sub_id);
    $q->execute();
    $sub = $q->get_result()->fetch_assoc();
    $q->close();

    if (!$sub) {
        echo json_encode(['success' => false, 'message' => 'Payment submission record not found.']);
        exit();
    }

    $sub['payment_date_fmt'] = formatUIDate($sub['payment_date']);
    $sub['created_at_fmt'] = formatUIDate($sub['created_at']);

    // Fetch details of billing months covered
    $months = json_decode($sub['billing_months_json'], true) ?: [];
    $months_detail = [];
    if (!empty($months)) {
        $m_ids = implode(',', array_map('intval', $months));
        $mq = $conn->query("SELECT id, month_number, cycle_label, cycle_start_date, cycle_end_date, fee_amount, status FROM student_fee_schedules WHERE id IN ($m_ids) ORDER BY MONTH(cycle_start_date) ASC, cycle_start_date ASC");
        if ($mq) {
            while ($mr = $mq->fetch_assoc()) {
                $mr['cycle_start_fmt'] = formatUIDate($mr['cycle_start_date']);
                $mr['cycle_end_fmt'] = formatUIDate($mr['cycle_end_date']);
                $mr['month_name_year'] = date('F Y', strtotime($mr['cycle_start_date']));
                $months_detail[] = $mr;
            }
        }
    }

    echo json_encode([
        'success' => true,
        'submission' => $sub,
        'months' => $months_detail
    ]);
    exit();
}

// --- AJAX ACTION: APPROVE FEE SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'approve_fee_submission') {
    header('Content-Type: application/json');
    $sub_id = intval($_POST['submission_id'] ?? 0);
    $admin_remarks = trim($_POST['admin_remarks'] ?? '');
    $admin_id = intval($_SESSION['ADMIN_ID'] ?? 1);
    $admin_name = $_SESSION['ADMIN_NAME'] ?? 'Administrator';

    $err = null;
    $res = approveFeePaymentSubmission($conn, $sub_id, $admin_id, $admin_name, $admin_remarks, $err);
    if ($res) {
        $rec = $conn->query("SELECT receipt_no FROM fee_receipts WHERE payment_submission_id = {$sub_id} LIMIT 1")->fetch_assoc();
        $receipt_no = $rec['receipt_no'] ?? '';
        echo json_encode([
            'success' => true,
            'message' => 'Fee payment approved successfully! Receipt generated: ' . $receipt_no,
            'receipt_no' => $receipt_no,
            'receipt_url' => 'view-receipt.php?receipt_no=' . urlencode($receipt_no)
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => $err ?: 'Failed to approve payment submission.']);
    }
    exit();
}

// --- AJAX ACTION: REJECT FEE SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reject_fee_submission') {
    header('Content-Type: application/json');
    $sub_id = intval($_POST['submission_id'] ?? 0);
    $rejection_reason = trim($_POST['rejection_reason'] ?? '');
    $admin_id = intval($_SESSION['ADMIN_ID'] ?? 1);
    $admin_name = $_SESSION['ADMIN_NAME'] ?? 'Administrator';

    if (empty($rejection_reason)) {
        echo json_encode(['success' => false, 'message' => 'Please provide a reason for rejecting this payment submission.']);
        exit();
    }

    $err = null;
    $res = rejectFeePaymentSubmission($conn, $sub_id, $admin_id, $admin_name, $rejection_reason, $err);
    if ($res) {
        echo json_encode(['success' => true, 'message' => 'Fee payment rejected. The billing months remain marked as rejected and can be resubmitted.']);
    } else {
        echo json_encode(['success' => false, 'message' => $err ?: 'Failed to reject payment submission.']);
    }
    exit();
}

// --- FETCH PENDING APPROVALS ---
$pending_submissions = [];
$pending_approvals_count = 0;
$p_res = $conn->query("
    SELECT fps.*, s.full_name AS student_name, s.application_no, s.contact AS student_contact
    FROM fee_payment_submissions fps
    LEFT JOIN students s ON fps.student_id = s.id
    WHERE fps.status = 'submitted'
    ORDER BY fps.created_at DESC
");
if ($p_res) {
    while ($pr = $p_res->fetch_assoc()) {
        $pending_submissions[] = $pr;
    }
    $pending_approvals_count = count($pending_submissions);
}

// --- FETCH ADMISSION APPLICATIONS STATS ---
$app_stats = $conn->query("
    SELECT 
        COUNT(*) as total_apps,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_apps,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_apps,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_apps
    FROM admission_applications
")->fetch_assoc();
$pending_admissions_count = (int)($app_stats['pending_apps'] ?? 0);
$approved_admissions_count = (int)($app_stats['approved_apps'] ?? 0);
$rejected_admissions_count = (int)($app_stats['rejected_apps'] ?? 0);

// Fetch latest pending applications preview
$latest_pending_apps = [];
$lp_q = $conn->query("
    SELECT * FROM admission_applications 
    WHERE status = 'pending' 
    ORDER BY id DESC LIMIT 5
");
if ($lp_q) {
    while ($lp = $lp_q->fetch_assoc()) {
        $latest_pending_apps[] = $lp;
    }
}

// Public URL for sharing & QR
$dash_protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$dash_host = $_SERVER['HTTP_HOST'];
$dash_base = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
$public_admission_url = $dash_protocol . $dash_host . $dash_base . '/public-admission.php';

$user_name = isset($_SESSION['ADMIN_NAME']) ? htmlspecialchars($_SESSION['ADMIN_NAME']) : 'Admin';
$page_title = "Admin Dashboard | Dnyanashree Girls Hostel";

include 'includes/header.php';
?>

<style>
/* -------------------- Existing CSS -------------------- */
body {
    font-family: 'Segoe UI', sans-serif;
    background: #f1f5f9;
    margin: 0;
    min-height: 100vh;
    -webkit-font-smoothing:antialiased;
    -moz-osx-font-smoothing:grayscale;
}

.main-content { padding-top: 20px; padding-bottom: 20px; }

.welcome-card {
    background: linear-gradient(90deg, #e3f2fd 0%, #fff 100%);
    border-radius: 15px;
    padding: 1.5rem;
    text-align: center;
    box-shadow: 0 8px 20px rgba(0,0,0,0.06);
    margin-bottom: 2rem;
}

.welcome-card h2 { margin: 0; font-size: clamp(1.2rem, 3vw, 1.8rem); line-height: 1.2; }
.welcome-card h2 span { color: #0d6efd; display: inline-block; word-break: break-word; }

.dashboard-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 20px;
}

.card-stats {
    position: relative;
    border-radius: 15px;
    padding: 26px 18px;
    color: #fff;
    text-align: center;
    font-weight: 600;
    cursor: pointer;
    overflow: hidden;
    transition: transform 0.18s ease, box-shadow 0.18s ease;
    min-height: 180px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    box-shadow: 0 6px 18px rgba(0,0,0,0.06);
    -webkit-tap-highlight-color: transparent;
}

.card-stats:active { transform: translateY(1px); }
.card-stats .icon { font-size: 2.2rem; margin-bottom: 12px; transition: transform 0.3s; }
.card-stats:hover .icon { transform: scale(1.12); }
.card-stats h5 { margin: 0; font-size: 1rem; font-weight: 700; }

.card-primary { background: #0d6efd; }
.card-success { background: #198754; }
.card-warning { background: #ffc107; color: #000; }
.card-danger { background: #dc3545; }
.card-info { background: #0dcaf0; color: #000; }
.card-secondary { background: #6c757d; }
.card-purple { background: #6f42c1; }
.card-teal { background: #20c997; }
.card-dark { background: #343a40; color: #fff; }

.card-admission {
    background: linear-gradient(135deg, #1670f9 0%, #0d5ad1 100%);
    box-shadow: 0 8px 22px rgba(22, 112, 249, 0.28);
}
.card-admission:hover {
    background: linear-gradient(135deg, #0f62e0 0%, #084ab8 100%);
    box-shadow: 0 12px 28px rgba(22, 112, 249, 0.4);
    transform: translateY(-4px);
}

.card-link { display: block; color: inherit; text-decoration: none; }
.card-link:hover { text-decoration: none; color: inherit; }

/* Media Queries */
@media (max-width: 991.98px) {
    .welcome-card { padding: 1.25rem; }
    .card-stats { min-height: 155px; padding: 20px; }
    .card-stats .icon { font-size: 2rem; }
}

@media (max-width: 767.98px) {
    .dashboard-cards { grid-template-columns: repeat(2, 1fr); gap: 14px; }
    .main-content { padding-left: 12px !important; padding-right: 12px !important; }
    .welcome-card h2 { font-size: 1.15rem; }
    .card-stats { min-height: 140px; padding: 16px; }
    .card-stats .icon { font-size: 1.8rem; }
}

@media (max-width: 575.98px) {
    .dashboard-cards { grid-template-columns: 1fr; gap: 12px; }
    .welcome-card { padding: 14px; text-align: left; }
    .welcome-card h2 { font-size: 1rem; }
    .card-stats { min-height: 110px; padding: 12px; }
    .card-stats .icon { font-size: 1.6rem; margin-bottom: 8px; }
    .card-stats h5 { font-size: 0.85rem; }
    .welcome-card .d-flex { gap: 1.5rem !important; justify-content: flex-start !important; }
}

@media (prefers-reduced-motion: reduce) {
    .card-stats, .card-stats .icon { transition: none; }
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-md-10 ms-sm-auto px-md-4 main-content">
            
            <div class="welcome-card">
                <h2>Welcome, <span><?php echo $user_name; ?></span>!</h2>
                <div class="d-flex justify-content-center align-items-center gap-4 flex-wrap mt-3">
                    <div>
                        <strong>Role:</strong>
                        <span class="badge bg-primary"><?php echo ucfirst($user_role); ?></span>
                    </div>
                    <div>
                        <strong>Date & Time:</strong>
                        <span id="liveClock">Loading...</span>
                    </div>
                </div>
            </div>
            
            <div class="dashboard-cards">
                
                <?php if (in_array($user_role, ['admin', 'superadmin', 'warden'])): ?>
                <a href="addmition-form.php" class="card-link" id="shortcutNewAdmission">
                    <div class="card-stats card-admission">
                        <div class="icon"><i class="bi bi-person-plus-fill"></i></div>
                        <h5>New Admission</h5>
                    </div>
                </a>

                <a href="#dashQrModal" data-bs-toggle="modal" data-bs-target="#dashQrModal" class="card-link" id="shortcutPublicAdmission">
                    <div class="card-stats" style="background: linear-gradient(135deg, #4f46e5 0%, #06b6d4 100%); box-shadow: 0 8px 22px rgba(79, 70, 229, 0.28);">
                        <div class="icon"><i class="bi bi-qr-code-scan"></i></div>
                        <h5>Public Admission Form</h5>
                        <small class="text-white-50 mt-1">QR Code & Link</small>
                    </div>
                </a>

                <a href="admin-pending-admissions.php" class="card-link" id="shortcutPendingAdmissions">
                    <div class="card-stats" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); box-shadow: 0 8px 22px rgba(245, 158, 11, 0.28);">
                        <div class="icon"><i class="bi bi-person-check-fill"></i></div>
                        <h5>Pending Admissions</h5>
                        <h3 class="mt-2 mb-0 fw-bold"><?= $pending_admissions_count ?></h3>
                        <?php if ($pending_admissions_count > 0): ?>
                            <span class="badge bg-light text-dark mt-2 fw-semibold"><i class="bi bi-exclamation-circle me-1"></i>Review Needed</span>
                        <?php else: ?>
                            <span class="badge bg-light text-dark mt-2">All Cleared</span>
                        <?php endif; ?>
                    </div>
                </a>
                <?php endif; ?>

                <a href="student-management.php" class="card-link">
                    <div class="card-stats card-primary">
                        <div class="icon"><i class="bi bi-people"></i></div>
                        <h5>Students Management</h5>
                    </div>
                </a>

                <a href="rooms-management.php" class="card-link">
                    <div class="card-stats card-success">
                        <div class="icon"><i class="bi bi-door-open"></i></div>
                        <h5>Rooms & Beds Management</h5>
                    </div>
                </a>

                <a href="complaints-dashboard.php" class="card-link">
                    <div class="card-stats card-danger">
                        <div class="icon"><i class="bi bi-exclamation-circle"></i></div>
                        <h5>Students Complaints Management</h5>
                    </div>
                </a>

                <?php if($user_role !== 'warden'): ?>
                <a href="master-management.php" class="card-link">
                    <div class="card-stats card-info">
                        <div class="icon"><i class="bi bi-gear"></i></div>
                        <h5>Master Management (Settings)</h5>
                    </div>
                </a>
                
                <a href="user-management.php" class="card-link">
                    <div class="card-stats card-secondary">
                        <div class="icon"><i class="bi bi-person-plus"></i></div>
                        <h5>User Management</h5>
                    </div>
                </a>

                <a href="staff-management.php" class="card-link">
                    <div class="card-stats card-purple">
                        <div class="icon"><i class="bi bi-people-fill"></i></div>
                        <h5>Staff Management</h5>
                    </div>
                </a>

                <a href="accounts-management.php" class="card-link">
                    <div class="card-stats card-dark">
                        <div class="icon"><i class="bi bi-cash-stack"></i></div>
                        <h5>Accounts Management</h5>
                    </div>
                </a>

                <a href="leave-management.php" class="card-link">
                    <div class="card-stats card-primary">
                        <div class="icon"><i class="bi bi-file-earmark-text"></i></div>
                        <h5>Leave Management</h5>
                    </div>
                </a>
                <?php endif; ?>

                <a href="mess-management.php" class="card-link">
                    <div class="card-stats card-teal">
                        <div class="icon"><i class="bi bi-basket3-fill"></i></div>
                        <h5>Mess Management</h5>
                    </div>
                </a>

                <a href="notifications.php" class="card-link">
                    <div class="card-stats card-success">
                        <div class="icon"><i class="bi bi-bell"></i></div>
                        <h5>Announcements & Notifications</h5>
                    </div>
                </a>

                <a href="notification-settings.php" class="card-link">
                    <div class="card-stats" style="background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);">
                        <div class="icon"><i class="bi bi-chat-left-dots-fill"></i></div>
                        <h5>Email & SMS Settings</h5>
                    </div>
                </a>

                <a href="visitors.php" class="card-link">
                    <div class="card-stats card-warning">
                        <div class="icon"><i class="bi bi-door-closed"></i></div>
                        <h5>Visitors Management</h5>
                    </div>
                </a>

                <a href="#pendingApprovalsSection" class="card-link">
                    <div class="card-stats" style="background: linear-gradient(135deg, #fd7e14 0%, #d9480f 100%);">
                        <div class="icon"><i class="bi bi-clock-history"></i></div>
                        <h5>Pending Fee Approvals</h5>
                        <h3 class="mt-2 mb-0 fw-bold"><?= $pending_approvals_count ?></h3>
                        <?php if ($pending_approvals_count > 0): ?>
                            <span class="badge bg-light text-dark mt-2 fw-semibold"><i class="bi bi-exclamation-circle me-1"></i>Review Needed</span>
                        <?php else: ?>
                            <span class="badge bg-light text-dark mt-2">All Cleared</span>
                        <?php endif; ?>
                    </div>
                </a>

                <a href="leads-report.php" class="card-link">
                    <div class="card-stats card-info">
                        <div class="icon"><i class="bi bi-graph-up-arrow"></i></div>
                        <h5>New Leads Report</h5>
                    </div>
                </a>

            </div>

            <!-- 📝 PENDING STUDENT ADMISSION APPLICATIONS TABLE SECTION -->
            <div class="card shadow-sm border-0 mb-4 mt-4" id="pendingAdmissionsSection">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-0 fw-bold text-dark">
                            <i class="bi bi-person-lines-fill text-primary me-2"></i>Pending Student Admission Applications
                        </h5>
                        <small class="text-muted">Applications submitted via public admission portal awaiting room & bed allocation</small>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="badge bg-warning text-dark fs-6"><?= $pending_admissions_count ?> Pending Review</span>
                        <a href="admin-pending-admissions.php" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-list-check me-1"></i>View All (<?= $app_stats['total_apps'] ?? ($pending_admissions_count + $approved_admissions_count + $rejected_admissions_count) ?>)
                        </a>
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#dashQrModal">
                            <i class="bi bi-qr-code me-1"></i>QR Code & Link
                        </button>
                    </div>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th># Application ID</th>
                                <th>Applicant Name</th>
                                <th>Mobile Number</th>
                                <th>Preferred Joining</th>
                                <th>College</th>
                                <th>Submitted At</th>
                                <th>Status</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($latest_pending_apps)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">
                                        <i class="bi bi-check2-circle text-success fs-3 d-block mb-1"></i>
                                        No pending admission applications at this time. All public applications have been reviewed.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($latest_pending_apps as $lpa): ?>
                                    <tr>
                                        <td><strong class="text-primary"><?= htmlspecialchars($lpa['application_no']) ?></strong></td>
                                        <td>
                                            <strong><?= htmlspecialchars($lpa['full_name']) ?></strong>
                                            <small class="text-muted d-block"><?= htmlspecialchars($lpa['gender']) ?></small>
                                        </td>
                                        <td><?= htmlspecialchars($lpa['contact']) ?></td>
                                        <td><?= formatUIDate($lpa['joining_date']) ?></td>
                                        <td><span class="text-truncate d-inline-block" style="max-width:180px;"><?= htmlspecialchars($lpa['college'] ?: 'Not Provided') ?></span></td>
                                        <td><small class="text-muted"><?= formatUIDatetime($lpa['created_at']) ?></small></td>
                                        <td><span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Pending</span></td>
                                        <td class="text-center">
                                            <a href="admin-pending-admissions.php?tab=pending&search=<?= urlencode($lpa['application_no']) ?>" class="btn btn-sm btn-primary px-3">
                                                <i class="bi bi-pencil-square me-1"></i>Review & Allocate
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 📋 PENDING FEE APPROVALS TABLE SECTION -->
            <div class="card shadow-sm border-0 mb-4 mt-4" id="pendingApprovalsSection">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-0 fw-bold text-dark">
                            <i class="bi bi-shield-check text-warning me-2"></i>Pending Fee Approvals
                        </h5>
                        <small class="text-muted">Review, approve, or reject student fee payment submissions</small>
                    </div>
                    <span class="badge bg-warning text-dark fs-6" id="badgePendingCount"><?= $pending_approvals_count ?> Pending</span>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0" id="approvalsTable">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Student Name</th>
                                <th>Room / Bed</th>
                                <th>Billing Month(s)</th>
                                <th>Amount (₹)</th>
                                <th>Payment Mode</th>
                                <th>UTR / Reference</th>
                                <th>Submission Date</th>
                                <th>Status</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody id="approvalsTbody">
                            <?php if (empty($pending_submissions)): ?>
                                <tr id="noPendingRow">
                                    <td colspan="10" class="text-center py-4 text-muted">
                                        <i class="bi bi-check2-circle text-success fs-3 d-block mb-1"></i>
                                        No pending fee approvals at this time. All submissions have been processed.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $pi = 1; foreach ($pending_submissions as $psub): 
                                    $monthsArr = json_decode($psub['billing_months_json'], true) ?: [];
                                    $monthLabels = [];
                                    if (!empty($monthsArr)) {
                                        $mids = implode(',', array_map('intval', $monthsArr));
                                        $mq = $conn->query("SELECT month_number, cycle_start_date FROM student_fee_schedules WHERE id IN ($mids) ORDER BY MONTH(cycle_start_date) ASC, cycle_start_date ASC");
                                        if ($mq) {
                                            while ($mr = $mq->fetch_assoc()) {
                                                $monthLabels[] = date('F Y', strtotime($mr['cycle_start_date']));
                                            }
                                        }
                                    }
                                    $monthsText = !empty($monthLabels) ? implode(', ', $monthLabels) : (count($monthsArr) . ' Months');
                                    $roomBed = (!empty($psub['room_no']) ? 'Rm ' . htmlspecialchars($psub['room_no']) : '-') . ' / ' . (!empty($psub['bed_no']) ? 'Bed ' . htmlspecialchars($psub['bed_no']) : '-');
                                ?>
                                    <tr id="approvalRow_<?= $psub['id'] ?>">
                                        <td><?= $pi ?></td>
                                        <td>
                                            <strong class="text-dark"><?= htmlspecialchars($psub['student_name'] ?: 'Student #' . $psub['student_id']) ?></strong>
                                            <?php if (!empty($psub['application_no'])): ?>
                                                <small class="d-block text-muted"><?= htmlspecialchars($psub['application_no']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $roomBed ?></td>
                                        <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= htmlspecialchars($monthsText) ?></span></td>
                                        <td class="fw-bold text-success">₹<?= number_format($psub['amount_submitted'], 2) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($psub['payment_mode']) ?></span></td>
                                        <td><small class="fw-semibold text-muted"><?= htmlspecialchars($psub['transaction_reference'] ?: '-') ?></small></td>
                                        <td><?= formatUIDate($psub['payment_date']) ?></td>
                                        <td><span class="badge" style="background:#fd7e14; color:#fff;">Pending Approval</span></td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-info text-white me-1 btn-view-approval" data-id="<?= $psub['id'] ?>" title="View Details & Proof">
                                                <i class="bi bi-eye"></i> View
                                            </button>
                                            <button type="button" class="btn btn-sm btn-success me-1 btn-approve-approval" data-id="<?= $psub['id'] ?>" data-student="<?= htmlspecialchars($psub['student_name'] ?: 'Student', ENT_QUOTES) ?>" data-amount="<?= $psub['amount_submitted'] ?>" data-months="<?= htmlspecialchars($monthsText, ENT_QUOTES) ?>" title="Approve Payment">
                                                <i class="bi bi-check-lg"></i> Approve
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger btn-reject-approval" data-id="<?= $psub['id'] ?>" data-student="<?= htmlspecialchars($psub['student_name'] ?: 'Student', ENT_QUOTES) ?>" data-amount="<?= $psub['amount_submitted'] ?>" data-months="<?= htmlspecialchars($monthsText, ENT_QUOTES) ?>" title="Reject Payment">
                                                <i class="bi bi-x-lg"></i> Reject
                                            </button>
                                        </td>
                                    </tr>
                                <?php $pi++; endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- 🔍 VIEW APPROVAL MODAL -->
<div class="modal fade" id="viewApprovalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-receipt me-2"></i>Fee Payment Submission Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-light">
                <div class="card border-0 shadow-sm rounded-3 mb-3">
                    <div class="card-body p-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="text-muted small fw-semibold">Student Name</label>
                                <div class="fw-bold fs-6 text-dark" id="va_student_name">-</div>
                            </div>
                            <div class="col-md-3">
                                <label class="text-muted small fw-semibold">Application No</label>
                                <div class="fw-semibold text-secondary" id="va_app_no">-</div>
                            </div>
                            <div class="col-md-3">
                                <label class="text-muted small fw-semibold">Room & Bed</label>
                                <div class="fw-semibold text-dark" id="va_room_bed">-</div>
                            </div>
                            <div class="col-md-4">
                                <label class="text-muted small fw-semibold">Amount Submitted</label>
                                <div class="fw-bold fs-5 text-success" id="va_amount">-</div>
                            </div>
                            <div class="col-md-4">
                                <label class="text-muted small fw-semibold">Payment Mode</label>
                                <div class="fw-semibold" id="va_mode">-</div>
                            </div>
                            <div class="col-md-4">
                                <label class="text-muted small fw-semibold">Payment Date</label>
                                <div class="fw-semibold" id="va_date">-</div>
                            </div>
                            <div class="col-md-6">
                                <label class="text-muted small fw-semibold">Transaction Reference / UTR</label>
                                <div class="fw-semibold text-break" id="va_txn_ref">-</div>
                            </div>
                            <div class="col-md-6">
                                <label class="text-muted small fw-semibold">Submitted By</label>
                                <div class="fw-semibold" id="va_submitted_by">-</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Billing Months Breakdown -->
                <div class="card border-0 shadow-sm rounded-3 mb-3">
                    <div class="card-header bg-white py-2 fw-semibold text-dark">
                        <i class="bi bi-calendar-check me-2 text-primary"></i>Billing Months Covered
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Month</th>
                                        <th>Cycle Period</th>
                                        <th>Month Fee (₹)</th>
                                        <th>Current Status</th>
                                    </tr>
                                </thead>
                                <tbody id="va_months_tbody">
                                    <tr><td colspan="4" class="text-center py-2 text-muted">Loading months...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Receipt Proof -->
                <div class="card border-0 shadow-sm rounded-3">
                    <div class="card-header bg-white py-2 fw-semibold text-dark">
                        <i class="bi bi-paperclip me-2 text-primary"></i>Uploaded Payment Proof
                    </div>
                    <div class="card-body p-3 text-center" id="va_proof_container">
                        <p class="text-muted mb-0">No receipt proof uploaded.</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ✅ APPROVE CONFIRMATION MODAL -->
<div class="modal fade" id="approveConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-check-circle me-2"></i>Approve Fee Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="approveForm">
                <input type="hidden" name="action" value="approve_fee_submission">
                <input type="hidden" name="submission_id" id="approve_sub_id">
                <div class="modal-body p-4">
                    <div class="alert alert-success border-success-subtle mb-3">
                        <p class="mb-1">Are you sure you want to approve this fee payment?</p>
                        <h5 class="fw-bold text-success mb-1" id="approve_amount_text">₹0.00</h5>
                        <div class="small" id="approve_details_text">Student: - | Months: -</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Admin Remarks (Optional)</label>
                        <textarea name="admin_remarks" id="approve_remarks" class="form-control" rows="2" placeholder="e.g. Verified with bank statement / cash received"></textarea>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-info-circle me-1"></i>
                        Approving will update the student's 12-month billing schedule to <strong>PAID (Green)</strong> for all covered months, record confirmed revenue, and update dues.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm fw-semibold" id="btnConfirmApprove">
                        <i class="bi bi-check-lg me-1"></i>Confirm & Approve
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ❌ REJECT CONFIRMATION MODAL -->
<div class="modal fade" id="rejectConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-x-circle me-2"></i>Reject Fee Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="rejectForm">
                <input type="hidden" name="action" value="reject_fee_submission">
                <input type="hidden" name="submission_id" id="reject_sub_id">
                <div class="modal-body p-4">
                    <div class="alert alert-danger border-danger-subtle mb-3">
                        <p class="mb-1">You are rejecting fee payment submission for:</p>
                        <strong id="reject_details_text">Student: -</strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-danger">Rejection Reason <span class="text-danger">*</span></label>
                        <textarea name="rejection_reason" id="reject_reason_input" class="form-control" rows="3" required placeholder="State clearly why payment was rejected (e.g. Invalid UTR, transaction not reflected in bank, incorrect amount)..."></textarea>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-info-circle me-1"></i>
                        The covered months in the student's 12-month schedule will remain <strong>REJECTED (Red)</strong> with this reason visible, allowing the student to resubmit.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm fw-semibold" id="btnConfirmReject">
                        <i class="bi bi-x-circle me-1"></i>Confirm Rejection
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 📱 PUBLIC ADMISSION QR CODE MODAL -->
<div class="modal fade" id="dashQrModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, #4f46e5 0%, #3b82f6 100%);">
                <h5 class="modal-title fw-bold"><i class="bi bi-qr-code me-2"></i>Public Admission Portal QR Code & Link</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted small mb-3">Scan this QR code with any mobile camera or share the direct link to open the Public Student Admission Form.</p>
                <div class="p-3 bg-white border rounded-3 d-inline-block shadow-sm mb-3">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?= urlencode($public_admission_url) ?>" alt="Admission QR Code" class="img-fluid" style="width:200px; height:200px;">
                </div>
                <div class="input-group mb-3">
                    <input type="text" class="form-control" id="dashPublicUrlInput" value="<?= htmlspecialchars($public_admission_url) ?>" readonly>
                    <button class="btn btn-outline-primary" type="button" onclick="copyDashPublicUrl()">
                        <i class="bi bi-clipboard me-1"></i>Copy
                    </button>
                </div>
                <div class="d-flex justify-content-center gap-2">
                    <a href="<?= htmlspecialchars($public_admission_url) ?>" target="_blank" class="btn btn-sm btn-primary">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Open Form in New Tab
                    </a>
                    <a href="admin-pending-admissions.php" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-inbox me-1"></i>Manage Applications
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<script>
function copyDashPublicUrl() {
    const input = document.getElementById('dashPublicUrlInput');
    input.select();
    navigator.clipboard.writeText(input.value).then(() => {
        alert('Public Admission URL copied: ' + input.value);
    }).catch(() => {
        prompt('Copy Admission URL:', input.value);
    });
}
function updateClock() {
    const now = new Date();
    const options = {
        year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', second: '2-digit',
        hour12: true,
        timeZone: 'Asia/Kolkata'
    };
    const timeString = now.toLocaleTimeString('en-IN', options)
                          .replace(/(\d{2})\/(\d{2})\/(\d{4})/, '$1-$2-$3')
                          .replace(',', '');
    const clockElement = document.getElementById('liveClock');
    if (clockElement) clockElement.textContent = timeString;
}
updateClock();
setInterval(updateClock, 1000);

// Fee Approval Workflow JS
document.addEventListener('DOMContentLoaded', function() {
    const viewModal = new bootstrap.Modal(document.getElementById('viewApprovalModal'));
    const approveModal = new bootstrap.Modal(document.getElementById('approveConfirmModal'));
    const rejectModal = new bootstrap.Modal(document.getElementById('rejectConfirmModal'));

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function formatMonthYear(dateStr) {
        if (!dateStr) return '';
        let year = '', month = 0;
        if (dateStr.indexOf('-') !== -1) {
            const parts = dateStr.split('-');
            year = parts[0];
            month = parseInt(parts[1], 10);
        } else if (dateStr.indexOf('/') !== -1) {
            const parts = dateStr.split('/');
            month = parseInt(parts[1], 10);
            year = parts[2];
        }
        const monthNames = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];
        if (month >= 1 && month <= 12) {
            return monthNames[month - 1] + ' ' + year;
        }
        return dateStr;
    }

    // View Details Trigger
    document.querySelectorAll('.btn-view-approval').forEach(btn => {
        btn.addEventListener('click', function() {
            const subId = this.dataset.id;
            if (!subId) return;

            document.getElementById('va_months_tbody').innerHTML = '<tr><td colspan="4" class="text-center py-2 text-muted"><span class="spinner-border spinner-border-sm me-1"></span>Loading...</td></tr>';
            document.getElementById('va_proof_container').innerHTML = '<p class="text-muted mb-0"><span class="spinner-border spinner-border-sm me-1"></span>Loading proof...</p>';
            viewModal.show();

            const fd = new FormData();
            fd.append('action', 'get_approval_details');
            fd.append('submission_id', subId);

            fetch('admin-dashboard.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (!res.success) {
                        alert('❌ ' + res.message);
                        viewModal.hide();
                        return;
                    }

                    const sub = res.submission;
                    document.getElementById('va_student_name').textContent = sub.student_name || 'Student #' + sub.student_id;
                    document.getElementById('va_app_no').textContent = sub.application_no || '-';
                    document.getElementById('va_room_bed').textContent = (sub.room_no ? 'Rm ' + sub.room_no : '-') + ' • ' + (sub.bed_no ? 'Bed ' + sub.bed_no : '-');
                    document.getElementById('va_amount').textContent = '₹' + parseFloat(sub.amount_submitted || 0).toLocaleString('en-IN', {minimumFractionDigits: 2});
                    document.getElementById('va_mode').textContent = sub.payment_mode || 'Other';
                    document.getElementById('va_date').textContent = sub.payment_date_fmt || '-';
                    document.getElementById('va_txn_ref').textContent = sub.transaction_reference || 'N/A';
                    document.getElementById('va_submitted_by').textContent = sub.submitted_by || 'Staff';

                    // Months breakdown (always sorted January to December)
                    let mHtml = '';
                    if (res.months && res.months.length > 0) {
                        res.months.sort((a, b) => {
                            const getM = d => {
                                if (!d) return 0;
                                if (d.indexOf('-') !== -1) return parseInt(d.split('-')[1], 10);
                                if (d.indexOf('/') !== -1) return parseInt(d.split('/')[1], 10);
                                return 0;
                            };
                            return getM(a.cycle_start_date) - getM(b.cycle_start_date);
                        });
                        res.months.forEach(m => {
                            const monthTitle = m.month_name_year || formatMonthYear(m.cycle_start_date) || ('Period ' + m.month_number);
                            mHtml += `<tr>
                                <td><strong>${monthTitle}</strong></td>
                                <td>${m.cycle_start_fmt} – ${m.cycle_end_fmt}</td>
                                <td class="fw-bold text-success">₹${parseFloat(m.fee_amount || 0).toFixed(2)}</td>
                                <td><span class="badge bg-warning text-dark">${m.status.toUpperCase()}</span></td>
                            </tr>`;
                        });
                    } else {
                        mHtml = '<tr><td colspan="4" class="text-center py-2 text-muted">No month details available.</td></tr>';
                    }
                    document.getElementById('va_months_tbody').innerHTML = mHtml;

                    // Proof
                    if (sub.proof_path && sub.proof_path.trim() !== '') {
                        const proofUrl = sub.proof_path;
                        const isPdf = proofUrl.toLowerCase().endsWith('.pdf');
                        if (isPdf) {
                            document.getElementById('va_proof_container').innerHTML = `
                                <a href="${escapeHtml(proofUrl)}" target="_blank" class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-file-earmark-pdf fs-4 d-block mb-1"></i>View PDF Receipt Proof
                                </a>
                            `;
                        } else {
                            document.getElementById('va_proof_container').innerHTML = `
                                <a href="${escapeHtml(proofUrl)}" target="_blank" title="Click to view full image">
                                    <img src="${escapeHtml(proofUrl)}" class="img-fluid rounded border shadow-sm" style="max-height:260px;" alt="Receipt Proof">
                                </a>
                                <div class="mt-2"><small class="text-muted"><i class="bi bi-zoom-in me-1"></i>Click image to expand</small></div>
                            `;
                        }
                    } else {
                        document.getElementById('va_proof_container').innerHTML = '<p class="text-muted mb-0">No receipt proof was attached to this submission.</p>';
                    }
                })
                .catch(() => {
                    alert('❌ Failed to fetch submission details.');
                    viewModal.hide();
                });
        });
    });

    // Approve Button Trigger
    document.querySelectorAll('.btn-approve-approval').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('approve_sub_id').value = this.dataset.id;
            document.getElementById('approve_amount_text').textContent = '₹' + parseFloat(this.dataset.amount || 0).toLocaleString('en-IN', {minimumFractionDigits: 2});
            document.getElementById('approve_details_text').textContent = 'Student: ' + (this.dataset.student || 'Student') + ' | Months: ' + (this.dataset.months || '');
            document.getElementById('approve_remarks').value = '';
            approveModal.show();
        });
    });

    // Handle Approve Form Submit
    document.getElementById('approveForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const subId = document.getElementById('approve_sub_id').value;
        const submitBtn = document.getElementById('btnConfirmApprove');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Approving...';

        const fd = new FormData(this);
        fetch('admin-dashboard.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Confirm & Approve';
                if (res.success) {
                    approveModal.hide();
                    removeTableRow(subId);
                    if (res.receipt_url && confirm('✅ ' + res.message + '\n\nWould you like to view/print the official receipt now?')) {
                        window.open(res.receipt_url, '_blank');
                    } else {
                        alert('✅ ' + res.message);
                    }
                } else {
                    alert('❌ ' + res.message);
                }
            })
            .catch(() => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Confirm & Approve';
                alert('Network or server error approving payment.');
            });
    });

    // Reject Button Trigger
    document.querySelectorAll('.btn-reject-approval').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('reject_sub_id').value = this.dataset.id;
            document.getElementById('reject_details_text').textContent = 'Student: ' + (this.dataset.student || 'Student') + ' (₹' + parseFloat(this.dataset.amount || 0).toFixed(2) + ')';
            document.getElementById('reject_reason_input').value = '';
            rejectModal.show();
        });
    });

    // Handle Reject Form Submit
    document.getElementById('rejectForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const subId = document.getElementById('reject_sub_id').value;
        const submitBtn = document.getElementById('btnConfirmReject');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Rejecting...';

        const fd = new FormData(this);
        fetch('admin-dashboard.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-x-circle me-1"></i>Confirm Rejection';
                if (res.success) {
                    alert('✅ ' + res.message);
                    rejectModal.hide();
                    removeTableRow(subId);
                } else {
                    alert('❌ ' + res.message);
                }
            })
            .catch(() => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="bi bi-x-circle me-1"></i>Confirm Rejection';
                alert('Network or server error rejecting payment.');
            });
    });

    function removeTableRow(subId) {
        const row = document.getElementById('approvalRow_' + subId);
        if (row) {
            row.remove();
        }
        const remaining = document.querySelectorAll('#approvalsTbody tr[id^="approvalRow_"]').length;
        const badge = document.getElementById('badgePendingCount');
        if (badge) badge.textContent = remaining + ' Pending';
        if (remaining === 0) {
            const tbody = document.getElementById('approvalsTbody');
            if (tbody) {
                tbody.innerHTML = `
                    <tr id="noPendingRow">
                        <td colspan="10" class="text-center py-4 text-muted">
                            <i class="bi bi-check2-circle text-success fs-3 d-block mb-1"></i>
                            No pending fee approvals at this time. All submissions have been processed.
                        </td>
                    </tr>
                `;
            }
        }
    }
});
</script>
</script>

<?php include 'includes/footer.php'; ?>