<?php
// staff-leave-requests.php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include 'includes/config.php';

// 🔒 Security check
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), array_map('strtolower', $allowed_roles))) {
    header('Location: staff-login.php');
    exit();
}

$page_title = "Staff Leave Requests | Dnyanashree Girls Hostel";
include 'includes/header.php';

$success_message = $error_message = '';

// -----------------------------
// Handle Leave Form Submission
// -----------------------------
if (isset($_POST['submit_leave'])) {
    $staff_id = intval($_POST['staff_id'] ?? 0);
    $leave_type = trim($_POST['leave_type'] ?? '');
    $leave_start_date = trim($_POST['leave_start_date'] ?? '');
    $leave_end_date = trim($_POST['leave_end_date'] ?? '');
    $reason = trim($_POST['reason'] ?? '');

    if ($staff_id <= 0 || $leave_type === '' || $leave_start_date === '' || $leave_end_date === '' || $reason === '') {
        $error_message = '⚠️ Please fill all required fields.';
    } else {
        $stmt = $conn->prepare("INSERT INTO staff_leave (staff_id, leave_start_date, leave_end_date, leave_type, reason, request_date, approval_status) VALUES (?, ?, ?, ?, ?, NOW(), 'Pending')");
        if ($stmt) {
            $stmt->bind_param('issss', $staff_id, $leave_start_date, $leave_end_date, $leave_type, $reason);
            if ($stmt->execute()) {
                $success_message = '✅ Leave application submitted successfully.';
            } else {
                $error_message = '❌ Database error: ' . $stmt->error;
            }
            $stmt->close();
        } else {
            $error_message = '❌ Database prepare error: ' . $conn->error;
        }
    }
}

// -----------------------------
// Handle Approve / Reject
// -----------------------------
if (!empty($_GET['action']) && !empty($_GET['leave_id'])) {
    $action = $_GET['action'];
    $leave_id = intval($_GET['leave_id']);
    if ($leave_id > 0 && in_array($action, ['approve', 'reject'])) {
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        $approved_by = intval($_SESSION['ADMIN_ID'] ?? 0);

        $stmt = $conn->prepare("UPDATE staff_leave SET approval_status = ?, approved_by = ? WHERE leave_id = ?");
        if ($stmt) {
            $stmt->bind_param('sii', $status, $approved_by, $leave_id);
            if ($stmt->execute()) {
                $success_message = "Leave request #{$leave_id} marked as {$status}.";
            } else {
                $error_message = "Database error while updating leave status: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $error_message = "Database prepare error: " . $conn->error;
        }
    } else {
        $error_message = "Invalid action or leave ID.";
    }
}

// -----------------------------
// Fetch Pending Requests
// -----------------------------
$pending_requests = [];
$res = $conn->query("
    SELECT l.*, hs.name AS staff_name, hs.designation
    FROM staff_leave l
    JOIN hostel_staff hs ON hs.id = l.staff_id
    WHERE l.approval_status = 'Pending'
    ORDER BY l.request_date DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $pending_requests[] = $row;
    }
}

// -----------------------------
// Fetch History Requests
// -----------------------------
$history_requests = [];
$res2 = $conn->query("
    SELECT l.*, hs.name AS staff_name, hs.designation
    FROM staff_leave l
    JOIN hostel_staff hs ON hs.id = l.staff_id
    WHERE l.approval_status <> 'Pending'
    ORDER BY l.request_date DESC
");
if ($res2) {
    while ($row = $res2->fetch_assoc()) {
        $history_requests[] = $row;
    }
}

// -----------------------------
// Fetch Active Staff List
// -----------------------------
$staff_list = [];
$res_staff = $conn->query("SELECT id, staff_code, name, designation FROM hostel_staff WHERE status='Active' ORDER BY name ASC");
if ($res_staff) {
    while ($row = $res_staff->fetch_assoc()) {
        $staff_list[] = $row;
    }
}
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h4">Staff Leave Requests <i class="bi bi-calendar-x"></i></h2>
                <button class="btn btn-success" data-bs-toggle="collapse" data-bs-target="#leaveApplyForm">
                    <i class="bi bi-plus-circle"></i> Apply Leave (Admin)
                </button>
            </div>

            <?php if ($success_message): ?>
                <div class="alert alert-success"><?= $success_message ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-danger"><?= $error_message ?></div>
            <?php endif; ?>

            <!-- Apply Leave Form -->
            <div class="collapse mb-4" id="leaveApplyForm">
                <div class="card card-body shadow-sm">
                    <form method="post" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Staff</label>
                            <select name="staff_id" class="form-select" required>
                                <option value="">-- Select Staff --</option>
                                <?php foreach ($staff_list as $st): ?>
                                    <option value="<?= intval($st['id']) ?>"><?= htmlspecialchars($st['name'] . ' (' . $st['staff_code'] . ')') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Leave Type</label>
                            <select name="leave_type" class="form-select" required>
                                <option value="">-- Select Type --</option>
                                <option value="Casual">Casual</option>
                                <option value="Sick">Sick</option>
                                <option value="Paid">Paid</option>
                                <option value="Unpaid">Unpaid</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Reason</label>
                            <input type="text" name="reason" class="form-control" required>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Start Date</label>
                            <input type="date" name="leave_start_date" class="form-control" required>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">End Date</label>
                            <input type="date" name="leave_end_date" class="form-control" required>
                        </div>

                        <div class="col-12">
                            <button type="submit" name="submit_leave" class="btn btn-primary">Submit Leave Request</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Tabs -->
            <ul class="nav nav-tabs mb-3" id="leaveTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending" type="button">Pending (<?= count($pending_requests) ?>)</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button">History (<?= count($history_requests) ?>)</button>
                </li>
            </ul>

            <div class="tab-content">
                <!-- Pending Requests -->
                <div class="tab-pane fade show active" id="pending">
                    <div class="card shadow-sm p-3">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr class="table-light">
                                        <th>Staff</th>
                                        <th>Type</th>
                                        <th>Period</th>
                                        <th>Reason</th>
                                        <th>Requested On</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($pending_requests)): ?>
                                        <?php foreach ($pending_requests as $r): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($r['staff_name']) ?></td>
                                                <td><?= htmlspecialchars($r['leave_type']) ?></td>
                                                <td><?= date('d M Y', strtotime($r['leave_start_date'])) . ' - ' . date('d M Y', strtotime($r['leave_end_date'])) ?></td>
                                                <td><?= htmlspecialchars($r['reason']) ?></td>
                                                <td><?= date('d M Y, H:i', strtotime($r['request_date'])) ?></td>
                                                <td>
                                                    <a href="?action=approve&leave_id=<?= intval($r['leave_id']) ?>" class="btn btn-sm btn-success me-1" onclick="return confirm('Approve this leave request?');"><i class="bi bi-check"></i></a>
                                                    <a href="?action=reject&leave_id=<?= intval($r['leave_id']) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Reject this leave request?');"><i class="bi bi-x"></i></a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="6" class="text-center text-muted">No pending leave requests.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- History -->
                <div class="tab-pane fade" id="history">
                    <div class="card shadow-sm p-3">
                        <div class="table-responsive">
                            <table class="table table-striped align-middle">
                                <thead>
                                    <tr class="table-light">
                                        <th>Staff</th>
                                        <th>Type</th>
                                        <th>Period</th>
                                        <th>Status</th>
                                        <th>Reason</th>
                                        <th>Requested On</th>
                                        <th>Approved By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($history_requests)): ?>
                                        <?php foreach ($history_requests as $h): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($h['staff_name']) ?></td>
                                                <td><?= htmlspecialchars($h['leave_type']) ?></td>
                                                <td><?= date('d M Y', strtotime($h['leave_start_date'])) . ' - ' . date('d M Y', strtotime($h['leave_end_date'])) ?></td>
                                                <td>
                                                    <?php if ($h['approval_status'] === 'Approved'): ?>
                                                        <span class="badge bg-success">Approved</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger">Rejected</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($h['reason']) ?></td>
                                                <td><?= date('d M Y, H:i', strtotime($h['request_date'])) ?></td>
                                                <td><?= intval($h['approved_by']) ?: '-' ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="7" class="text-center text-muted">No history available.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
