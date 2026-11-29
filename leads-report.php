<?php
session_start();
include 'includes/config.php';  // mysqli connection

// ---- SECURITY ----
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}
$allowed_roles = ['admin', 'superadmin', 'warden', 'staff'];
$user_role = strtolower($_SESSION['ADMIN_ROLE']);
if (!in_array($user_role, $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Enquiry Report";
include 'includes/header.php';
?>

<!-- DataTables CSS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">

<style>
.badge-message {
    display:inline-block;
    max-width:260px;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}
</style>

<!-- =================== PAGE WRAPPER (Students Page Style) ===================== -->
<div class="content-area">

<div class="card shadow">
    <div class="card-body">

        <!-- Page Heading -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold">Enquiries Report</h2>
        </div>

        <!-- Filters -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <label>Start Date:</label>
                <input type="date" id="start_date" class="form-control"
                    value="<?php echo $_GET['start_date'] ?? ''; ?>">
            </div>

            <div class="col-md-4 mb-3">
                <label>End Date:</label>
                <input type="date" id="end_date" class="form-control"
                    value="<?php echo $_GET['end_date'] ?? ''; ?>">
            </div>

            <div class="col-md-4 d-flex align-items-end mb-3">
                <button class="btn btn-primary me-2" onclick="applyFilter()">Apply</button>
                <button class="btn btn-secondary" onclick="clearFilter()">Clear</button>
            </div>
        </div>

        <!-- Table -->
        <div class="table-responsive">
        <table id="leadsTable" class="table table-striped table-bordered w-100">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Contact</th>
                    <th>Message</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>

<?php
// ---- DATE FILTER ----
$where = " WHERE 1 ";
if (!empty($_GET['start_date'])) {
    $start = $_GET['start_date'] . " 00:00:00";
    $where .= " AND created_at >= '$start' ";
}
if (!empty($_GET['end_date'])) {
    $end = $_GET['end_date'] . " 23:59:59";
    $where .= " AND created_at <= '$end' ";
}

$sql = "SELECT * FROM enquiries $where ORDER BY id DESC";
$run = mysqli_query($conn, $sql);

while ($r = mysqli_fetch_assoc($run)) { ?>
    <tr>
        <td>#<?= $r['id'] ?></td>
        <td><?= htmlspecialchars($r['name']) ?></td>
        <td>
            <div><?= htmlspecialchars($r['email']) ?></div>
            <div class="text-muted small"><?= htmlspecialchars($r['phone']) ?></div>
        </td>
        <td><span class="badge-message"><?= htmlspecialchars($r['message']) ?></span></td>
        <td><?= date("d M Y, h:i A", strtotime($r['created_at'])) ?></td>
    </tr>
<?php } ?>

            </tbody>
        </table>
        </div>

    </div>
</div>

</div>
<!-- =================== END PAGE WRAPPER ===================== -->

<!-- JQuery -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<!-- DataTables JS -->
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<!-- Buttons -->
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>

<script>
$(document).ready(function () {
    $('#leadsTable').DataTable({
        lengthMenu: [10, 25, 50, 100],
        pageLength: 10,
        order: [[0, "desc"]],
        responsive: true,
        scrollX: true,
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-secondary btn-sm' },
            { extend: 'excel', className: 'btn btn-success btn-sm' },
            { extend: 'csv', className: 'btn btn-info btn-sm' },
            { extend: 'pdf', className: 'btn btn-danger btn-sm' },
            { extend: 'print', className: 'btn btn-dark btn-sm' }
        ]
    });
});

function applyFilter() {
    let s = $("#start_date").val();
    let e = $("#end_date").val();

    let url = "?";
    if (s) url += "start_date=" + s + "&";
    if (e) url += "end_date=" + e;

    window.location.href = url;
}

function clearFilter() {
    window.location.href = window.location.pathname;
}
</script>

<!-- =================== PAGE LAYOUT STYLING (Same as Students Page) ===================== -->
<style>
.content-area {
    margin-left: var(--sidebar-current-width, 260px);
    padding: 90px 30px 90px 30px;
    max-width: calc(100% - var(--sidebar-current-width, 260px));
}

html, body {
    height: 100%;
    margin: 0;
    padding-bottom: 70px;
}

@media (max-width: 768px) {
    .content-area {
        margin-left: 0 !important;
        max-width: 100% !important;
        width: 100% !important;
        padding: 80px 16px 110px 16px;
    }
}
</style>

<?php include 'includes/footer.php'; ?>
