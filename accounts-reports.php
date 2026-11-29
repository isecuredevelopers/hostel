<?php
session_start();
include 'includes/config.php';

// 🔐 ROLE VALIDATION
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Accounts Dashboard | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- FILTERS ---
$month = $_GET['month'] ?? date('m');
$year = $_GET['year'] ?? date('Y');

$start_date = "$year-$month-01";
$end_date = date("Y-m-t", strtotime($start_date));

// --- FETCH INCOME ---
$q_income = "
SELECT paid_amount AS amount, payment_method, 'Fees' AS type, created_at
FROM fees
WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
UNION ALL
SELECT amount, payment_method, 'Other Income' AS type, created_at
FROM income
WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
";

// --- FETCH EXPENSE ---
$q_expense = "
SELECT amount, payment_method, 'Expense' AS type, created_at
FROM expenses
WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
UNION ALL
SELECT net_payable AS amount, payment_method, 'Staff Payroll' AS type, payment_date AS created_at
FROM staff_payroll
WHERE DATE(payment_date) BETWEEN '$start_date' AND '$end_date'
";

// --- EXECUTE QUERIES ---
$income_result = $conn->query($q_income);
$expense_result = $conn->query($q_expense);

// --- PREPARE DATA ---
$income_total = 0;
$expense_total = 0;
$income_rows = [];
$expense_rows = [];
$income_by_method = [];
$expense_by_method = [];

if ($income_result && $income_result->num_rows > 0) {
    while ($row = $income_result->fetch_assoc()) {
        $income_rows[] = $row;
        $income_total += (float)$row['amount'];
        $method = strtolower($row['payment_method'] ?? 'other');
        $income_by_method[$method] = ($income_by_method[$method] ?? 0) + (float)$row['amount'];
    }
}

if ($expense_result && $expense_result->num_rows > 0) {
    while ($row = $expense_result->fetch_assoc()) {
        $expense_rows[] = $row;
        $expense_total += (float)$row['amount'];
        $method = strtolower($row['payment_method'] ?? 'other');
        $expense_by_method[$method] = ($expense_by_method[$method] ?? 0) + (float)$row['amount'];
    }
}

$net_total = $income_total - $expense_total;
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4">
            <div class="page-header mb-4">
                <h4>📊 Accounts Dashboard</h4>
                <p>Professional monthly & yearly accounting overview with charts.</p>
            </div>

            <!-- FILTER FORM -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label">Select Month</label>
                            <input type="month" name="month" value="<?= htmlspecialchars($year.'-'.$month) ?>" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-primary">View Report</button>
                            <a href="accounts-reports.php" class="btn btn-secondary">Current Month</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- SUMMARY CARDS -->
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="card text-white bg-success mb-3">
                        <div class="card-body text-center">
                            <h5>Income Total</h5>
                            <p class="fs-4">₹ <?= number_format($income_total,2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-white bg-danger mb-3">
                        <div class="card-body text-center">
                            <h5>Expense Total</h5>
                            <p class="fs-4">₹ <?= number_format($expense_total,2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-white bg-primary mb-3">
                        <div class="card-body text-center">
                            <h5>Net Total</h5>
                            <p class="fs-4">₹ <?= number_format($net_total,2) ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CHARTS -->
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header bg-info text-white">
                            Payment Method - Income
                        </div>
                        <div class="card-body">
                            <canvas id="incomeChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header bg-warning text-white">
                            Payment Method - Expense
                        </div>
                        <div class="card-body">
                            <canvas id="expenseChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- INCOME TABLE -->
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    Income Entries
                </div>
                <div class="card-body table-responsive">
                    <table id="incomeTable" class="table table-bordered table-striped align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>#</th>
                                <th>Type</th>
                                <th>Amount (₹)</th>
                                <th>Payment Method</th>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $i=1;
                            foreach($income_rows as $row){
                                echo "<tr>
                                    <td>{$i}</td>
                                    <td>{$row['type']}</td>
                                    <td class='text-success'>₹".number_format($row['amount'],2)."</td>
                                    <td>{$row['payment_method']}</td>
                                    <td>".date('d-M-Y h:i A',strtotime($row['created_at']))."</td>
                                </tr>";
                                $i++;
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- EXPENSE TABLE -->
            <div class="card mb-4">
                <div class="card-header bg-danger text-white">
                    Expense Entries
                </div>
                <div class="card-body table-responsive">
                    <table id="expenseTable" class="table table-bordered table-striped align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>#</th>
                                <th>Type</th>
                                <th>Amount (₹)</th>
                                <th>Payment Method</th>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $i=1;
                            foreach($expense_rows as $row){
                                echo "<tr>
                                    <td>{$i}</td>
                                    <td>{$row['type']}</td>
                                    <td class='text-danger'>₹".number_format($row['amount'],2)."</td>
                                    <td>{$row['payment_method']}</td>
                                    <td>".date('d-M-Y h:i A',strtotime($row['created_at']))."</td>
                                </tr>";
                                $i++;
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- DATATABLES -->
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

<!-- CHARTJS -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const incomeLabels = <?= json_encode(array_keys($income_by_method)) ?>;
const incomeData = <?= json_encode(array_values($income_by_method)) ?>;
const expenseLabels = <?= json_encode(array_keys($expense_by_method)) ?>;
const expenseData = <?= json_encode(array_values($expense_by_method)) ?>;

const ctxIncome = document.getElementById('incomeChart').getContext('2d');
const incomeChart = new Chart(ctxIncome, {
    type: 'pie',
    data: {
        labels: incomeLabels,
        datasets: [{
            label: 'Income by Method',
            data: incomeData,
            backgroundColor: ['#198754','#0dcaf0','#ffc107','#0d6efd','#6f42c1','#fd7e14']
        }]
    },
    options: { responsive:true }
});

const ctxExpense = document.getElementById('expenseChart').getContext('2d');
const expenseChart = new Chart(ctxExpense, {
    type: 'pie',
    data: {
        labels: expenseLabels,
        datasets: [{
            label: 'Expense by Method',
            data: expenseData,
            backgroundColor: ['#dc3545','#0d6efd','#fd7e14','#6f42c1','#198754','#0dcaf0']
        }]
    },
    options: { responsive:true }
});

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
    order: [[4,"desc"]],
    language: { search: "Search:" }
});
</script>

<?php include 'includes/footer.php'; ?>
