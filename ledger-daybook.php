<?php
session_start();
include 'includes/config.php';

// --- ROLE VALIDATION ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Ledger Daybook | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- FILTER ---
$current_date = date('Y-m-d');
$filter_date = $_GET['date'] ?? $current_date;
$filter_date_sql = $conn->real_escape_string($filter_date);

// --- QUERIES ---
$q_fees = "
SELECT 
    f.id AS ref_id,
    'Fees' AS entry_type,
    s.full_name AS name,
    f.paid_amount AS amount,
    f.payment_method,
    f.transaction_reference,
    f.admin_name,
    f.description,
    f.created_at
FROM fees f
LEFT JOIN students s ON f.student_id = s.id
WHERE DATE(f.created_at)='$filter_date_sql'
";

$q_income = "
SELECT 
    i.id AS ref_id,
    'Other Income' AS entry_type,
    i.source AS name,
    i.amount,
    i.payment_method,
    i.transaction_reference,
    i.admin_name,
    i.description,
    i.created_at
FROM income i
WHERE DATE(i.created_at)='$filter_date_sql'
";

$q_expenses = "
SELECT 
    e.id AS ref_id,
    'Expense' AS entry_type,
    e.category AS name,
    e.amount,
    e.payment_method,
    e.transaction_reference,
    e.admin_name,
    e.description,
    e.created_at
FROM expenses e
WHERE DATE(e.created_at)='$filter_date_sql'
";

$q_payroll = "
SELECT 
    sp.payroll_id AS ref_id,
    'Staff Payroll' AS entry_type,
    st.name AS name,
    sp.net_payable AS amount,
    sp.payment_method,
    '' AS transaction_reference,
    'System' AS admin_name,
    CONCAT('Salary for ', sp.pay_month) AS description,
    sp.payment_date AS created_at
FROM staff_payroll sp
LEFT JOIN hostel_staff st ON sp.staff_id = st.id
WHERE DATE(sp.payment_date)='$filter_date_sql'
";

// --- COMBINE ALL ENTRIES ---
$sql = "($q_fees) UNION ALL ($q_income) UNION ALL ($q_expenses) UNION ALL ($q_payroll) ORDER BY created_at DESC";
$result = $conn->query($sql);

// --- PREPARE DATA ---
$rows = [];
$tally = [
    'cash'=>0,'upi'=>0,'online'=>0,'account'=>0,'card'=>0,'other'=>0,
    'income_total'=>0,'expense_total'=>0
];

if($result && $result->num_rows>0){
    while($r=$result->fetch_assoc()){
        $rows[] = $r;
        $method = strtolower($r['payment_method']);
        $amt = (float)$r['amount'];
        $is_expense = in_array(strtolower($r['entry_type']), ['expense','staff payroll']);
        
        if(strpos($method,'cash')!==false) $key='cash';
        elseif(strpos($method,'upi')!==false) $key='upi';
        elseif(strpos($method,'online')!==false) $key='online';
        elseif(strpos($method,'account')!==false || strpos($method,'transfer')!==false) $key='account';
        elseif(strpos($method,'card')!==false) $key='card';
        else $key='other';
        
        if($is_expense){
            $tally[$key]-=$amt;
            $tally['expense_total']+=$amt;
        } else {
            $tally[$key]+=$amt;
            $tally['income_total']+=$amt;
        }
    }
}
?>

<style>
.page-header {
    background: #f8f9fa;
    padding: 18px 20px;
    border-radius: 10px;
    margin-bottom: 18px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.05);
}
.page-header h4 {
    font-weight: 600;
    color: #0d6efd;
}
.table th, .table td {
    vertical-align: middle !important;
    white-space: nowrap;
}
.account-tally {
    margin-top: 30px;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    padding: 20px;
}
.account-tally h5 {
    font-weight: 600;
    color: #198754;
    margin-bottom: 15px;
}
.account-tally th, .account-tally td {
    border: 1px solid #ddd;
    padding: 8px 10px;
    text-align: center;
}
.account-tally th {
    background: #198754;
    color: white;
}
tfoot td {
    font-weight: 700;
    background: #f8f9fa;
}

/* ====== MOBILE + TABLET RESPONSIVENESS ====== */
@media (max-width: 991px) {
    .main-content {
        padding: 10px !important;
    }
    .page-header {
        text-align: center;
        padding: 15px;
    }
    .page-header h4 {
        font-size: 1.2rem;
    }
    .card-body form .col-md-4 {
        width: 100%;
    }
    .card-body form .btn {
        width: 100%;
        margin-bottom: 10px;
    }
    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    #ledgerTable {
        font-size: 13px;
        min-width: 900px;
    }
    .dataTables_wrapper .dt-buttons {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 6px;
        margin-bottom: 10px;
    }
    .account-tally table {
        font-size: 14px;
    }
}
</style>

<div class="container-fluid px-2 px-md-4">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">
            <div class="page-header">
                <h4>📘 Ledger Daybook</h4>
                <p>Daily combined summary of all income and expense transactions.</p>
            </div>

            <!-- FILTER -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label">Select Date</label>
                            <input type="date" name="date" value="<?= htmlspecialchars($filter_date) ?>" class="form-control">
                        </div>
                        <div class="col-md-4 d-flex flex-wrap gap-2">
                            <button class="btn btn-primary">View Report</button>
                            <a href="ledger-daybook.php" class="btn btn-secondary">Today</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- LEDGER TABLE -->
            <div class="card shadow-sm">
                <div class="card-body table-responsive">
                    <table id="ledgerTable" class="table table-bordered table-striped align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>#</th>
                                <th>Entry Type</th>
                                <th>Name / Source</th>
                                <th>Amount (₹)</th>
                                <th>Method</th>
                                <th>Txn Ref</th>
                                <th>Admin / Staff</th>
                                <th>Description</th>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if(!empty($rows)){
                                $i=1;
                                foreach($rows as $r){
                                    $color = (in_array(strtolower($r['entry_type']), ['expense','staff payroll'])) ? 'text-danger' : 'text-success';
                                    echo "<tr>
                                        <td>{$i}</td>
                                        <td><b>{$r['entry_type']}</b></td>
                                        <td>{$r['name']}</td>
                                        <td class='{$color}'>₹".number_format($r['amount'],2)."</td>
                                        <td>{$r['payment_method']}</td>
                                        <td>{$r['transaction_reference']}</td>
                                        <td>{$r['admin_name']}</td>
                                        <td>{$r['description']}</td>
                                        <td>".date('d-M-Y h:i A', strtotime($r['created_at']))."</td>
                                    </tr>";
                                    $i++;
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ACCOUNT TALLY -->
            <div class="account-tally mt-4">
                <h5>💰 Day Summary (<?= htmlspecialchars($filter_date) ?>)</h5>
                <div class="table-responsive">
                    <table class="table table-bordered text-center">
                        <thead>
                            <tr>
                                <th>Cash</th>
                                <th>UPI</th>
                                <th>Online</th>
                                <th>Account Transfer</th>
                                <th>Card</th>
                                <th>Other</th>
                                <th>Income Total</th>
                                <th>Expense Total</th>
                                <th>Net Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>₹<?= number_format($tally['cash'],2) ?></td>
                                <td>₹<?= number_format($tally['upi'],2) ?></td>
                                <td>₹<?= number_format($tally['online'],2) ?></td>
                                <td>₹<?= number_format($tally['account'],2) ?></td>
                                <td>₹<?= number_format($tally['card'],2) ?></td>
                                <td>₹<?= number_format($tally['other'],2) ?></td>
                                <td class="text-success fw-bold">₹<?= number_format($tally['income_total'],2) ?></td>
                                <td class="text-danger fw-bold">₹<?= number_format($tally['expense_total'],2) ?></td>
                                <td class="fw-bold <?= ($tally['income_total']-$tally['expense_total'])>=0?'text-success':'text-danger' ?>">
                                    ₹<?= number_format($tally['income_total']-$tally['expense_total'],2) ?>
                                </td>
                            </tr>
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
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

<script>
$(document).ready(function(){
    $('#ledgerTable').DataTable({
        responsive: false, // desktop layout preserved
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
        language: { search:"Search all:" }
    });
});
</script>

<?php include 'includes/footer.php'; ?>
