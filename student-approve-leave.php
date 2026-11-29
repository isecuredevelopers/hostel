<?php
session_start();
include 'includes/config.php';

/* --- Access Control Check --- */
$allowed_roles = ['admin', 'superadmin'];
$user_role = strtolower($_SESSION['user_role'] ?? '');

if (!isset($_SESSION['user_id']) || !in_array($user_role, $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$admin_user_id = (int)$_SESSION['user_id'];
$message = '';
$message_type = '';

/* --- Handle Approval / Rejection --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['leave_id'])) {
    $leave_id = (int)$_POST['leave_id'];
    $action = $_POST['action'];
    $remark = trim($_POST['remark'] ?? '');

    if (!in_array($action, ['approve', 'reject'])) {
        $message = "❌ Invalid action specified.";
        $message_type = 'danger';
    } else {
        $new_status = ($action === 'approve') ? 'Approved' : 'Rejected';
        $stmt = $conn->prepare("
            UPDATE student_leaves 
            SET status=?, approved_by=?, approved_at=NOW(), remarks=? 
            WHERE id=? AND status='Pending'
        ");
        if ($stmt) {
            $stmt->bind_param("sisi", $new_status, $admin_user_id, $remark, $leave_id);
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $message = "✅ Leave request #$leave_id successfully ".strtoupper($new_status).".";
                    $message_type = 'success';
                } else {
                    $message = "⚠️ Leave request #$leave_id was not updated (possibly already processed).";
                    $message_type = 'warning';
                }
            } else {
                $message = "❌ Error executing update: " . $stmt->error;
                $message_type = 'danger';
            }
            $stmt->close();
        } else {
            $message = "❌ Database error: " . $conn->error;
            $message_type = 'danger';
        }
    }
}

/* --- Fetch Pending Leaves --- */
$sql = "
    SELECT sl.*, s.full_name, s.application_no, s.contact,
           DATE_FORMAT(sl.out_date,'%d/%m/%Y') AS out_date_f,
           TIME_FORMAT(sl.out_time,'%h:%i %p') AS out_time_f,
           DATE_FORMAT(sl.in_date,'%d/%m/%Y') AS in_date_f,
           TIME_FORMAT(sl.in_time,'%h:%i %p') AS in_time_f,
           DATEDIFF(sl.in_date, sl.out_date) AS duration_days
    FROM student_leaves sl
    JOIN students s ON s.id = sl.student_id
    WHERE sl.status = 'Pending'
    ORDER BY sl.requested_at DESC
";
$result = $conn->query($sql);
$pending_leaves = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

include 'includes/header.php';
?>

<style>
/* ====== Responsive + Compact Design ====== */
.main-content {
    max-width: 900px;
    margin: 0 auto;
    padding: 20px 12px;
}
.card {
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}
.card-body {
    max-height: 75vh;
    overflow-y: auto;
    padding: 15px;
}

/* Leave Item */
.leave-item {
    border: 1px solid #e3e3e3;
    border-radius: 10px;
    background: #fff;
    padding: 12px 14px;
    margin-bottom: 12px;
    transition: 0.2s;
}
.leave-item:hover {
    box-shadow: 0 2px 10px rgba(0,0,0,0.08);
}
.leave-item strong {
    display: block;
    margin-bottom: 3px;
    font-size: 0.95rem;
}
.leave-item small {
    color: #6c757d;
    font-size: 0.8rem;
}

/* Status Styles */
.status-pending { color: #ffc107; font-weight: 600; }
.status-approved { color: #28a745; font-weight: 600; }
.status-rejected { color: #dc3545; font-weight: 600; }

/* Form Elements */
.leave-item .form-select,
.leave-item .form-control {
    font-size: 0.85rem;
    padding: 4px 6px;
    height: auto;
}
.admin-action { margin-top: 6px; }

/* Responsive Layout */
@media (max-width: 768px) {
    .main-content { padding: 15px 10px; }
    .leave-item { padding: 10px 12px; }
    .card-body { max-height: unset; }
}
</style>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
        <h4 class="mb-2"><i class="bi bi-clipboard-check"></i> Pending Student Leave Requests</h4>
        <a href="student-all-leaves.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-list-ul"></i> View All Leaves
        </a>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <?php if (count($pending_leaves) > 0): ?>
                <?php foreach ($pending_leaves as $l): ?>
                    <div class="leave-item">
                        <div class="row">
                            <div class="col-12 col-md-6">
                                <strong><?= htmlspecialchars($l['full_name']) ?></strong>
                                <small>App ID: <?= htmlspecialchars($l['application_no']) ?></small>
                            </div>
                            <div class="col-12 col-md-6 text-md-end">
                                <small>📞 <a href="tel:<?= htmlspecialchars($l['contact']) ?>"><?= htmlspecialchars($l['contact']) ?></a></small>
                            </div>
                        </div>

                        <hr class="my-2">
                        <p class="mb-1"><strong>Reason:</strong> <?= htmlspecialchars($l['reason']) ?></p>
                        <p class="mb-1">
                            <i class="bi bi-box-arrow-up-right"></i> <strong>Out:</strong> <?= $l['out_date_f'] ?> @ <?= $l['out_time_f'] ?>
                            | <i class="bi bi-box-arrow-in-left"></i> <strong>Return:</strong> <?= $l['in_date_f'] ?> @ <?= $l['in_time_f'] ?>
                            | <i class="bi bi-clock"></i> <strong>Duration:</strong> <?= $l['duration_days'] ?> day(s)
                        </p>
                        <small>Requested: <?= $l['requested_at'] ?></small>

                        <form method="post" class="admin-action row g-2 mt-2 align-items-center">
                            <input type="hidden" name="leave_id" value="<?= $l['id'] ?>">
                            <div class="col-4 col-md-3">
                                <select name="action" class="form-select form-select-sm" required>
                                    <option value="approve">Approve</option>
                                    <option value="reject">Reject</option>
                                </select>
                            </div>
                            <div class="col-8 col-md-6">
                                <input type="text" name="remark" class="form-control form-control-sm" placeholder="Admin remarks (optional)">
                            </div>
                            <div class="col-12 col-md-3">
                                <button type="submit" class="btn btn-primary btn-sm w-100">
                                    <i class="bi bi-arrow-right-circle"></i> Process
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="alert alert-info text-center my-3">
                    <i class="bi bi-check-circle me-1"></i> No pending student leave requests.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<?php include 'includes/footer.php'; ?>
