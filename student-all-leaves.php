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

$page_title = "All Student Leave Records";
$admin_user_id = (int)$_SESSION['user_id'];

/* --- Fetch All Student Leaves --- */
$sql = "
    SELECT sl.*, s.full_name, s.application_no, s.contact,
           DATE_FORMAT(sl.out_date,'%d/%m/%Y') AS out_date_f,
           TIME_FORMAT(sl.out_time,'%h:%i %p') AS out_time_f,
           DATE_FORMAT(sl.in_date,'%d/%m/%Y') AS in_date_f,
           TIME_FORMAT(sl.in_time,'%h:%i %p') AS in_time_f,
           DATEDIFF(sl.in_date, sl.out_date) AS duration_days,
           u.name AS approved_by_name
    FROM student_leaves sl
    JOIN students s ON s.id = sl.student_id
    LEFT JOIN users u ON u.id = sl.approved_by
    ORDER BY sl.requested_at DESC
";
$result = $conn->query($sql);
$all_leaves = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

include 'includes/header.php';
?>

<style>
/* ====== Responsive + Compact Design ====== */
.main-content {
    max-width: 950px;
    margin: 0 auto;
    padding: 20px 12px;
}
.card {
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
}
.card-body {
    max-height: 80vh;
    overflow-y: auto;
    padding: 15px;
}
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

/* Status Colors */
.status-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 600;
    text-transform: uppercase;
}
.status-pending { background: #fff3cd; color: #856404; }
.status-approved { background: #d4edda; color: #155724; }
.status-rejected { background: #f8d7da; color: #721c24; }

@media (max-width: 768px) {
    .main-content { padding: 15px 10px; }
    .leave-item { padding: 10px 12px; }
    .card-body { max-height: unset; }
}
</style>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
        <h4 class="mb-2"><i class="bi bi-list-ul"></i> All Student Leave Requests</h4>
        <a href="student-approve-leave.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-hourglass-split"></i> View Pending Only
        </a>
    </div>

    <div class="card">
        <div class="card-body">
            <?php if (count($all_leaves) > 0): ?>
                <?php foreach ($all_leaves as $l): ?>
                    <div class="leave-item">
                        <div class="d-flex justify-content-between flex-wrap">
                            <div>
                                <strong><?= htmlspecialchars($l['full_name']) ?></strong>
                                <small>App ID: <?= htmlspecialchars($l['application_no']) ?></small>
                            </div>
                            <div class="text-end">
                                <span class="status-badge status-<?= strtolower($l['status']) ?>">
                                    <?= ucfirst($l['status']) ?>
                                </span>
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

                        <?php if (!empty($l['approved_by_name'])): ?>
                            <p class="mt-1 mb-0">
                                <strong>Processed by:</strong> <?= htmlspecialchars($l['approved_by_name']) ?>
                                <?php if (!empty($l['approved_at'])): ?>
                                    on <?= date('d M Y, h:i A', strtotime($l['approved_at'])) ?>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($l['remarks'])): ?>
                            <p class="mb-0"><strong>Remarks:</strong> <?= htmlspecialchars($l['remarks']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="alert alert-info text-center my-3">
                    <i class="bi bi-clipboard-x"></i> No leave records found.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<?php include 'includes/footer.php'; ?>
