<?php
session_start();
include 'includes/config.php';

// --- Security Check ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Accounts Summary | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- Filters ---
$filter_from = $_GET['from_date'] ?? date('Y-m-01');
$filter_to = $_GET['to_date'] ?? date('Y-m-t');
$filter_method = $_GET['payment_method'] ?? '';
$filter_name = $_GET['name'] ?? '';

// --- Queries ---
$q_fees = "SELECT f.id AS receipt_id, 'Fees' AS type, s.full_name AS name, f.paid_amount AS amount,
f.payment_method, f.transaction_reference AS txn_ref, f.admin_name, f.description, f.created_at
FROM fees f LEFT JOIN students s ON f.student_id = s.id
WHERE DATE(f.created_at) BETWEEN ? AND ?";

$q_income = "SELECT i.id AS receipt_id, 'Other Income' AS type, i.source AS name, i.amount,
i.payment_method, i.transaction_reference AS txn_ref, i.admin_name, i.description, i.created_at
FROM income i WHERE DATE(i.created_at) BETWEEN ? AND ?";

$q_expense = "SELECT e.id AS receipt_id, 'Expense' AS type, e.category AS name, e.amount,
e.payment_method, e.transaction_reference AS txn_ref, e.admin_name, e.description, e.created_at
FROM expenses e WHERE DATE(e.created_at) BETWEEN ? AND ?";

$q_payroll = "SELECT sp.payroll_id AS receipt_id, 'Staff Payroll' AS type, st.name AS name, sp.net_payable AS amount,
sp.payment_method, '' AS txn_ref, 'System' AS admin_name, CONCAT('Salary for ', sp.pay_month) AS description, sp.payment_date AS created_at
FROM staff_payroll sp LEFT JOIN hostel_staff st ON sp.staff_id = st.id
WHERE DATE(sp.payment_date) BETWEEN ? AND ?";

$sql = "($q_fees) UNION ALL ($q_income) UNION ALL ($q_expense) UNION ALL ($q_payroll) ORDER BY created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ssssssss", $filter_from, $filter_to, $filter_from, $filter_to, $filter_from, $filter_to, $filter_from, $filter_to);
$stmt->execute();
$result = $stmt->get_result();

$transactions = [];
$total_income = 0;
$total_expense = 0;
$total_fees = 0;
$total_payroll = 0;

while ($r = $result->fetch_assoc()) {
    $transactions[] = $r;
    switch($r['type']){
        case 'Fees': $total_fees += $r['amount']; break;
        case 'Other Income': $total_income += $r['amount']; break;
        case 'Expense': $total_expense += $r['amount']; break;
        case 'Staff Payroll': $total_payroll += $r['amount']; break;
    }
}
$net_balance = ($total_fees + $total_income) - ($total_expense + $total_payroll);
?>

<style>
/* ===== MAIN CONTENT & SIDEBAR SAFE ===== */
.main-content {
    max-width: 1150px;
    margin: 0 auto;
    padding: 20px 10px;
}

/* Ensure main content stays right of sidebar on large screens */
@media(min-width: 992px){
    .main-content {
        margin-left: 260px;  /* Adjust according to your sidebar width */
    }
}

/* PAGE HEADER */
.page-header {
    background: #f8f9fa;
    padding: 18px 20px;
    border-radius: 10px;
    margin-bottom: 18px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.05);
}
.page-header h4 { font-weight: 600; color: #0d6efd; }
.page-header p { margin-bottom: 0; }

/* SUMMARY CARDS */
.card-summary {
    margin-bottom: 20px;
}
.card-summary .card-body h4 {
    font-size: 1.5rem;
}

/* Responsive grid for cards */
@media(max-width: 991.98px){
    .card-summary {
        flex: 0 0 48%;
        max-width: 48%;
        margin: 1%;
    }
}
@media(max-width: 575.98px){
    .card-summary {
        flex: 0 0 100%;
        max-width: 100%;
        margin: 5px 0;
    }
}

/* TABLE RESPONSIVENESS */
.table-responsive { overflow-x: auto; }
.table th, .table td { vertical-align: middle !important; font-size: 0.9rem; }

/* FILTER FORM */
@media(max-width: 575.98px){
    .row.g-3 .col-md-3 {
        flex: 0 0 100%;
        max-width: 100%;
    }
    .text-end { text-align: left !important; margin-top: 10px; }
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 main-content">
            <div class="page-header">
                <h4>💰 Accounts Summary</h4>
                <p>Combined summary of Fees, Income, Expenses, and Payroll</p>
            </div>

            <!-- FILTER -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label">From Date</label>
                            <input type="date" name="from_date" value="<?= htmlspecialchars($filter_from) ?>" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">To Date</label>
                            <input type="date" name="to_date" value="<?= htmlspecialchars($filter_to) ?>" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Payment Method</label>
                            <select name="payment_method" class="form-select">
                                <option value="">All</option>
                                <option value="Cash" <?= $filter_method=='Cash'?'selected':'' ?>>Cash</option>
                                <option value="Online" <?= $filter_method=='Online'?'selected':'' ?>>Online/UPI</option>
                                <option value="Bank Transfer" <?= $filter_method=='Bank Transfer'?'selected':'' ?>>Bank Transfer</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" value="<?= htmlspecialchars($filter_name) ?>" class="form-control" placeholder="Student/Staff/Source">
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                            <a href="accounts-summary.php" class="btn btn-secondary btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- SUMMARY CARDS -->
            <div class="row d-flex flex-wrap">
                <?php
                $cards = [
                    ['label'=>'Total Fees','amount'=>$total_fees,'class'=>'text-success'],
                    ['label'=>'Other Income','amount'=>$total_income,'class'=>'text-success'],
                    ['label'=>'Total Expenses','amount'=>$total_expense,'class'=>'text-danger'],
                    ['label'=>'Payroll','amount'=>$total_payroll,'class'=>'text-danger'],
                ];
                foreach ($cards as $c):
                ?>
                <div class="col-md-3 card-summary">
                    <div class="card text-center shadow-sm">
                        <div class="card-body">
                            <h6><?= $c['label'] ?></h6>
                            <h4 class="<?= $c['class'] ?>">₹ <?= number_format($c['amount'],2) ?></h4>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- NET BALANCE -->
            <div class="row mt-3">
                <div class="col-md-12">
                    <div class="card shadow-sm text-center border-primary">
                        <div class="card-body">
                            <h5>Net Balance</h5>
                            <h3 class="<?= $net_balance>=0?'text-success':'text-danger' ?>">₹ <?= number_format($net_balance,2) ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- LEDGER TABLE -->
            <div class="card shadow-sm mt-4">
                <div class="card-body table-responsive">
                    <table id="ledgerTable" class="table table-bordered table-striped align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>#</th>
                                <th>Type</th>
                                <th>Name / Source</th>
                                <th>Amount (₹)</th>
                                <th>Method</th>
                                <th>Txn Ref</th>
                                <th>Admin</th>
                                <th>Description</th>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $i=1;
                        foreach($transactions as $r):
                            if(($filter_method && $r['payment_method'] != $filter_method) ||
                               ($filter_name && stripos($r['name'],$filter_name)===false)) continue;
                            $color = in_array($r['type'], ['Fees','Other Income']) ? 'text-success' : 'text-danger';
                        ?>
                            <tr>
                                <td><?= $i++ ?></td>
                                <td><?= htmlspecialchars($r['type']) ?></td>
                                <td><?= htmlspecialchars($r['name']) ?></td>
                                <td class="<?= $color ?> fw-bold">₹ <?= number_format($r['amount'],2) ?></td>
                                <td><?= htmlspecialchars($r['payment_method']) ?></td>
                                <td><?= htmlspecialchars($r['txn_ref']) ?></td>
                                <td><?= htmlspecialchars($r['admin_name']) ?></td>
                                <td><?= htmlspecialchars($r['description']) ?></td>
                                <td><?= date('d-M-Y h:i A', strtotime($r['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- DATATABLES -->
<link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.bootstrap5.min.css" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js"></script>

<script>
$(document).ready(function(){
    $('#ledgerTable').DataTable({
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-secondary btn-sm' },
            { extend: 'csv', className: 'btn btn-info btn-sm' },
            { extend: 'excel', className: 'btn btn-success btn-sm' },
            { extend: 'pdf', className: 'btn btn-danger btn-sm' },
            { extend: 'print', className: 'btn btn-primary btn-sm' }
        ],
        pageLength: 25,
        order: [[8,"desc"]],
        responsive:true,
        language:{ search:"Search all:" }
    });
});
</script>

<?php include 'includes/footer.php'; ?>
