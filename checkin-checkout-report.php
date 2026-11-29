<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

// 🛡️ Disable PHP warnings/notices from breaking the HTML
error_reporting(0);
ini_set('display_errors', 0);

// ----------------------------------------------------
// ✅ SECURITY & ROLE CHECK
// ----------------------------------------------------
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$allowed_roles = ['admin', 'superadmin', 'warden', 'staff']; 
$user_role = strtolower($_SESSION['ADMIN_ROLE']);

if (!in_array($user_role, $allowed_roles)) {
    header("Location: admin-dashboard.php");
    exit();
}

$page_title = "Check-In / Check-Out Report | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
.card {
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    padding: 20px;
    margin-bottom: 25px;
    background-color: #fff;
}
.card h4 {
    font-weight: 600;
    margin-bottom: 15px;
}
.table-responsive {
    overflow-x: auto;
}
.dataTables_wrapper .dt-buttons {
    margin-bottom: 10px;
}
@media (max-width: 768px) {
    .dt-buttons {
        display: flex;
        flex-direction: column;
        gap: 6px;
        width: 100%;
    }
    .dt-buttons .btn {
        width: 100%;
    }
}
</style>

<div class="main-content">
 <div class="container-fluid">

    <!-- 🔹 Filter Form -->
    <div class="card shadow-sm">
        <h4>Filter Check-In / Check-Out Records</h4>
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3 col-sm-6 col-12">
                <label>From Date (DD/MM/YYYY)</label>
                <input type="text" name="from_date" class="form-control flatpickr-date" value="<?= htmlspecialchars($_GET['from_date'] ?? '') ?>" placeholder="DD/MM/YYYY" autocomplete="off">
            </div>
            <div class="col-md-3 col-sm-6 col-12">
                <label>To Date (DD/MM/YYYY)</label>
                <input type="text" name="to_date" class="form-control flatpickr-date" value="<?= htmlspecialchars($_GET['to_date'] ?? '') ?>" placeholder="DD/MM/YYYY" autocomplete="off">
            </div>
            <div class="col-md-3 col-6">
                <label>&nbsp;</label>
                <button type="submit" class="btn btn-primary w-100">Filter</button>
            </div>
            <div class="col-md-3 col-6">
                <label>&nbsp;</label>
                <a href="checkin-checkout-report.php" class="btn btn-secondary w-100">Reset</a>
            </div>
        </form>
    </div>

    <!-- 🔹 Table Section -->
    <div class="card shadow-sm">
        <h4>Check-In / Check-Out Records</h4>
        <div class="table-responsive">
            <table class="table table-bordered table-hover w-100" id="report-table">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Student Name</th>
                        <th>Room</th>
                        <th>Bed</th>
                        <th>Action</th>
                        <th>Reason</th>
                        <th>Date (DD/MM/YYYY)</th>
                        <th>Time</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $where = '';
                    $params = [];
                    $types = '';

                    $from_db = parseUIDateToDB($_GET['from_date'] ?? '');
                    $to_db   = parseUIDateToDB($_GET['to_date'] ?? '');

                    if (!empty($from_db) && !empty($to_db)) {
                        $where = "WHERE c.action_date BETWEEN ? AND ?";
                        $params = [$from_db, $to_db];
                        $types = 'ss';
                    }

                    $sql = "SELECT c.*, s.full_name 
                            FROM checkin_checkout c 
                            JOIN students s ON s.id = c.student_id
                            $where
                            ORDER BY c.action_date DESC, c.action_time DESC";

                    if ($where) {
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param($types, ...$params);
                        $stmt->execute();
                        $res = $stmt->get_result();
                        $stmt->close();
                    } else {
                        $res = $conn->query($sql);
                    }

                    $count = 1;
                    if ($res && $res->num_rows > 0) {
                        while ($row = $res->fetch_assoc()) {
                            $color = ($row['action_type'] == 'checkin') ? 'success' : 'danger';
                            echo "<tr>
                                <td>{$count}</td>
                                <td>".htmlspecialchars($row['full_name'])."</td>
                                <td>".htmlspecialchars($row['room_no'])."</td>
                                <td>".htmlspecialchars($row['bed_no'])."</td>
                                <td><span class='badge bg-{$color} text-uppercase'>".htmlspecialchars($row['action_type'])."</span></td>
                                <td>".htmlspecialchars($row['reason'])."</td>
                                <td>".formatUIDate($row['action_date'])."</td>
                                <td>".htmlspecialchars($row['action_time'])."</td>
                                <td>".htmlspecialchars($row['remarks'])."</td>
                            </tr>";
                            $count++;
                        }
                    } else {
                        echo '<tr><td colspan="9" class="text-center text-muted py-3">No records found for the selected date range.</td></tr>';
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>

 </div>
</div>

<!-- ✅ DataTables + Buttons -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.bootstrap5.min.css">

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

<script>
$(window).on('load', function() {
    const $table = $('#report-table');
    const thCount = $table.find('thead th').length;

    // 🧹 Clean malformed rows before DataTable init
    $table.find('tbody tr').each(function() {
        const tdCount = $(this).find('td').length;
        if (tdCount !== thCount) {
            console.warn(`⚠️ Row with ${tdCount} <td> (expected ${thCount}) removed`);
            $(this).remove();
        }
    });

    // ✅ Initialize DataTable safely
    $table.DataTable({
        responsive: true,
        dom: 'lBfrtip',
        buttons: [
            { extend: 'excelHtml5', text: '<i class="bi bi-file-earmark-excel-fill"></i> Excel', className: 'btn btn-success btn-sm' },
            { extend: 'pdfHtml5', text: '<i class="bi bi-file-earmark-pdf-fill"></i> PDF', className: 'btn btn-danger btn-sm', orientation: 'landscape', pageSize: 'A4' },
            { extend: 'print', text: '<i class="bi bi-printer-fill"></i> Print', className: 'btn btn-primary btn-sm' }
        ],
        language: {
            emptyTable: "No records found.",
            zeroRecords: "No matching records found."
        },
        initComplete: function() {
            $('.dt-button').removeClass('dt-button');
        },
        error: function (e, settings, techNote, message) {
            console.warn("DataTables warning suppressed:", message);
        }
    });
});
</script>

<?php include 'includes/footer.php'; ?>
