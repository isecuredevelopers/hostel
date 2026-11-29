<?php
session_start();
include 'includes/config.php';

// ✅ Access Control
if(!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['student','admin','superadmin','warden'])){
    header("Location: login.php");
    exit();
}

$user_role = $_SESSION['user_role'];
$student_id = ($user_role == 'student') ? $_SESSION['user_id'] : null;

// ✅ Handle date filters
$from_date = $_GET['from_date'] ?? '';
$to_date   = $_GET['to_date'] ?? '';

$where = [];
if($user_role == 'student'){
    $where[] = "sc.student_id = $student_id";
}
if($from_date != '') $where[] = "DATE(sc.created_at) >= '$from_date'";
if($to_date != '') $where[] = "DATE(sc.created_at) <= '$to_date'";

$where_sql = (!empty($where)) ? "WHERE " . implode(' AND ', $where) : "";

// ✅ Fetch complaints
$sql = "
    SELECT sc.*, s.full_name 
    FROM student_complaints sc
    LEFT JOIN students s ON sc.student_id = s.id
    $where_sql
    ORDER BY sc.created_at DESC
";
$complaints = $conn->query($sql);
?>

<?php include 'includes/header.php'; ?>

<!-- ✅ DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">

<style>
/* ✅ Responsive Card and Table Styling */
.main-content {
    padding: 20px;
}
h2 {
    font-weight: 600;
    margin-bottom: 20px;
    color: #333;
}
.card {
    border-radius: 12px;
    box-shadow: 0 3px 8px rgba(0,0,0,0.1);
    overflow-x: auto;
}
.card-body {
    padding: 20px;
}
.status-pending { color: #f0ad4e; font-weight: bold; }
.status-accepted { color: #007bff; font-weight: bold; }
.status-rejected { color: #dc3545; font-weight: bold; }
.status-resolved { color: #28a745; font-weight: bold; }

/* ✅ Mobile adjustments */
@media (max-width: 768px) {
    .main-content {
        padding: 10px;
    }
    h2 {
        font-size: 1.3rem;
    }
    .btn {
        width: 100%;
        margin-bottom: 10px;
    }
}
</style>

<div class="main-content">
    <h2>Complaints Report</h2>

    <!-- ✅ Filter Form -->
    <form method="get" class="row g-3 mb-3">
        <div class="col-md-3 col-sm-6">
            <label class="form-label">From Date</label>
            <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from_date) ?>">
        </div>
        <div class="col-md-3 col-sm-6">
            <label class="form-label">To Date</label>
            <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to_date) ?>">
        </div>
        <div class="col-md-3 col-sm-12 align-self-end">
            <button type="submit" class="btn btn-primary w-100 mb-2">Filter</button>
            <a href="complaints-report.php" class="btn btn-secondary w-100">Reset</a>
        </div>
    </form>

    <!-- ✅ Responsive Table -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table id="complaints-table" class="display nowrap table table-striped" style="width:100%">
                    <thead>
                        <tr>
                            <?php if($user_role == 'admin'): ?>
                                <th>Student Name</th>
                            <?php endif; ?>
                            <th>Complaint</th>
                            <th>Status</th>
                            <th>Remark</th>
                            <th>Submitted At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($c = $complaints->fetch_assoc()): ?>
                            <tr>
                                <?php if($user_role == 'admin'): ?>
                                    <td><?= htmlspecialchars($c['full_name']) ?></td>
                                <?php endif; ?>
                                <td><?= htmlspecialchars($c['complaint']) ?></td>
                                <td class="status status-<?= htmlspecialchars($c['status']) ?>">
                                    <?= ucfirst($c['status']) ?>
                                </td>
                                <td><?= htmlspecialchars($c['remark']) ?></td>
                                <td><?= htmlspecialchars($c['created_at']) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ✅ JS Libraries -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

<script>
$(document).ready(function(){
    const isAdmin = <?= ($user_role == 'admin') ? 'true' : 'false' ?>;

    $('#complaints-table').DataTable({
        dom: 'Bfrtip',
        buttons: ['copy', 'excel', 'pdf', 'print'],
        responsive: true,
        scrollX: true,
        order: [[ isAdmin ? 4 : 3, "desc" ]],
        pageLength: 10,
        columnDefs: [
            { targets: "_all", defaultContent: "" } // ✅ Prevent column count mismatch
        ]
    });
});
</script>

<?php include 'includes/footer.php'; ?>
