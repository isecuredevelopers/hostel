<?php
session_start();
include 'includes/config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security check
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Salary Processing (Payroll) | Dnyanashree Girls Hostel";
$success_message = $error_message = "";

// Calculate last month
$target_month_start = date('Y-m-01', strtotime('first day of last month'));
$target_month_end   = date('Y-m-t', strtotime('last day of last month'));

$payroll_report = [];

// Generate Payroll
if (isset($_POST['generate_payroll'])) {
    $staff_query = "SELECT id, name, basic_salary FROM hostel_staff WHERE status='Active'";
    $staff_result = $conn->query($staff_query);

    if ($staff_result && $staff_result->num_rows > 0) {
        while ($staff = $staff_result->fetch_assoc()) {
            $staff_id = (int)$staff['id'];
            $name = htmlspecialchars($staff['name']);
            $basic_salary = (float)$staff['basic_salary'];

            $attendance_q = "
                SELECT 
                    SUM(CASE WHEN status='Present' THEN 1 ELSE 0 END) AS present_days,
                    SUM(CASE WHEN status='Absent' THEN 1 ELSE 0 END) AS absent_days
                FROM staff_attendance
                WHERE staff_id = $staff_id
                AND attendance_date BETWEEN '$target_month_start' AND '$target_month_end'
            ";
            $attendance_res = $conn->query($attendance_q);
            $att = $attendance_res ? $attendance_res->fetch_assoc() : ['present_days'=>0,'absent_days'=>0];

            $days_present = (int)$att['present_days'];
            $days_absent  = (int)$att['absent_days'];
            $days_in_month = date('t', strtotime($target_month_start));

            $net_payable = $days_in_month > 0 ? round(($basic_salary / $days_in_month) * $days_present, 2) : 0;

            $payroll_report[] = [
                'id' => $staff_id,
                'name' => $name,
                'basic_salary' => $basic_salary,
                'paid_days' => $days_present,
                'days_absent' => $days_absent,
                'days_in_month' => $days_in_month,
                'net_payable' => $net_payable
            ];
        }
        $success_message = "Payroll generated successfully!";
    } else {
        $error_message = "No active staff found.";
    }
}

// Finalize Payment
if (isset($_POST['finalize_payment_id'])) {
    $staff_id = (int)$_POST['finalize_payment_id'];
    $net_payable = floatval($_POST['net_payable']);
    $payment_method = $_POST['payment_method'] ?? '';
    $payment_date = $_POST['payment_date'] ?? date('Y-m-d');
    $pay_month = $target_month_start;

    if ($staff_id > 0 && $net_payable > 0 && $payment_method !== '') {
        $insert_q = "
            INSERT INTO staff_payroll (staff_id, pay_month, basic_salary, days_present, days_absent, net_payable, payment_date, payment_method)
            SELECT 
                hs.id, 
                '$pay_month', 
                hs.basic_salary,
                SUM(CASE WHEN sa.status='Present' THEN 1 ELSE 0 END),
                SUM(CASE WHEN sa.status='Absent' THEN 1 ELSE 0 END),
                $net_payable,
                '$payment_date',
                '$payment_method'
            FROM hostel_staff hs
            LEFT JOIN staff_attendance sa 
                ON hs.id = sa.staff_id 
                AND sa.attendance_date BETWEEN '$target_month_start' AND '$target_month_end'
            WHERE hs.id = $staff_id
            GROUP BY hs.id
        ";

        if ($conn->query($insert_q)) {
            $success_message = "✅ Salary processed successfully!";
        } else {
            $error_message = "Error processing salary: " . $conn->error;
        }
    } else {
        $error_message = "Invalid payment data.";
    }
}

// Fetch Payment History
$history = $conn->query("
    SELECT sp.*, hs.name 
    FROM staff_payroll sp
    JOIN hostel_staff hs ON hs.id = sp.staff_id
    ORDER BY sp.payment_date DESC
    LIMIT 50
");

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">
            <h2 class="mb-4">Salary Processing (Payroll) <i class="bi bi-cash-coin"></i></h2>

            <?php if ($success_message): ?><div class="alert alert-success"><?php echo $success_message; ?></div><?php endif; ?>
            <?php if ($error_message): ?><div class="alert alert-danger"><?php echo $error_message; ?></div><?php endif; ?>

            <div class="card shadow-sm p-4 mb-4">
                <form method="POST">
                    <button type="submit" name="generate_payroll" class="btn btn-warning btn-lg">
                        <i class="bi bi-arrow-clockwise"></i> Generate Payroll Report
                    </button>
                </form>
            </div>

            <?php if (!empty($payroll_report)): ?>
            <div class="card shadow-sm p-4 mb-4">
                <div class="table-responsive">
                    <table id="payrollTable" class="table table-bordered table-striped table-hover align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>Name</th>
                                <th>Basic (₹)</th>
                                <th>Paid/Total Days</th>
                                <th>Absent</th>
                                <th>Net Payable (₹)</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($payroll_report as $report): ?>
                            <tr>
                                <td><?php echo $report['name']; ?></td>
                                <td class="text-end"><?php echo number_format($report['basic_salary'],0); ?></td>
                                <td class="text-center"><?php echo "{$report['paid_days']} / {$report['days_in_month']}"; ?></td>
                                <td class="text-center"><?php echo $report['days_absent']; ?></td>
                                <td class="text-success fw-bold text-end"><?php echo number_format($report['net_payable'],2); ?></td>
                                <td>
                                    <form method="POST">
                                        <input type="hidden" name="finalize_payment_id" value="<?php echo $report['id']; ?>">
                                        <input type="hidden" name="net_payable" value="<?php echo $report['net_payable']; ?>">
                                        <select name="payment_method" class="form-select form-select-sm mb-2" required>
                                            <option value="">Select Method</option>
                                            <option value="Cash">Cash</option>
                                            <option value="UPI">UPI</option>
                                            <option value="Bank">Bank</option>
                                        </select>
                                        <input type="date" name="payment_date" class="form-control form-control-sm mb-2" value="<?php echo date('Y-m-d'); ?>" required>
                                        <button type="submit" class="btn btn-sm btn-success w-100">Pay</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <!-- Recent Payment History -->
            <div class="card shadow-sm p-4">
                <h4>Recent Payment History</h4>
                <div class="table-responsive">
                    <table id="historyTable" class="table table-striped table-bordered align-middle">
                        <thead class="table-secondary">
                            <tr>
                                <th>Name</th>
                                <th>Month</th>
                                <th>Net Payable (₹)</th>
                                <th>Method</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($history && $history->num_rows > 0): ?>
                            <?php while ($row = $history->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td><?php echo date('F Y', strtotime($row['pay_month'])); ?></td>
                                    <td><?php echo number_format($row['net_payable'],2); ?></td>
                                    <td><?php echo htmlspecialchars($row['payment_method']); ?></td>
                                    <td><?php echo date('d-M-Y', strtotime($row['payment_date'])); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan='5' class='text-center'>No salary payments found.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- DataTables CSS/JS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

<script>
$(document).ready(function() {
    $('#payrollTable, #historyTable').DataTable({
        dom: 'Bfrtip',
        buttons: ['copy', 'csv', 'excel', 'pdf', 'print'],
        pageLength: 25,
        responsive: true
    });
});
</script>

<?php include 'includes/footer.php'; ?>
