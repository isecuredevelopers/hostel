<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

/* --- Access Control --- */
$allowed_roles = ['admin', 'superadmin', 'warden'];
$user_role = strtolower($_SESSION['user_role'] ?? '');

if (!isset($_SESSION['user_id']) || !in_array($user_role, $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

/* --- Filters --- */
$status = $_GET['status'] ?? '';
$student_name = trim($_GET['student_name'] ?? '');
$raw_from = $_GET['from_date'] ?? '';
$raw_to   = $_GET['to_date'] ?? '';
$from_date = parseUIDateToDB($raw_from);
$to_date   = parseUIDateToDB($raw_to);

$conditions = [];
$params = [];
$types = '';

if ($status && in_array($status, ['Approved', 'Rejected'])) {
    $conditions[] = "sl.status = ?";
    $params[] = $status;
    $types .= 's';
}
if ($student_name) {
    $conditions[] = "s.full_name LIKE ?";
    $params[] = "%$student_name%";
    $types .= 's';
}
if ($from_date && $to_date) {
    $conditions[] = "DATE(sl.requested_at) BETWEEN ? AND ?";
    $params[] = $from_date;
    $params[] = $to_date;
    $types .= 'ss';
}

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

/* --- Fetch Data --- */
$sql = "
    SELECT sl.*, s.full_name, s.application_no, s.contact,
           DATE_FORMAT(sl.out_date,'%d/%m/%Y') AS out_date_f,
           TIME_FORMAT(sl.out_time,'%h:%i %p') AS out_time_f,
           DATE_FORMAT(sl.in_date,'%d/%m/%Y') AS in_date_f,
           TIME_FORMAT(sl.in_time,'%h:%i %p') AS in_time_f,
           DATEDIFF(sl.in_date, sl.out_date) AS duration_days
    FROM student_leaves sl
    JOIN students s ON s.id = sl.student_id
    $where
    ORDER BY sl.requested_at DESC
";

$stmt = $conn->prepare($sql);
if ($stmt && $params) $stmt->bind_param($types, ...$params);
$stmt?->execute();
$result = $stmt?->get_result();
$leaves = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

include 'includes/header.php';
?>

<style>
/* ======== Proper Layout Alignment ======== */
.main-content {
    background: #f8f9fa;
    min-height: 100vh;
    padding: 25px 15px;
}

/* === Filter Box === */
.filter-card {
    background: #fff;
    border-radius: 10px;
    padding: 15px 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    margin-bottom: 18px;
}
.filter-card .form-label {
    font-size: 0.85rem;
    font-weight: 600;
    color: #555;
}
.filter-card .form-control,
.filter-card .form-select {
    font-size: 0.85rem;
    height: 35px;
}

/* === Table Styling === */
.table-responsive {
    border-radius: 10px;
    overflow: hidden;
}
.table {
    font-size: 0.9rem;
    border: 1px solid #e5e5e5;
}
.table th {
    background-color: #f8f9fa;
    vertical-align: middle;
    text-align: center;
    white-space: nowrap;
}
.table td {
    vertical-align: middle;
    text-align: center;
    padding: 8px 10px;
}
.table td.text-start {
    text-align: left;
}

/* === Status Badge === */
.status-badge {
    padding: 3px 8px;
    border-radius: 8px;
    font-size: 0.8rem;
    font-weight: 600;
    display: inline-block;
}
.status-badge.approved { background: #d1e7dd; color: #0f5132; }
.status-badge.rejected { background: #f8d7da; color: #842029; }

/* === Responsive === */
@media (max-width: 768px) {
    .filter-card {
        padding: 12px;
    }
    .table {
        font-size: 0.8rem;
    }
}
</style>

<div class="container-fluid">
    <div class="row">
        <!-- ✅ Keeps page beside sidebar -->
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
                <h4 class="mb-2"><i class="bi bi-bar-chart-line"></i> Student Leave Report</h4>
                <a href="student-approve-leave.php" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-hourglass-split"></i> Pending Leaves
                </a>
            </div>

            <!-- === Filter Form === -->
            <form class="filter-card row g-3 align-items-end" method="get">
                <div class="col-md-3">
                    <label class="form-label">Student Name</label>
                    <input type="text" name="student_name" value="<?= htmlspecialchars($student_name) ?>" class="form-control form-control-sm" placeholder="Search by name...">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="Approved" <?= $status==='Approved'?'selected':'' ?>>Approved</option>
                        <option value="Rejected" <?= $status==='Rejected'?'selected':'' ?>>Rejected</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">From Date (DD/MM/YYYY)</label>
                    <input type="text" name="from_date" value="<?= !empty($raw_from) ? htmlspecialchars($raw_from) : '' ?>" class="form-control form-control-sm flatpickr-date" placeholder="DD/MM/YYYY" autocomplete="off">
                </div>
                <div class="col-md-2">
                    <label class="form-label">To Date (DD/MM/YYYY)</label>
                    <input type="text" name="to_date" value="<?= !empty($raw_to) ? htmlspecialchars($raw_to) : '' ?>" class="form-control form-control-sm flatpickr-date" placeholder="DD/MM/YYYY" autocomplete="off">
                </div>
                <div class="col-md-3 text-end">
                    <button class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Filter</button>
                    <a href="leaves-report.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-circle"></i> Reset</a>
                </div>
            </form>

            <!-- === Report Table === -->
            <div class="card">
                <div class="card-body table-responsive p-0">
                    <?php if (count($leaves) > 0): ?>
                        <table class="table table-bordered table-hover table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Student</th>
                                    <th>Application No</th>
                                    <th>Contact</th>
                                    <th>Out Date & Time</th>
                                    <th>Return Date & Time</th>
                                    <th>Duration</th>
                                    <th>Status</th>
                                    <th>Approved By</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($leaves as $i => $l): ?>
                                    <tr>
                                        <td><?= $i+1 ?></td>
                                        <td class="text-start"><?= htmlspecialchars($l['full_name']) ?></td>
                                        <td><?= htmlspecialchars($l['application_no']) ?></td>
                                        <td><a href="tel:<?= htmlspecialchars($l['contact']) ?>"><?= htmlspecialchars($l['contact']) ?></a></td>
                                        <td><?= $l['out_date_f'] ?> <br><small><?= $l['out_time_f'] ?></small></td>
                                        <td><?= $l['in_date_f'] ?> <br><small><?= $l['in_time_f'] ?></small></td>
                                        <td><?= $l['duration_days'] ?> day(s)</td>
                                        <td>
                                            <span class="status-badge <?= strtolower($l['status']) ?>">
                                                <?= htmlspecialchars($l['status']) ?>
                                            </span>
                                        </td>
                                        <td><?= htmlspecialchars($l['approved_by'] ?? '-') ?></td>
                                        <td class="text-start"><?= htmlspecialchars($l['remarks'] ?? '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="alert alert-info text-center my-3">
                            <i class="bi bi-info-circle"></i> No records found for the selected filters.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<?php include 'includes/footer.php'; ?>
