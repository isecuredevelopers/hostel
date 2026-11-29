<?php
session_start();
include 'includes/config.php';

// --- ROLE VALIDATION ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Balance Sheet | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- FILTERS ---
$current_date = date('Y-m-d');
$filter_from = $_GET['from_date'] ?? $current_date;
$filter_to = $_GET['to_date'] ?? $current_date;

// --- HELPER FUNCTION TO FETCH TRANSACTIONS ---
function fetchTransactions($conn, $type, $from, $to) {
    if ($type === 'income') {
        $sql = "
        SELECT 'Fees' AS entry_type, s.full_name AS name, f.paid_amount AS amount, f.payment_method, f.transaction_reference, f.admin_name, f.description, f.created_at
        FROM fees f
        LEFT JOIN students s ON f.student_id = s.id
        WHERE DATE(f.created_at) BETWEEN ? AND ?
        UNION ALL
        SELECT 'Other Income' AS entry_type, i.source AS name, i.amount, i.payment_method, i.transaction_reference, i.admin_name, i.description, i.created_at
        FROM income i
        WHERE DATE(i.created_at) BETWEEN ? AND ?
        ";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssss", $from, $to, $from, $to);
    } else { // expenses
        $sql = "
        SELECT 'Expense' AS entry_type, e.category AS name, e.amount, e.payment_method, e.transaction_reference, e.admin_name, e.description, e.created_at
        FROM expenses e
        WHERE DATE(e.created_at) BETWEEN ? AND ?
        UNION ALL
        SELECT 'Staff Payroll' AS entry_type, st.name AS name, sp.net_payable AS amount, sp.payment_method, '' AS transaction_reference, 'System' AS admin_name, CONCAT('Salary for ', sp.pay_month) AS description, sp.payment_date AS created_at
        FROM staff_payroll sp
        LEFT JOIN hostel_staff st ON sp.staff_id = st.id
        WHERE DATE(sp.payment_date) BETWEEN ? AND ?
        ";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssss", $from, $to, $from, $to);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    while ($r = $result->fetch_assoc()) {
        $rows[] = $r;
    }
    $stmt->close();
    return $rows;
}

// --- FETCH DATA ---
$income_rows = fetchTransactions($conn, 'income', $filter_from, $filter_to);
$expense_rows = fetchTransactions($conn, 'expense', $filter_from, $filter_to);

// --- CALCULATE TALLY ---
function calculateTally($rows, $is_expense = false) {
    $tally = [
        'cash' => 0, 'upi' => 0, 'online' => 0, 'account' => 0, 'card' => 0, 'other' => 0, 'total' => 0
    ];
    foreach ($rows as $r) {
        $method = strtolower($r['payment_method']);
        $amt = (float)$r['amount'];
        $key = 'other';
        if (strpos($method, 'cash') !== false) $key = 'cash';
        elseif (strpos($method, 'upi') !== false) $key = 'upi';
        elseif (strpos($method, 'online') !== false) $key = 'online';
        elseif (strpos($method, 'account') !== false || strpos($method, 'transfer') !== false) $key = 'account';
        elseif (strpos($method, 'card') !== false) $key = 'card';

        $tally[$key] += ($is_expense ? $amt : $amt);
        $tally['total'] += $amt;
    }
    return $tally;
}

$income_tally = calculateTally($income_rows);
$expense_tally = calculateTally($expense_rows, true);
$net_balance = $income_tally['total'] - $expense_tally['total'];

?>

<style>
.page-header { background: #f8f9fa; padding: 18px 20px; border-radius: 10px; margin-bottom: 18px; box-shadow: 0 2px 6px rgba(0,0,0,0.05);}
.page-header h4 { font-weight: 600; color: #0d6efd;}
.table th, .table td { vertical-align: middle !important;}
.tally-card { border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); padding: 20px; margin-bottom: 20px;}
.tally-card h5 { color: #198754; font-weight: 600; margin-bottom: 15px;}
.tally-card th, .tally-card td { border: 1px solid #ddd; padding: 8px 10px; text-align: center;}
.tally-card th { background: #198754; color: white;}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">
            <div class="page-header">
                <h4>📊 Balance Sheet</h4>
                <p>Professional balance sheet of hostel finances from <b><?= htmlspecialchars($filter_from) ?></b> to <b><?= htmlspecialchars($filter_to) ?></b>.</p>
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
                            <button class="btn btn-primary">Generate</button>
                            <a href="balance-sheet.php" class="btn btn-secondary">Today</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- INCOME TABLE -->
            <div class="card tally-card">
                <h5>Income / Assets</h5>
                <div class="table-responsive">
                    <table id="incomeTable" class="table table-bordered table-striped align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>#</th>
                                <th>Entry Type</th>
                                <th>Name / Source</th>
                                <th>Amount (₹)</th>
                                <th>Payment Method</th>
                                <th>Txn Ref</th>
                                <th>Admin</th>
                                <th>Description</th>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $i = 1;
                            foreach ($income_rows as $r) {
                                echo "<tr>
                                    <td>{$i}</td>
                                    <td>{$r['entry_type']}</td>
                                    <td>{$r['name']}</td>
                                    <td class='text-success'>₹" . number_format($r['amount'],2) . "</td>
                                    <td>{$r['payment_method']}</td>
                                    <td>{$r['transaction_reference']}</td>
                                    <td>{$r['admin_name']}</td>
                                    <td>{$r['description']}</td>
                                    <td>".date('d-M-Y h:i A', strtotime($r['created_at']))."</td>
                                </tr>";
                                $i++;
                            }
                            ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" class="text-end fw-bold">Total Income:</td>
                                <td class="text-success fw-bold">₹<?= number_format($income_tally['total'],2) ?></td>
                                <td colspan="5"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- EXPENSE TABLE -->
            <div class="card tally-card">
                <h5>Expenses / Liabilities</h5>
                <div class="table-responsive">
                    <table id="expenseTable" class="table table-bordered table-striped align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>#</th>
                                <th>Entry Type</th>
                                <th>Name / Category</th>
                                <th>Amount (₹)</th>
                                <th>Payment Method</th>
                                <th>Txn Ref</th>
                                <th>Admin</th>
                                <th>Description</th>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $i=1;
                            foreach ($expense_rows as $r) {
                                echo "<tr>
                                    <td>{$i}</td>
                                    <td>{$r['entry_type']}</td>
                                    <td>{$r['name']}</td>
                                    <td class='text-danger'>₹" . number_format($r['amount'],2) . "</td>
                                    <td>{$r['payment_method']}</td>
                                    <td>{$r['transaction_reference']}</td>
                                    <td>{$r['admin_name']}</td>
                                    <td>{$r['description']}</td>
                                    <td>".date('d-M-Y h:i A', strtotime($r['created_at']))."</td>
                                </tr>";
                                $i++;
                            }
                            ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" class="text-end fw-bold">Total Expenses:</td>
                                <td class="text-danger fw-bold">₹<?= number_format($expense_tally['total'],2) ?></td>
                                <td colspan="5"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- NET BALANCE -->
            <div class="card tally-card text-center">
                <h5>Net Balance</h5>
                <h3 class="<?= $net_balance>=0?'text-success':'text-danger' ?>">₹<?= number_format($net_balance,2) ?></h3>
            </div>

        </main>
    </div>
</div>

<!-- DATATABLES & EXPORT -->
<link href="https://cdn.datatables.net/1.13.5/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
<link href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.bootstrap5.min.css" rel="stylesheet"/>
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

<script>
$(document).ready(function(){
    $('#incomeTable, #expenseTable').DataTable({
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-secondary btn-sm' },
            { extend: 'csv', className: 'btn btn-info btn-sm' },
            { extend: 'excel', className: 'btn btn-success btn-sm' },
            { extend: 'pdf', className: 'btn btn-danger btn-sm' },
            { extend: 'print', className: 'btn btn-primary btn-sm' }
        ],
        pageLength: 25,
        order: [[8,'desc']]
    });
});
</script>

<?php include 'includes/footer.php'; ?>
