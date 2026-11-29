<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/functions.php';

// --- SECURITY & ROLE CHECK ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$allowed_roles = ['admin', 'superadmin', 'warden'];
$user_role = strtolower($_SESSION['ADMIN_ROLE']);

if (!in_array($user_role, $allowed_roles)) {
    header("Location: admin-dashboard.php");
    exit();
}

$admin_id = intval($_SESSION['ADMIN_ID'] ?? 1);
$admin_name = $_SESSION['ADMIN_NAME'] ?? 'Administrator';

// ----------------------------------------------------
// AJAX ENDPOINTS
// ----------------------------------------------------
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    // 1. Get Application Details
    if ($_GET['action'] === 'get_app_details') {
        $app_id = intval($_GET['app_id'] ?? 0);
        $stmt = $conn->prepare("SELECT * FROM admission_applications WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $app_id);
        $stmt->execute();
        $app = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$app) {
            echo json_encode(['success' => false, 'message' => 'Application not found.']);
            exit();
        }

        $app['dob_fmt'] = formatUIDate($app['dob']);
        $app['joining_date_fmt'] = formatUIDate($app['joining_date']);
        $app['created_at_fmt'] = formatUIDatetime($app['created_at']);
        $app['approved_at_fmt'] = formatUIDatetime($app['approved_at']);

        echo json_encode(['success' => true, 'app' => $app]);
        exit();
    }

    // 2. Get Room Beds Status (Visual Grid Data)
    if ($_GET['action'] === 'get_room_beds') {
        $room_id = intval($_GET['room_id'] ?? 0);
        $exclude_student_id = intval($_GET['exclude_student_id'] ?? 0);
        $rq = $conn->query("SELECT id, room_no, name, capacity, monthly_fee, status FROM rooms WHERE id = {$room_id} LIMIT 1");
        $rinfo = $rq ? $rq->fetch_assoc() : null;

        if (!$rinfo) {
            echo json_encode(['success' => false, 'message' => 'Room not found.']);
            exit();
        }

        $bed_status = getRoomBedAvailabilityStatus($conn, $room_id, (int)$rinfo['capacity'], $exclude_student_id);
        echo json_encode([
            'success' => true,
            'room' => $rinfo,
            'capacity' => (int)$rinfo['capacity'],
            'monthly_fee' => (float)$rinfo['monthly_fee'],
            'beds' => $bed_status['beds'],
            'available_count' => count($bed_status['available_beds']),
            'occupied_count' => count($bed_status['occupied_beds'])
        ]);
        exit();
    }
}

// ----------------------------------------------------
// POST AJAX ACTIONS: APPROVE / REJECT
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    // Action: Approve Admission
    if ($_POST['action'] === 'approve_admission') {
        $app_id = intval($_POST['app_id'] ?? 0);
        $room_id = intval($_POST['room_id'] ?? 0);
        $bed_no = intval($_POST['bed_no'] ?? 0);
        $admission_date = trim($_POST['admission_date'] ?? date('Y-m-d'));
        $monthly_fee = floatval($_POST['agreed_monthly_fee'] ?? 0);
        $anchor_day = intval($_POST['anchor_day'] ?? 0);
        $remarks = trim($_POST['admin_remarks'] ?? '');

        $error = null;
        $approved = approveAdmissionApplication(
            $conn, $app_id, $room_id, $bed_no, $admission_date,
            $monthly_fee, $anchor_day, $admin_id, $admin_name, $remarks, $error
        );

        if ($approved) {
            echo json_encode([
                'success' => true,
                'message' => 'Admission application approved successfully! Student record, bed allotment, and 12-month billing schedule have been created.'
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => $error ?: 'Approval failed.']);
        }
        exit();
    }

    // Action: Reject Admission
    if ($_POST['action'] === 'reject_admission') {
        $app_id = intval($_POST['app_id'] ?? 0);
        $reason = trim($_POST['rejection_reason'] ?? '');

        if (empty($reason)) {
            echo json_encode(['success' => false, 'message' => 'Please provide a reason for rejecting this application.']);
            exit();
        }

        $error = null;
        $rejected = rejectAdmissionApplication($conn, $app_id, $reason, $admin_id, $admin_name, $error);

        if ($rejected) {
            echo json_encode(['success' => true, 'message' => 'Application has been marked as rejected.']);
        } else {
            echo json_encode(['success' => false, 'message' => $error ?: 'Rejection failed.']);
        }
        exit();
    }
}

// ----------------------------------------------------
// FETCH APPLICATION COUNTERS & LIST
// ----------------------------------------------------
$counts_res = $conn->query("
    SELECT 
        COUNT(*) as total_count,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_count
    FROM admission_applications
")->fetch_assoc();

$total_count = (int)($counts_res['total_count'] ?? 0);
$pending_count = (int)($counts_res['pending_count'] ?? 0);
$approved_count = (int)($counts_res['approved_count'] ?? 0);
$rejected_count = (int)($counts_res['rejected_count'] ?? 0);

// Active Tab Filter
$tab = $_GET['tab'] ?? 'pending';
if (!in_array($tab, ['pending', 'approved', 'rejected', 'all'], true)) {
    $tab = 'pending';
}

$where_clause = "1=1";
if ($tab !== 'all') {
    $where_clause .= " AND status = '" . $conn->real_escape_string($tab) . "'";
}

$search = trim($_GET['search'] ?? '');
if (!empty($search)) {
    $s_esc = $conn->real_escape_string($search);
    $where_clause .= " AND (application_no LIKE '%$s_esc%' OR full_name LIKE '%$s_esc%' OR contact LIKE '%$s_esc%' OR college LIKE '%$s_esc%')";
}

$applications_res = $conn->query("
    SELECT * FROM admission_applications 
    WHERE $where_clause 
    ORDER BY CASE WHEN status = 'pending' THEN 1 WHEN status = 'approved' THEN 2 ELSE 3 END, id DESC
");

// Fetch rooms list for the approval modal
$rooms_list = [];
$rq = $conn->query("SELECT id, room_no, name, floor, capacity, monthly_fee, status FROM rooms ORDER BY floor ASC, room_no ASC");
if ($rq) {
    while ($r = $rq->fetch_assoc()) {
        $rooms_list[] = $r;
    }
}

// Public form absolute URL
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'];
$base_dir = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
$public_admission_url = $protocol . $host . $base_dir . '/public-admission.php';

$page_title = "Admission Applications — Hostel Admin";
include 'includes/header.php';
?>

<style>
.main-wrapper { min-height: 100vh; padding-top: 15px; padding-bottom: 60px; }
.card-header-gradient {
    background: linear-gradient(90deg, #4f46e5 0%, #3b82f6 100%);
    color: #fff;
}
.stat-pill {
    padding: 10px 18px;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    display: flex;
    align-items: center;
    gap: 12px;
    border: 1px solid #e2e8f0;
}
.stat-pill .icon {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
}
.bed-card-btn {
    border: 2px solid;
    border-radius: 10px;
    padding: 10px 8px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s;
    user-select: none;
    min-width: 80px;
}
.bed-card-btn.available {
    background: #e8f5e9;
    border-color: #198754;
    color: #155724;
}
.bed-card-btn.available:hover {
    background: #c8e6c9;
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(25, 135, 84, 0.25);
}
.bed-card-btn.selected {
    background: #0d6efd !important;
    border-color: #0b5ed7 !important;
    color: #fff !important;
    box-shadow: 0 0 0 4px rgba(13, 110, 253, 0.35) !important;
    transform: scale(1.05);
}
.bed-card-btn.selected .badge {
    background: #fff !important;
    color: #0d6efd !important;
}
.bed-card-btn.occupied {
    background: #ffebee;
    border-color: #dc3545;
    color: #721c24;
    cursor: not-allowed;
    opacity: 0.75;
}
.doc-thumb {
    width: 70px;
    height: 70px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    cursor: pointer;
    transition: transform 0.2s;
}
.doc-thumb:hover { transform: scale(1.08); }
</style>

<div class="container-fluid main-wrapper">
    <div class="row">
        <main class="col-md-10 ms-sm-auto px-md-4">

            <!-- PAGE HEADER -->
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
                <div>
                    <h3 class="fw-bold text-dark mb-0">
                        <i class="bi bi-person-check-fill text-primary me-2"></i>Admission Applications & Approval
                    </h3>
                    <small class="text-muted">Review incoming public applications, allocate rooms & beds, and manage admissions.</small>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#qrCodeModal">
                        <i class="bi bi-qr-code-scan me-1"></i> Public QR Code & Link
                    </button>
                    <a href="public-admission.php" target="_blank" class="btn btn-outline-primary">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Open Public Form
                    </a>
                    <a href="addmition-form.php" class="btn btn-success">
                        <i class="bi bi-person-plus-fill me-1"></i> New Direct Admission
                    </a>
                </div>
            </div>

            <!-- STATS ROW -->
            <div class="row g-3 mb-4">
                <div class="col-sm-6 col-lg-3">
                    <a href="admin-pending-admissions.php?tab=pending" class="text-decoration-none">
                        <div class="stat-pill <?= $tab === 'pending' ? 'border-warning shadow-sm' : '' ?>">
                            <div class="icon bg-warning bg-opacity-25 text-warning">
                                <i class="bi bi-hourglass-split"></i>
                            </div>
                            <div>
                                <span class="text-muted small d-block">Pending Review</span>
                                <h4 class="mb-0 fw-bold text-dark"><?= $pending_count ?></h4>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <a href="admin-pending-admissions.php?tab=approved" class="text-decoration-none">
                        <div class="stat-pill <?= $tab === 'approved' ? 'border-success shadow-sm' : '' ?>">
                            <div class="icon bg-success bg-opacity-25 text-success">
                                <i class="bi bi-check-circle-fill"></i>
                            </div>
                            <div>
                                <span class="text-muted small d-block">Approved Admissions</span>
                                <h4 class="mb-0 fw-bold text-dark"><?= $approved_count ?></h4>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <a href="admin-pending-admissions.php?tab=rejected" class="text-decoration-none">
                        <div class="stat-pill <?= $tab === 'rejected' ? 'border-danger shadow-sm' : '' ?>">
                            <div class="icon bg-danger bg-opacity-25 text-danger">
                                <i class="bi bi-x-circle-fill"></i>
                            </div>
                            <div>
                                <span class="text-muted small d-block">Rejected Applications</span>
                                <h4 class="mb-0 fw-bold text-dark"><?= $rejected_count ?></h4>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <a href="admin-pending-admissions.php?tab=all" class="text-decoration-none">
                        <div class="stat-pill <?= $tab === 'all' ? 'border-primary shadow-sm' : '' ?>">
                            <div class="icon bg-primary bg-opacity-25 text-primary">
                                <i class="bi bi-folder2-open"></i>
                            </div>
                            <div>
                                <span class="text-muted small d-block">Total Applications</span>
                                <h4 class="mb-0 fw-bold text-dark"><?= $total_count ?></h4>
                            </div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- MAIN CONTENT CARD -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <!-- TABS -->
                    <ul class="nav nav-pills card-header-pills">
                        <li class="nav-item">
                            <a class="nav-link <?= $tab === 'pending' ? 'active' : '' ?>" href="admin-pending-admissions.php?tab=pending">
                                Pending Review <span class="badge bg-light text-dark ms-1"><?= $pending_count ?></span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $tab === 'approved' ? 'active' : '' ?>" href="admin-pending-admissions.php?tab=approved">
                                Approved <span class="badge bg-light text-dark ms-1"><?= $approved_count ?></span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $tab === 'rejected' ? 'active' : '' ?>" href="admin-pending-admissions.php?tab=rejected">
                                Rejected <span class="badge bg-light text-dark ms-1"><?= $rejected_count ?></span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $tab === 'all' ? 'active' : '' ?>" href="admin-pending-admissions.php?tab=all">
                                All <span class="badge bg-light text-dark ms-1"><?= $total_count ?></span>
                            </a>
                        </li>
                    </ul>

                    <!-- SEARCH FORM -->
                    <form method="GET" class="d-flex gap-2">
                        <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" name="search" placeholder="Search ID, name, mobile..." value="<?= htmlspecialchars($search) ?>">
                            <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
                        </div>
                        <?php if (!empty($search)): ?>
                            <a href="admin-pending-admissions.php?tab=<?= $tab ?>" class="btn btn-sm btn-outline-danger" title="Clear Search">
                                <i class="bi bi-x"></i>
                            </a>
                        <?php endif; ?>
                    </form>
                </div>

                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th># Application ID</th>
                                <th>Applicant Name</th>
                                <th>Contact & WhatsApp</th>
                                <th>College / Course</th>
                                <th>Preferred Joining</th>
                                <th>Submission Date</th>
                                <th>Status</th>
                                <th>Allocated Room / Bed</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($applications_res && $applications_res->num_rows > 0): ?>
                                <?php while ($row = $applications_res->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <strong class="text-primary"><?= htmlspecialchars($row['application_no']) ?></strong>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if (!empty($row['photo']) && file_exists(__DIR__ . '/' . $row['photo'])): ?>
                                                    <img src="<?= htmlspecialchars($row['photo']) ?>" alt="Photo" class="rounded-circle" style="width:36px; height:36px; object-fit:cover;">
                                                <?php else: ?>
                                                    <div class="rounded-circle bg-secondary bg-opacity-25 d-flex align-items-center justify-content-center text-secondary fw-bold" style="width:36px; height:36px;">
                                                        <?= strtoupper(substr($row['full_name'], 0, 1)) ?>
                                                    </div>
                                                <?php endif; ?>
                                                <div>
                                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($row['full_name']) ?></div>
                                                    <small class="text-muted"><?= htmlspecialchars($row['gender']) ?><?= !empty($row['blood_group']) ? ' • ' . htmlspecialchars($row['blood_group']) : '' ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div><i class="bi bi-telephone me-1 text-muted"></i><?= htmlspecialchars($row['contact']) ?></div>
                                            <?php if (!empty($row['whatsapp'])): ?>
                                                <small class="text-success"><i class="bi bi-whatsapp me-1"></i><?= htmlspecialchars($row['whatsapp']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="text-truncate" style="max-width:180px;"><?= htmlspecialchars($row['college'] ?: 'Not Provided') ?></div>
                                            <small class="text-muted"><?= htmlspecialchars($row['field'] ?: '') ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border">
                                                <i class="bi bi-calendar3 me-1"></i><?= formatUIDate($row['joining_date']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small class="text-muted"><?= formatUIDatetime($row['created_at']) ?></small>
                                        </td>
                                        <td>
                                            <?php if ($row['status'] === 'pending'): ?>
                                                <span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Pending</span>
                                            <?php elseif ($row['status'] === 'approved'): ?>
                                                <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Approved</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>Rejected</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($row['status'] === 'approved' && !empty($row['allocated_room_no'])): ?>
                                                <span class="badge bg-primary">Room <?= htmlspecialchars($row['allocated_room_no']) ?> (Bed <?= (int)$row['allocated_bed_no'] ?>)</span>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($row['status'] === 'pending'): ?>
                                                <button type="button" class="btn btn-sm btn-primary px-3" onclick="openReviewModal(<?= (int)$row['id'] ?>)">
                                                    <i class="bi bi-pencil-square me-1"></i>Review & Allocate
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-sm btn-outline-secondary px-3" onclick="openReviewModal(<?= (int)$row['id'] ?>)">
                                                    <i class="bi bi-eye me-1"></i>View Details
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">
                                        <i class="bi bi-inbox fs-2 text-secondary d-block mb-2"></i>
                                        No admission applications found for the selected tab.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- ==================================================== -->
<!-- REVIEW & APPROVAL MODAL -->
<!-- ==================================================== -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header card-header-gradient">
                <h5 class="modal-title fw-bold" id="reviewModalLabel">
                    <i class="bi bi-person-badge-fill me-2"></i>Review Admission Application — <span id="modalAppNo">Loading...</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div id="modalLoading" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <div class="mt-2 text-muted">Loading applicant details...</div>
                </div>

                <div id="modalContent" style="display:none;">
                    <div class="row g-4">
                        <!-- LEFT COLUMN: APPLICANT DETAILS & DOCUMENTS -->
                        <div class="col-lg-6">
                            <div class="card border rounded-3 h-100">
                                <div class="card-header bg-light fw-bold py-2">
                                    <i class="bi bi-file-earmark-person text-primary me-2"></i>Applicant Details & Documents
                                </div>
                                <div class="card-body">
                                    <!-- Photos row -->
                                    <div class="d-flex gap-3 align-items-center mb-3 p-3 bg-light rounded-3">
                                        <div id="photoContainer"></div>
                                        <div>
                                            <h5 class="fw-bold mb-0 text-dark" id="modalStudentName">-</h5>
                                            <div class="text-muted small" id="modalStudentGenderDob">-</div>
                                            <div class="mt-1">
                                                <span class="badge bg-secondary" id="modalBloodGroup">-</span>
                                                <span class="badge bg-light text-dark border" id="modalAadhar">-</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Key contact & info -->
                                    <table class="table table-sm table-borderless small mb-3">
                                        <tr>
                                            <td class="text-muted" style="width:35%;">Mobile:</td>
                                            <td><strong id="modalContact">-</strong></td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">WhatsApp:</td>
                                            <td id="modalWhatsapp">-</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">Email:</td>
                                            <td id="modalEmail">-</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">Address:</td>
                                            <td id="modalAddress">-</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">College & Year:</td>
                                            <td id="modalCollege">-</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">Father:</td>
                                            <td id="modalFather">-</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">Mother:</td>
                                            <td id="modalMother">-</td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">Guardian / Emergency:</td>
                                            <td><strong class="text-danger" id="modalEmergency">-</strong></td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">Preferred Joining:</td>
                                            <td><strong class="text-primary" id="modalJoiningDate">-</strong></td>
                                        </tr>
                                        <tr>
                                            <td class="text-muted">Special Remarks:</td>
                                            <td id="modalRemarks">-</td>
                                        </tr>
                                    </table>

                                    <!-- Uploaded Documents Preview -->
                                    <h6 class="fw-bold text-dark border-bottom pb-1 mb-2">Uploaded Documents</h6>
                                    <div class="d-flex gap-2 flex-wrap" id="documentsRow"></div>
                                </div>
                            </div>
                        </div>

                        <!-- RIGHT COLUMN: ROOM ALLOCATION & APPROVAL FORM -->
                        <div class="col-lg-6">
                            <div class="card border rounded-3 h-100">
                                <div class="card-header bg-light fw-bold py-2 d-flex justify-content-between align-items-center">
                                    <span><i class="bi bi-door-open-fill text-success me-2"></i>Bed Allotment & Financial Configuration</span>
                                    <span class="badge" id="modalStatusBadge">Pending</span>
                                </div>
                                <div class="card-body">
                                    <!-- If already processed -->
                                    <div id="alreadyProcessedNotice" class="alert alert-info" style="display:none;"></div>

                                    <form id="approvalForm">
                                        <input type="hidden" name="action" value="approve_admission">
                                        <input type="hidden" name="app_id" id="formAppId">
                                        <input type="hidden" name="bed_no" id="formBedNo">

                                        <!-- ROOM SELECTION -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Select Room <span class="text-danger">*</span></label>
                                            <select class="form-select" id="formRoomSelect" name="room_id" required onchange="loadRoomBeds(this.value)">
                                                <option value="">-- Choose Room --</option>
                                                <?php foreach ($rooms_list as $r): ?>
                                                    <option value="<?= $r['id'] ?>" data-capacity="<?= $r['capacity'] ?>" data-fee="<?= $r['monthly_fee'] ?>" data-roomno="<?= htmlspecialchars($r['room_no']) ?>">
                                                        Room <?= htmlspecialchars($r['room_no']) ?> (<?= htmlspecialchars($r['name']) ?>) • Floor <?= $r['floor'] ?> • ₹<?= number_format($r['monthly_fee'], 2) ?>/mo
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <!-- INTERACTIVE BED AVAILABILITY GRID (GREEN = AVAILABLE, RED = BOOKED) -->
                                        <div class="mb-3">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <label class="form-label fw-bold mb-0">Select Bed <span class="text-danger">*</span></label>
                                                <div class="small">
                                                    <span class="badge bg-success me-1">&nbsp;</span> Available (Green)
                                                    <span class="badge bg-danger ms-2 me-1">&nbsp;</span> Occupied (Red)
                                                </div>
                                            </div>
                                            
                                            <div id="bedGridLoading" class="text-muted small py-2" style="display:none;">
                                                <div class="spinner-border spinner-border-sm text-primary me-1"></div> Fetching bed availability...
                                            </div>

                                            <div class="d-flex gap-2 flex-wrap p-2 border rounded-3 bg-light" id="bedsGridContainer" style="min-height: 80px;">
                                                <span class="text-muted small m-auto">Select a room above to view and choose available beds.</span>
                                            </div>
                                            <div class="form-text small" id="selectedBedText">No bed selected yet.</div>
                                        </div>

                                        <!-- ADMISSION DATE & RENT -->
                                        <div class="row g-2 mb-3">
                                            <div class="col-sm-6">
                                                <label class="form-label fw-bold">Admission Date <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control datepicker" id="formAdmissionDate" name="admission_date" required placeholder="DD/MM/YYYY">
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label fw-bold">Agreed Monthly Rent (₹) <span class="text-danger">*</span></label>
                                                <input type="number" step="0.01" min="0" class="form-control" id="formMonthlyFee" name="agreed_monthly_fee" required>
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label fw-bold">Billing Anchor Day</label>
                                                <input type="number" min="1" max="28" class="form-control" id="formAnchorDay" name="anchor_day" placeholder="1-28">
                                                <div class="form-text small">Day of each month fee cycle begins.</div>
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label fw-bold">Admin Remarks</label>
                                                <input type="text" class="form-control" id="formAdminRemarks" name="admin_remarks" placeholder="Optional notes">
                                            </div>
                                        </div>

                                        <!-- APPROVE & REJECT BUTTONS -->
                                        <div class="d-flex gap-2 justify-content-end pt-3 border-top" id="actionButtonsRow">
                                            <button type="button" class="btn btn-outline-danger" onclick="openRejectPrompt()">
                                                <i class="bi bi-x-circle me-1"></i>Reject Application
                                            </button>
                                            <button type="submit" class="btn btn-success" id="btnApproveSubmit">
                                                <i class="bi bi-check-circle-fill me-1"></i>Approve & Allocate Bed
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ==================================================== -->
<!-- REJECTION REASON MODAL -->
<!-- ==================================================== -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-octagon me-2"></i>Reject Admission Application</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="rejectionForm">
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="reject_admission">
                    <input type="hidden" name="app_id" id="rejectAppId">
                    <p class="text-muted">Please provide a specific reason for rejecting this admission application. This reason will be recorded in the audit log.</p>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Rejection Reason <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="rejection_reason" id="rejectionReason" rows="3" required placeholder="e.g. Incomplete documentation, no available bed for preferred category, requested room not suitable"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger" id="btnConfirmReject">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ==================================================== -->
<!-- QR CODE & PUBLIC FORM LINK MODAL -->
<!-- ==================================================== -->
<div class="modal fade" id="qrCodeModal" tabindex="-1" aria-labelledby="qrCodeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header card-header-gradient">
                <h5 class="modal-title fw-bold" id="qrCodeModalLabel"><i class="bi bi-qr-code me-2"></i>Public Admission Portal Link & QR Code</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted small mb-3">Share this QR code or link with prospective students and parents. They can submit complete admission details without requiring login.</p>

                <!-- QR CODE IMAGE -->
                <div class="p-3 bg-white border rounded-3 d-inline-block shadow-sm mb-3">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?= urlencode($public_admission_url) ?>" alt="Admission QR Code" class="img-fluid" style="width:200px; height:200px;">
                </div>
                <div class="small fw-semibold text-dark mb-3">Scan to open Public Admission Form</div>

                <!-- DIRECT LINK & COPY -->
                <div class="input-group mb-3">
                    <input type="text" class="form-control" id="publicUrlInput" value="<?= htmlspecialchars($public_admission_url) ?>" readonly>
                    <button class="btn btn-outline-primary" type="button" onclick="copyPublicUrl()">
                        <i class="bi bi-clipboard me-1"></i>Copy
                    </button>
                </div>

                <div class="d-flex justify-content-center gap-2">
                    <a href="<?= htmlspecialchars($public_admission_url) ?>" target="_blank" class="btn btn-sm btn-primary">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Open Form in New Tab
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                        <i class="bi bi-printer me-1"></i>Print QR Code
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function copyPublicUrl() {
    const input = document.getElementById('publicUrlInput');
    input.select();
    navigator.clipboard.writeText(input.value).then(() => {
        alert('Public Admission URL copied to clipboard: ' + input.value);
    }).catch(() => {
        prompt('Copy Admission URL:', input.value);
    });
}

let currentApp = null;
let reviewModalObj = null;
let rejectModalObj = null;

document.addEventListener('DOMContentLoaded', () => {
    reviewModalObj = new bootstrap.Modal(document.getElementById('reviewModal'));
    rejectModalObj = new bootstrap.Modal(document.getElementById('rejectModal'));
});

function openReviewModal(appId) {
    document.getElementById('modalLoading').style.display = 'block';
    document.getElementById('modalContent').style.display = 'none';
    document.getElementById('formBedNo').value = '';
    document.getElementById('selectedBedText').innerText = 'No bed selected yet.';
    document.getElementById('bedsGridContainer').innerHTML = '<span class="text-muted small m-auto">Select a room above to view available beds.</span>';
    reviewModalObj.show();

    fetch('admin-pending-admissions.php?action=get_app_details&app_id=' + appId)
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                alert(res.message);
                reviewModalObj.hide();
                return;
            }
            currentApp = res.app;
            populateModal(currentApp);
            document.getElementById('modalLoading').style.display = 'none';
            document.getElementById('modalContent').style.display = 'block';
        })
        .catch(err => {
            alert('Failed to load application details: ' + err);
            reviewModalObj.hide();
        });
}

function populateModal(app) {
    document.getElementById('modalAppNo').innerText = app.application_no;
    document.getElementById('modalStudentName').innerText = app.full_name;
    document.getElementById('modalStudentGenderDob').innerText = app.gender + ' • DOB: ' + (app.dob_fmt || 'Not Provided');
    document.getElementById('modalBloodGroup').innerText = 'Blood: ' + (app.blood_group || 'N/A');
    document.getElementById('modalAadhar').innerText = 'Aadhar: ' + (app.aadhar || 'N/A');

    document.getElementById('modalContact').innerText = app.contact;
    document.getElementById('modalWhatsapp').innerText = app.whatsapp || 'Same';
    document.getElementById('modalEmail').innerText = app.email || 'Not Provided';
    document.getElementById('modalAddress').innerText = app.address || 'Not Provided';
    document.getElementById('modalCollege').innerText = (app.college || '-') + ' (' + (app.field || '-') + ' • ' + (app.years || '-') + ')';
    document.getElementById('modalFather').innerText = (app.father_name || '-') + ' (Mob: ' + (app.father_mobile || '-') + ')';
    document.getElementById('modalMother').innerText = (app.mother_name || '-') + ' (Mob: ' + (app.mother_mobile || '-') + ')';
    document.getElementById('modalEmergency').innerText = app.emergency_mobile || 'Not Provided';
    document.getElementById('modalJoiningDate').innerText = app.joining_date_fmt || '-';
    document.getElementById('modalRemarks').innerText = app.admin_remarks || 'None';

    // Photos
    const photoBox = document.getElementById('photoContainer');
    if (app.photo) {
        photoBox.innerHTML = `<img src="${app.photo}" class="doc-thumb rounded-circle" style="width:70px;height:70px;" onclick="window.open('${app.photo}', '_blank')">`;
    } else {
        photoBox.innerHTML = `<div class="rounded-circle bg-primary bg-opacity-10 text-primary fw-bold d-flex align-items-center justify-content-center" style="width:70px;height:70px;font-size:1.5rem;">${app.full_name.charAt(0).toUpperCase()}</div>`;
    }

    // Documents
    const docsRow = document.getElementById('documentsRow');
    docsRow.innerHTML = '';
    const docs = [
        { label: 'Signature', path: app.signature },
        { label: 'Guardian Photo', path: app.guardian_photo },
        { label: 'Aadhar Front', path: app.aadhar_front },
        { label: 'Aadhar Back', path: app.aadhar_back }
    ];
    docs.forEach(d => {
        if (d.path) {
            const isPdf = d.path.toLowerCase().endsWith('.pdf');
            if (isPdf) {
                docsRow.innerHTML += `<a href="${d.path}" target="_blank" class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1"><i class="bi bi-file-earmark-pdf text-danger"></i>${d.label} (PDF)</a>`;
            } else {
                docsRow.innerHTML += `<div class="text-center"><img src="${d.path}" class="doc-thumb" onclick="window.open('${d.path}', '_blank')"><div style="font-size:0.7rem;" class="text-muted mt-1">${d.label}</div></div>`;
            }
        }
    });

    // Right Column Form
    document.getElementById('formAppId').value = app.id;
    document.getElementById('rejectAppId').value = app.id;
    document.getElementById('formAdmissionDate').value = app.joining_date_fmt || '';

    // Calculate Anchor Day from Joining Date
    if (app.joining_date) {
        const parts = app.joining_date.split('-');
        if (parts.length === 3) {
            document.getElementById('formAnchorDay').value = parseInt(parts[2], 10);
        }
    }

    // Status Badge and controls visibility
    const badge = document.getElementById('modalStatusBadge');
    const notice = document.getElementById('alreadyProcessedNotice');
    const form = document.getElementById('approvalForm');
    const actionRow = document.getElementById('actionButtonsRow');

    if (app.status === 'pending') {
        badge.className = 'badge bg-warning text-dark';
        badge.innerText = 'Pending Review';
        notice.style.display = 'none';
        actionRow.style.display = 'flex';
        document.getElementById('formRoomSelect').disabled = false;
        document.getElementById('formMonthlyFee').disabled = false;
        document.getElementById('formAdmissionDate').disabled = false;
        document.getElementById('formAnchorDay').disabled = false;
    } else if (app.status === 'approved') {
        badge.className = 'badge bg-success';
        badge.innerText = 'Approved';
        notice.className = 'alert alert-success';
        notice.style.display = 'block';
        notice.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i> Already approved on ${app.approved_at_fmt || ''} by ${app.approved_by_name || 'Admin'}. Allocated Room: <strong>${app.allocated_room_no}</strong>, Bed: <strong>${app.allocated_bed_no}</strong>.`;
        actionRow.style.display = 'none';
        document.getElementById('formRoomSelect').disabled = true;
        document.getElementById('formMonthlyFee').disabled = true;
        document.getElementById('formAdmissionDate').disabled = true;
        document.getElementById('formAnchorDay').disabled = true;
    } else {
        badge.className = 'badge bg-danger';
        badge.innerText = 'Rejected';
        notice.className = 'alert alert-danger';
        notice.style.display = 'block';
        notice.innerHTML = `<i class="bi bi-x-circle-fill me-1"></i> Application was rejected on ${app.approved_at_fmt || ''}. Reason: <em>${app.rejection_reason || 'Not specified'}</em>`;
        actionRow.style.display = 'none';
        document.getElementById('formRoomSelect').disabled = true;
        document.getElementById('formMonthlyFee').disabled = true;
        document.getElementById('formAdmissionDate').disabled = true;
        document.getElementById('formAnchorDay').disabled = true;
    }
}

function loadRoomBeds(roomId) {
    const container = document.getElementById('bedsGridContainer');
    const loader = document.getElementById('bedGridLoading');
    const feeInput = document.getElementById('formMonthlyFee');
    const bedNoInput = document.getElementById('formBedNo');
    const bedText = document.getElementById('selectedBedText');

    bedNoInput.value = '';
    bedText.innerText = 'No bed selected yet.';

    if (!roomId) {
        container.innerHTML = '<span class="text-muted small m-auto">Select a room above to view available beds.</span>';
        return;
    }

    loader.style.display = 'block';
    container.innerHTML = '';

    fetch('admin-pending-admissions.php?action=get_room_beds&room_id=' + roomId)
        .then(r => r.json())
        .then(res => {
            loader.style.display = 'none';
            if (!res.success) {
                container.innerHTML = `<span class="text-danger small">${res.message}</span>`;
                return;
            }

            // Pre-fill standard monthly fee if empty or defaults
            if (feeInput && (!feeInput.dataset.manual || parseFloat(feeInput.value || 0) <= 0)) {
                feeInput.value = res.monthly_fee.toFixed(2);
            }

            container.innerHTML = '';
            res.beds.forEach(b => {
                const btn = document.createElement('div');
                btn.className = 'bed-card-btn ' + (b.is_available ? 'available' : 'occupied');
                btn.id = 'bedBtn_' + b.bed_no;

                let badgeHtml = b.is_available 
                    ? '<span class="badge bg-success" style="font-size:0.65rem;">Available</span>'
                    : '<span class="badge bg-danger" style="font-size:0.65rem;">Occupied</span>';

                const bedFee = parseFloat(b.effective_monthly_fee || res.monthly_fee || 0);
                btn.innerHTML = `
                    <div style="font-size:1.1rem;"><i class="bi ${b.is_available ? 'bi-check-circle-fill' : 'bi-lock-fill'}"></i></div>
                    <strong style="font-size:0.85rem;">${b.label}</strong>
                    <div>${badgeHtml}</div>
                    <div class="mt-1 small fw-bold">₹${bedFee.toFixed(0)}/mo</div>
                `;

                if (b.is_available) {
                    btn.onclick = () => selectBed(b.bed_no, b.label, bedFee);
                } else {
                    btn.title = 'Bed is already occupied / reserved';
                }

                container.appendChild(btn);
            });
        })
        .catch(err => {
            loader.style.display = 'none';
            container.innerHTML = `<span class="text-danger small">Error loading beds: ${err}</span>`;
        });
}

function selectBed(bedNo, label, fee) {
    document.querySelectorAll('.bed-card-btn').forEach(el => el.classList.remove('selected'));
    const target = document.getElementById('bedBtn_' + bedNo);
    if (target) target.classList.add('selected');

    document.getElementById('formBedNo').value = bedNo;
    document.getElementById('selectedBedText').innerHTML = `<strong class="text-success"><i class="bi bi-check2-circle me-1"></i>Selected: ${label} (₹${parseFloat(fee || 0).toFixed(2)}/mo)</strong>`;
    if (fee && parseFloat(fee) > 0) {
        const feeInput = document.getElementById('formAgreedFee');
        if (feeInput) feeInput.value = parseFloat(fee).toFixed(2);
    }
}

// Approval Submit
document.getElementById('approvalForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const bedNo = document.getElementById('formBedNo').value;
    if (!bedNo || parseInt(bedNo, 10) <= 0) {
        alert('Please click on an available GREEN bed card to select a bed before approving.');
        return;
    }

    if (!confirm('Are you sure you want to approve this application and allocate Bed ' + bedNo + '? This will create the student record and generate the 12-month billing schedule.')) {
        return;
    }

    const btn = document.getElementById('btnApproveSubmit');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Approving...';

    const formData = new FormData(this);

    fetch('admin-pending-admissions.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Approve & Allocate Bed';
        if (res.success) {
            alert(res.message);
            reviewModalObj.hide();
            window.location.reload();
        } else {
            alert('Error: ' + res.message);
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Approve & Allocate Bed';
        alert('Request failed: ' + err);
    });
});

function openRejectPrompt() {
    reviewModalObj.hide();
    document.getElementById('rejectionReason').value = '';
    rejectModalObj.show();
}

// Rejection Submit
document.getElementById('rejectionForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const reason = document.getElementById('rejectionReason').value.trim();
    if (!reason) {
        alert('Please enter a rejection reason.');
        return;
    }

    const btn = document.getElementById('btnConfirmReject');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Rejecting...';

    const formData = new FormData(this);

    fetch('admin-pending-admissions.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML = 'Confirm Rejection';
        if (res.success) {
            alert(res.message);
            rejectModalObj.hide();
            window.location.reload();
        } else {
            alert('Error: ' + res.message);
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = 'Confirm Rejection';
        alert('Request failed: ' + err);
    });
});
</script>

<?php include 'includes/footer.php'; ?>
