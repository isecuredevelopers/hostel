<?php
session_start();
include 'includes/config.php'; 
include_once 'includes/functions.php'; 

// --- 1. Security Check (FIXED: Using correct Session Keys) ---
if (!isset($_SESSION['STUDENT_ID']) || strtolower($_SESSION['STUDENT_ROLE'] ?? '') !== 'student') {
    // Redirect if not logged in as a student
    session_unset();
    session_destroy();
    header("Location: student-login.php");
    exit();
}
// --- END: SECURITY CHECK ---

$page_title = "My Payment History | Dnyanashree Girls Hostel";
// FIXED: Using the correct Session ID
$student_user_id = (int)$_SESSION['STUDENT_ID'];
$student_profile_id = 0;
$fee_history = [];
$payment_submissions = [];
$mess_bill_history = []; // Array to store mess bill history
$error_message = '';

// --- 2. Get students.id (Profile ID) ---
$student_profile = null;
$profile_sql = "SELECT id, full_name, admission_date, monthly_fee, billing_anchor_day FROM students WHERE user_id = ?"; 
$stmt_profile = $conn->prepare($profile_sql);

if ($stmt_profile && $stmt_profile->bind_param("i", $student_user_id) && $stmt_profile->execute()) {
    $profile_result = $stmt_profile->get_result();
    if ($profile_data = $profile_result->fetch_assoc()) {
        $student_profile_id = $profile_data['id'];
        $student_profile = $profile_data;
    } else {
        $error_message = "Student profile not found. Unable to load fee history.";
    }
    $stmt_profile->close();
} 

// ----------------------------------------------------------------------
// --- 3. Fetch Student Fees History ---
// ----------------------------------------------------------------------
if ($student_profile_id > 0) {
    $history_sql = "
        SELECT 
            id, 
            fee_amount_total AS amount, 
            paid_amount, 
            yearly_due, 
            description, 
            due_date, 
            cycle_start_date, 
            cycle_end_date, 
            payment_status, 
            created_at
        FROM fees 
        WHERE student_id = ? 
        ORDER BY created_at DESC
    ";
    $stmt_history = $conn->prepare($history_sql);

    if ($stmt_history && $stmt_history->bind_param("i", $student_profile_id) && $stmt_history->execute()) {
        $history_result = $stmt_history->get_result();
        $fee_history = $history_result->fetch_all(MYSQLI_ASSOC);
        $stmt_history->close();
    }

    // Fetch Fee Payment Submissions & Linked Official Receipts
    $sub_sql = "
        SELECT fps.*, fr.receipt_no as official_receipt_no
        FROM fee_payment_submissions fps
        LEFT JOIN fee_receipts fr ON (fps.id = fr.payment_submission_id OR fps.receipt_no = fr.receipt_no)
        WHERE fps.student_id = ?
        ORDER BY fps.created_at DESC
    ";
    $stmt_sub = $conn->prepare($sub_sql);
    if ($stmt_sub && $stmt_sub->bind_param("i", $student_profile_id) && $stmt_sub->execute()) {
        $payment_submissions = $stmt_sub->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_sub->close();
    }
    
    // ----------------------------------------------------------------------
    // --- 4. Fetch Student Mess Bill/Attendance (NEW LOGIC based on data) ---
    // Since payment/invoice table is missing, we aggregate attendance to show a *simulated* monthly bill.
    // ----------------------------------------------------------------------
    
    // Define the current billing month (e.g., October 2025)
    $current_month = date('Y-m');
    $start_date = date('Y-m-01', strtotime($current_month));
    $end_date = date('Y-m-t', strtotime($current_month));
    $month_name_full = date('F Y', strtotime($current_month));
    
    // Fetch Allocation ID, Mess Details, and Attendance for the current student/month
    $mess_history_sql = "
        SELECT 
            ma.id AS allocation_id,
            ml.mess_name,
            ml.final_cost,
            SUM(CASE WHEN mat.status = 'P' THEN 1 ELSE 0 END) AS total_meals_taken,
            ma.allocated_at 
        FROM mess_allocations ma
        JOIN mess_list ml ON ml.id = ma.mess_id
        LEFT JOIN mess_attendance mat ON mat.allocation_id = ma.id 
                                         AND mat.record_date BETWEEN ? AND ?
        WHERE 
            ma.student_id = ? 
            AND ma.status = 'active'
        GROUP BY ma.id, ml.mess_name, ml.final_cost, ma.allocated_at
    ";
    
    $stmt_mess = $conn->prepare($mess_history_sql);

    if ($stmt_mess && $stmt_mess->bind_param("ssi", $start_date, $end_date, $student_profile_id) && $stmt_mess->execute()) {
        $mess_result = $stmt_mess->get_result();
        
        if ($mess_data = $mess_result->fetch_assoc()) {
            
            // Calculate Days Present (Total meals / 3, rounded up for part-days)
            // If total_meals_taken is 0, days_present will be 0.
            $days_present = $mess_data['total_meals_taken'] > 0 ? ceil($mess_data['total_meals_taken'] / 3) : 0;
            
            // Calculate Daily Rate (Approximate)
            $total_days_in_month = cal_days_in_month(CAL_GREGORIAN, date('m', strtotime($current_month)), date('Y', strtotime($current_month)));
            // Prevent division by zero if $total_days_in_month somehow is 0
            $cost_per_day = $total_days_in_month > 0 ? round($mess_data['final_cost'] / $total_days_in_month, 2) : 0;
            
            // Calculate Bill Amount: Days Present * Daily Rate
            $final_amount_calc = $days_present * $cost_per_day; 
            
            // Create a virtual bill record for display
            $mess_bill_history[] = [
                // We use allocation ID as the virtual Bill ID
                'id' => $mess_data['allocation_id'], 
                'amount' => $final_amount_calc, 
                // Use the latest meal's timestamp or allocation time
                'created_at' => date('Y-m-d H:i:s'), 
                'description' => $mess_data['mess_name'] . ' Bill (' . $month_name_full . ') - ' . $days_present . ' Days',
                'days_present' => $days_present, 
                'month_name_full' => $month_name_full,
            ];
        }
        $stmt_mess->close();
    }
}

include 'includes/header-2.php'; 
?>

<style>
/* --- Layout Fix for Footer --- */
html, body {
    height: 100%;
    margin: 0;
    display: flex;
    flex-direction: column;
}
.main-content { 
    padding: 30px; 
    background-color: #f8f9fa;
    flex-grow: 1; 
} 
/* --- History Specific Styles --- */
.card-history {
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.05);
    margin-bottom: 30px; /* Added margin for separation */
}
.table-history td, .table-history th {
    vertical-align: middle;
    font-size: 0.95rem;
}
.description-column {
    max-width: 350px;
    white-space: normal;
}
</style>

<div class="main-content">
    <div class="container-fluid">
        <h2 class="mb-4 text-success"><i class="bi bi-receipt-cutoff me-2"></i> My Payment History</h2>
        
        <?php if ($error_message): ?>
            <div class="alert alert-danger" role="alert">
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <?php if ($student_profile): 
            $monthly_fee_val = floatval($student_profile['monthly_fee'] ?? 0);
            $adm_date_str = !empty($student_profile['admission_date']) ? formatUIDate($student_profile['admission_date']) : 'N/A';
            $anchor_day_val = intval($student_profile['billing_anchor_day'] ?? (!empty($student_profile['admission_date']) ? date('j', strtotime($student_profile['admission_date'])) : 0));
        ?>
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="p-3 bg-white rounded-3 shadow-sm border-start border-4 border-primary">
                    <small class="text-muted text-uppercase fw-semibold">Agreed Monthly Fee</small>
                    <div class="fs-4 fw-bold text-primary">₹ <?= number_format($monthly_fee_val, 2) ?></div>
                    <small class="text-muted">Standard room rate at admission</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 bg-white rounded-3 shadow-sm border-start border-4 border-info">
                    <small class="text-muted text-uppercase fw-semibold">Billing Cycle Anchor</small>
                    <div class="fs-4 fw-bold text-dark"><?= $anchor_day_val ? ($anchor_day_val . date('S', mktime(0,0,0,1,$anchor_day_val,2000)) . ' of month') : 'N/A' ?></div>
                    <small class="text-muted">Admitted: <?= $adm_date_str ?></small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 bg-white rounded-3 shadow-sm border-start border-4 border-success">
                    <small class="text-muted text-uppercase fw-semibold">Total Invoices</small>
                    <div class="fs-4 fw-bold text-success"><?= count($fee_history) ?></div>
                    <small class="text-muted">Recorded fee cycles</small>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h4 class="text-primary mb-0"><i class="bi bi-shield-check me-2"></i> Payment Submissions & Official Receipts</h4>
            <a href="student-fee-payment.php" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold">
                <i class="bi bi-credit-card me-1"></i> Submit New Payment
            </a>
        </div>

        <?php if (empty($payment_submissions)): ?>
            <div class="alert alert-light border card-history mb-4 p-4 text-center">
                <i class="bi bi-receipt text-muted fs-2 d-block mb-2"></i>
                <h6 class="fw-bold text-dark">No fee payment submissions yet.</h6>
                <p class="text-muted small mb-3">You can submit fee payments for upcoming or unpaid months anytime.</p>
                <a href="student-fee-payment.php" class="btn btn-sm btn-outline-primary rounded-pill px-4">Pay Hostel Fees</a>
            </div>
        <?php else: ?>
            <div class="card card-history mb-4">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0 table-history align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Submission #</th>
                                    <th>Date</th>
                                    <th>Months Covered</th>
                                    <th>Amount (₹)</th>
                                    <th>Mode & Reference</th>
                                    <th>Approval Status</th>
                                    <th>Official Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payment_submissions as $psub): 
                                    $sub_months = json_decode($psub['billing_months_json'], true) ?: [];
                                    $m_labels = [];
                                    if (!empty($sub_months)) {
                                        $m_ids = implode(',', array_map('intval', $sub_months));
                                        $mq = $conn->query("SELECT month_number, cycle_start_date FROM student_fee_schedules WHERE id IN ($m_ids) ORDER BY MONTH(cycle_start_date) ASC, cycle_start_date ASC");
                                        if ($mq) {
                                            while ($mr = $mq->fetch_assoc()) {
                                                $m_labels[] = date('F Y', strtotime($mr['cycle_start_date']));
                                            }
                                        }
                                    }
                                    $months_display = !empty($m_labels) ? implode(', ', $m_labels) : (count($sub_months) . ' Months');
                                    $status = strtolower($psub['status'] ?? 'submitted');
                                    $receipt_num = $psub['official_receipt_no'] ?: $psub['receipt_no'];
                                ?>
                                    <tr>
                                        <td><strong>#SUB-<?= htmlspecialchars($psub['id']) ?></strong></td>
                                        <td><small class="text-muted"><?= formatUIDate($psub['payment_date'] ?: $psub['created_at']) ?></small></td>
                                        <td>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle text-wrap" style="max-width: 250px;">
                                                <?= htmlspecialchars($months_display) ?>
                                            </span>
                                        </td>
                                        <td class="fw-bold text-success fs-6">₹ <?= number_format($psub['amount_submitted'], 2) ?></td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($psub['payment_mode']) ?></div>
                                            <?php if (!empty($psub['transaction_reference'])): ?>
                                                <small class="text-muted font-monospace"><?= htmlspecialchars($psub['transaction_reference']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($status === 'approved'): ?>
                                                <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Approved</span>
                                                <?php if (!empty($psub['approved_by_name'])): ?>
                                                    <small class="d-block text-muted" style="font-size:0.75rem;">By <?= htmlspecialchars($psub['approved_by_name']) ?></small>
                                                <?php endif; ?>
                                            <?php elseif ($status === 'rejected'): ?>
                                                <span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>Rejected</span>
                                                <?php if (!empty($psub['rejection_reason'])): ?>
                                                    <div class="text-danger small mt-1 p-1 rounded bg-danger bg-opacity-10" style="max-width: 220px;">
                                                        <strong>Reason:</strong> <?= htmlspecialchars($psub['rejection_reason']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Pending Admin Approval</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($status === 'approved' && !empty($receipt_num)): ?>
                                                <a href="view-receipt.php?receipt_no=<?= urlencode($receipt_num) ?>" target="_blank" class="btn btn-sm btn-success rounded-pill px-3 shadow-sm fw-semibold">
                                                    <i class="bi bi-receipt me-1"></i> View Receipt
                                                </a>
                                                <small class="d-block text-muted mt-1 font-monospace" style="font-size:0.75rem;"><?= htmlspecialchars($receipt_num) ?></small>
                                            <?php elseif ($status === 'rejected'): ?>
                                                <a href="student-fee-payment.php" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                                    <i class="bi bi-arrow-repeat me-1"></i> Resubmit
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted small"><i class="bi bi-clock me-1"></i>Generating upon approval</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <hr class="my-5">

        <h4 class="text-primary mb-3"><i class="bi bi-house-fill me-2"></i> Hostel Fees Payments & Invoices</h4>
        <?php if (empty($fee_history)): ?>
            <div class="alert alert-info card-history">
                You have no Hostel Fee payment records yet.
            </div>
        <?php else: ?>
            <div class="card card-history">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0 table-history">
                            <thead class="table-light">
                                <tr>
                                    <th>Receipt ID</th>
                                    <th>Billing Cycle</th>
                                    <th>Due Date</th>
                                    <th>Billed (₹)</th>
                                    <th>Paid (₹)</th>
                                    <th>Balance (₹)</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fee_history as $fee): 
                                    $cycle_str = '-';
                                    if (!empty($fee['cycle_start_date']) && !empty($fee['cycle_end_date'])) {
                                        $cycle_str = formatUIDate($fee['cycle_start_date']) . ' - ' . formatUIDate($fee['cycle_end_date']);
                                    }
                                    $due_str = !empty($fee['due_date']) ? formatUIDate($fee['due_date']) : '-';

                                    $status = strtolower($fee['payment_status'] ?? '');
                                    $due_amt = floatval($fee['yearly_due'] ?? 0);
                                    if (empty($status)) {
                                        $status = ($due_amt <= 0) ? 'paid' : 'pending';
                                    }
                                    if ($status === 'paid') {
                                        $badge = "<span class='badge bg-success'><i class='bi bi-check-circle me-1'></i>Paid</span>";
                                    } elseif ($status === 'partial') {
                                        $badge = "<span class='badge bg-warning text-dark'><i class='bi bi-clock-history me-1'></i>Partial</span>";
                                    } else {
                                        $is_past = !empty($fee['due_date']) && ($fee['due_date'] < date('Y-m-d'));
                                        $badge = $is_past ? "<span class='badge bg-danger'><i class='bi bi-exclamation-triangle me-1'></i>Overdue</span>" : "<span class='badge bg-secondary'>Pending</span>";
                                    }
                                ?>
                                    <tr>
                                        <td><strong>F-<?= htmlspecialchars($fee['id']) ?></strong></td>
                                        <td><span class="badge bg-light text-dark border"><?= $cycle_str ?></span></td>
                                        <td><?= $due_str ?></td>
                                        <td>₹ <?= number_format(floatval($fee['amount'] ?? 0), 2) ?></td>
                                        <td class="fw-bold text-success">₹ <?= number_format(floatval($fee['paid_amount'] ?? 0), 2) ?></td>
                                        <td class="fw-bold <?= ($due_amt > 0 ? 'text-danger' : 'text-muted') ?>">₹ <?= number_format($due_amt, 2) ?></td>
                                        <td><?= $badge ?></td>
                                        <td><small class="text-muted"><?= formatUIDate($fee['created_at']) ?></small></td>
                                        <td>
                                            <a href="print-invoice.php?invoice_id=<?= htmlspecialchars($fee['id']) ?>" target="_blank" class="btn btn-sm btn-outline-success">
                                                <i class="bi bi-printer-fill"></i> Receipt
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <hr class="my-5">


        <h4 class="text-warning mb-3"><i class="bi bi-egg-fried me-2"></i> Mess Bill History (Virtual)</h4>
        <?php if (empty($mess_bill_history)): ?>
            <div class="alert alert-info card-history">
                You have no **current month** Mess Bill generated yet or are not allocated to a mess.
            </div>
        <?php else: ?>
            <div class="card card-history">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0 table-history">
                            <thead>
                                <tr>
                                    <th style="width: 10%;">Bill ID</th>
                                    <th style="width: 20%;">Date of Bill</th>
                                    <th style="width: 15%;">Amount (₹)</th>
                                    <th style="width: 40%;">Description</th>
                                    <th style="width: 15%;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mess_bill_history as $bill): ?>
                                    <tr>
                                        <td>M-<?= htmlspecialchars($bill['id']) ?></td> 
                                        <td><?= date('d M Y, h:i A', strtotime($bill['created_at'])) ?></td>
                                        <td class="fw-bold text-warning">₹ <?= number_format($bill['amount'], 2) ?></td>
                                        <td class="description-column"><?= htmlspecialchars($bill['description']) ?></td>
                                        <td>
                                            <a href="print-mess-bill.php?bill_id=<?= htmlspecialchars($bill['id']) ?>&month=<?= urlencode($bill['month_name_full']) ?>" target="_blank" class="btn btn-sm btn-outline-warning">
                                                <i class="bi bi-printer-fill"></i> Print
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </div>
</div>

<?php 
include 'includes/footer.php'; 
?>