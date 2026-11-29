<?php
// fees-application.php - Final integrated version with Pay Due functionality
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

session_start();
// Ensure this file provides your database connection ($conn) and site details ($site_name, $site_address).
include 'includes/config.php'; 
require_once __DIR__ . '/includes/functions.php';
// Include API configurations for notifications
include 'includes/whatsapp_api_config.php';
include 'includes/fast2sms_api_config.php';
// --- Configuration for Fee Amounts and Plans ---
// Monthly Fee Rates
const FEE_RATES = [
    'Monthly_2500' => 2500.00,
    'Monthly_2700' => 2700.00,
    // Add more rates here as needed
];
// Payment Plans and their corresponding number of months
const PLANS = [
    'Monthly' => 1,
    'Quarterly' => 3,
    'Half-Yearly' => 6,
    'Yearly' => 12,
];

// Access Control (Admin/Warden access control)
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ID']) || !in_array(strtolower($_SESSION['ADMIN_ROLE'] ?? ''), $allowed_roles, true)) {
    header("Location: staff-login.php");
    exit();
}
$current_admin_id = intval($_SESSION['ADMIN_ID']);
$current_admin_name = $_SESSION['ADMIN_NAME'] ?? 'Admin User';

/* ---------- Helper functions ---------- */

function fetch_students($conn) {
    // Fetch list of students with their ID, name, agreed monthly fee snapshot, admission date and anchor
    $q = "SELECT id, full_name, monthly_fee, admission_date, billing_anchor_day, room_no, bed_no FROM students ORDER BY full_name";
    $res = $conn->query($q);
    return ($res !== false) ? $res : null;
}

function fetch_fees($conn) {
    // Fetch payments made today (CURDATE()) with student details, plan details, cycle dates, and due amount
    $q = "
        SELECT 
            f.id, f.paid_amount, f.fee_amount_total, f.fee_plan, f.description, 
            f.created_at, s.full_name, f.due_date, f.payment_method, f.transaction_reference, f.admin_name,
            f.monthly_rate, f.yearly_due, f.payment_status, f.cycle_start_date, f.cycle_end_date,
            s.id as student_id, s.room_no, s.bed_no, s.admission_date as student_admission_date, s.billing_anchor_day
        FROM fees f 
        JOIN students s ON s.id = f.student_id
        WHERE DATE(f.created_at) = CURDATE()
        ORDER BY f.created_at DESC
    ";
    $res = $conn->query($q);
    if ($res === false) return [];

    $rows = []; 
    while ($r = $res->fetch_assoc()) {
        // Calculate yearly_due or use the stored value
        if (isset($r['yearly_due']) && $r['yearly_due'] !== null) {
            $yearly_due = floatval($r['yearly_due']);
        } else {
            // Fallback calculation if yearly_due is NULL in DB
            $monthly_rate_used = floatval($r['monthly_rate'] ?? 0);
            $full_year_total = $monthly_rate_used * 12;
            $yearly_due = round(floatval($full_year_total) - floatval($r['paid_amount']), 2);
        }

        $r['yearly_due'] = $yearly_due;
        $rows[] = $r;
    }
    $res->free();
    return $rows;
}

function create_fee($conn, $student_id, $paid_amount, $description, $fee_amount_total, $fee_plan, $due_date, $payment_method, $transaction_reference, $admin_id, $admin_name, $admission_date, $monthly_rate, &$error = null) {
    include_once 'includes/functions.php';
    
    // Calculate Full Year Total (12 months fee)
    $total_fee = $monthly_rate * 12.0; 
    // Calculate cumulative payments already made by this student and adjust yearly due
    $existing_paid = 0.0;
    try {
        $stmt_prev = $conn->prepare("SELECT COALESCE(SUM(paid_amount),0) as sum_paid FROM fees WHERE student_id = ?");
        if ($stmt_prev !== false) {
            $sum_paid = 0.0;
            $stmt_prev->bind_param('i', $student_id);
            $stmt_prev->execute();
            $stmt_prev->bind_result($sum_paid);
            if ($stmt_prev->fetch()) {
                $existing_paid = floatval($sum_paid);
            }
            $stmt_prev->close();
        }
    } catch (Throwable $e) {
        // ignore and continue with existing_paid = 0.0
    }

    // Remaining yearly due amount after including this payment (cumulative)
    $cumulative_paid = round(floatval($existing_paid) + floatval($paid_amount), 2);
    $yearly_due = max(0.0, round(floatval($total_fee) - $cumulative_paid, 2));
    $fee_type = 'Hostel'; 

    // Calculate billing cycle and payment status
    $payment_status = ($paid_amount >= $fee_amount_total && $fee_amount_total > 0) ? 'paid' : ($paid_amount > 0 ? 'partial' : 'pending');

    $anchor_day = (int)date('j', strtotime($admission_date));
    $stu_anchor = $conn->query("SELECT billing_anchor_day, admission_date FROM students WHERE id = $student_id LIMIT 1");
    if ($stu_anchor && $srow = $stu_anchor->fetch_assoc()) {
        if (!empty($srow['billing_anchor_day'])) {
            $anchor_day = (int)$srow['billing_anchor_day'];
        }
    }
    
    $multiplier = PLANS[$fee_plan] ?? 1;
    $cycle = calculateBillingCycleDates($admission_date, $multiplier, $anchor_day);
    $cycle_start = $cycle['cycle_start_date'];
    $cycle_end = $cycle['cycle_end_date'];
    if (empty($due_date)) {
        $due_date = $cycle['next_due_date'];
    }

    $sql = "
        INSERT INTO fees 
        (
            student_id, admin_id, admin_name, paid_amount, 
            payment_method, transaction_reference, fee_amount_total, 
            fee_plan, fee_type, monthly_rate, 
            admission_date, cycle_start_date, cycle_end_date, due_date, description, 
            yearly_due, total_fee, payment_status,
            reminder_sent_before, reminder_sent_due, reminder_sent_overdue,
            created_at, updated_at
        ) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())
    ";
    
    try {
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            $error = $conn->error;
            return false;
        }

        $bind_types = "iisdssdssdsssssdds";

        if (!$stmt->bind_param(
            $bind_types,
            $student_id, $admin_id, $admin_name, $paid_amount,
            $payment_method, $transaction_reference, $fee_amount_total,
            $fee_plan, $fee_type, $monthly_rate,
            $admission_date, $cycle_start, $cycle_end, $due_date, $description,
            $yearly_due, $total_fee, $payment_status
        )) {
            $error = $stmt->error;
            $stmt->close();
            return false;
        }

        if ($stmt->execute()) {
            $id = $stmt->insert_id;
            $stmt->close();
            return $id;
        } else {
            $error = $stmt->error;
            $stmt->close();
            return false;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        return false;
    }
}

function get_invoice_by_id($conn, $id, &$error = null) {
    // Fetch invoice with student details
    $q = $conn->prepare("
        SELECT  
            f.*, s.full_name, s.father_name, s.id AS student_id, s.admission_date AS student_admission_date,
            s.contact AS contact_number
        FROM fees f 
        JOIN students s ON s.id = f.student_id 
        WHERE f.id = ?
        LIMIT 1
    ");
    if ($q === false) { $error = $conn->error; return null; }
    $q->bind_param("i", $id);
    if (!$q->execute()) { $error = $q->error; $q->close(); return null; }

    if (method_exists($q, 'get_result')) {
        $res = $q->get_result();
        $invoice = ($res && $res->num_rows) ? $res->fetch_assoc() : null;
        if (isset($res) && $res) $res->free();
        $q->close();
        return $invoice;
    } else {
        // Fallback for older PHP versions (simplified)
        return null;
    }
}

if (!function_exists('amount_in_words')) {
    function amount_in_words($amount){
        // Function to convert amount to words (uses NumberFormatter for Indian English)
        $amount = (float) $amount;
        if($amount <= 0) return 'Zero only';
        if(class_exists('NumberFormatter')){
            try {
                $fmt = new NumberFormatter('en_IN', NumberFormatter::SPELLOUT);
                $words = $fmt->format($amount);
                if($words !== false) return ucfirst($words) . ' only';
            } catch(Exception $ignored){ /* fallback */ }
        }
        // Simple fallback
        return number_format($amount,2) . ' only';
    }
}

/* ---------- Form handling ---------- */
$message = '';
$display_invoice = null;
$auto_print = false; // Flag for auto print upon successful invoice creation

$sticky_data = [
    'student_id' => '',
    'monthly_rate' => '',
    'fee_plan' => 'Monthly',
    'admission_date' => date('Y-m-d'), 
    'due_date' => date('Y-m-d', strtotime('+1 month')),
    'paid_amount' => '',
    'payment_method' => 'Cash',
    'transaction_reference' => '',
    'description' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sticky_data['student_id'] = intval($_POST['student_id'] ?? 0);
    $sticky_data['monthly_rate'] = floatval($_POST['monthly_rate'] ?? 0);
    $sticky_data['fee_plan'] = $_POST['fee_plan'] ?? '';
    $sticky_data['admission_date'] = parseUIDateToDB($_POST['admission_date'] ?? '') ?: date('Y-m-d');
    $sticky_data['due_date'] = parseUIDateToDB($_POST['due_date'] ?? '');
    $sticky_data['paid_amount'] = floatval($_POST['paid_amount'] ?? 0);
    $sticky_data['payment_method'] = $_POST['payment_method'] ?? 'Other';
    $sticky_data['transaction_reference'] = trim($_POST['transaction_reference'] ?? '');
    $sticky_data['description'] = trim($_POST['description'] ?? '');

    // compute fee totals
    $monthly_rate = floatval($sticky_data['monthly_rate']);
    $plan_multiplier = PLANS[$sticky_data['fee_plan']] ?? 0;
    $fee_amount_total = $monthly_rate * $plan_multiplier;

    // Calculate Due Date (if not provided by form)
    if (empty($sticky_data['due_date']) && !empty($sticky_data['admission_date']) && $plan_multiplier > 0) {
        include_once 'includes/functions.php';
        $stu_q = $conn->query("SELECT billing_anchor_day FROM students WHERE id = " . $sticky_data['student_id'] . " LIMIT 1");
        $anchor = (int)date('j', strtotime($sticky_data['admission_date']));
        if ($stu_q && $sr = $stu_q->fetch_assoc()) {
            if (!empty($sr['billing_anchor_day'])) $anchor = (int)$sr['billing_anchor_day'];
        }
        $sticky_data['due_date'] = calculateBillingDate($sticky_data['admission_date'], $plan_multiplier, $anchor);
    }

    $valid = true;
    if ($sticky_data['student_id'] <= 0
        || $sticky_data['paid_amount'] <= 0
        || $sticky_data['description'] === ''
        || $fee_amount_total <= 0
        || !array_key_exists($sticky_data['fee_plan'], PLANS)
        || strtotime($sticky_data['admission_date']) === false
        || strtotime($sticky_data['due_date']) === false) {
        $valid = false;
        $message = "<div class='alert alert-danger'>Error: Please provide a valid student, fee plan, admission date, paid amount, description, and next due date.</div>";
    }

    if ($valid && in_array($sticky_data['payment_method'], ['UPI', 'Account Transfer', 'Card']) && trim($sticky_data['transaction_reference']) === '') {
        $valid = false;
        $message = "<div class='alert alert-danger'>Error: Transaction / UTR number required for selected payment method.</div>";
    }

    if ($valid) {
        $error = null;
        $invoice_id = create_fee(
            $conn,
            $sticky_data['student_id'],
            $sticky_data['paid_amount'],
            $sticky_data['description'],
            $fee_amount_total,
            $sticky_data['fee_plan'],
            $sticky_data['due_date'],
            $sticky_data['payment_method'],
            $sticky_data['transaction_reference'],
            $current_admin_id,
            $current_admin_name,
            $sticky_data['admission_date'], 
            $monthly_rate,                 
            $error
        );

        if ($invoice_id !== false) {
            $invoice_id_int = (int)$invoice_id;
            $message = "<div class='alert alert-success'>Payment successfully recorded. Invoice #{$invoice_id_int} generated.</div>";
            // Clear sticky data for a new entry
            $sticky_data = array_fill_keys(array_keys($sticky_data), '');
            $sticky_data['admission_date'] = date('Y-m-d');
            $sticky_data['payment_method'] = 'Cash';
            $display_invoice = get_invoice_by_id($conn, intval($invoice_id), $error);
            if ($display_invoice === null && $error) {
                $errMsg = htmlspecialchars($error);
                $message = "<div class='alert alert-warning'>Payment recorded but failed to fetch invoice: {$errMsg}</div>";
            } else {
                // --- START: NOTIFICATION LOGIC ---
                $student_id_for_notif = $sticky_data['student_id'];
                $stmt_student_details = $conn->prepare("SELECT full_name, contact, father_mobile FROM students WHERE id = ?");
                $stmt_student_details->bind_param("i", $student_id_for_notif);
                $stmt_student_details->execute();
                $student_details_res = $stmt_student_details->get_result();
                if ($student_details = $student_details_res->fetch_assoc()) {
                    $student_name = $student_details['full_name'];
                    $student_contact = $student_details['contact'];
                    $father_contact = $student_details['father_mobile'];
                    $paid_amount_formatted = number_format($sticky_data['paid_amount'], 2);

                    // Message for Student
                    $student_message = "Dear {$student_name}, we have received your fee payment of Rs. {$paid_amount_formatted}. Thank you. - Dnyanashree Hostel";
                    if (!empty($student_contact)) {
                        sendFeeWhatsAppMessage($student_contact, $student_message);
                        sendSMSMessage($student_contact, $student_message);
                    }
                    // Message for Parent
                    $parent_message = "Dear Parent, we have received a fee payment of Rs. {$paid_amount_formatted} for {$student_name}. Thank you. - Dnyanashree Hostel";
                    if (!empty($father_contact) && $father_contact != $student_contact) {
                        sendSMSMessage($father_contact, $parent_message);
                    }
                }
                // --- END: NOTIFICATION LOGIC ---
                $auto_print = true; // Set flag to auto print
            }
        } else {
            $errMsg = htmlspecialchars($error ?? 'Unknown error while creating invoice.');
            $message = "<div class='alert alert-danger'>{$errMsg}</div>";
        }
    }
}

/* ---------- Fetch data for UI ---------- */
$students = fetch_students($conn);
$fees = fetch_fees($conn);

$students_assoc = [];
if ($students) {
    $students->data_seek(0);
    while ($s = $students->fetch_assoc()) {
        $adm_date = $s['admission_date'] ?: date('Y-m-d');
        $anchor = (int)($s['billing_anchor_day'] ?: date('j', strtotime($adm_date)));
        $students_assoc[$s['id']] = [
            'id' => (int)$s['id'],
            'full_name' => $s['full_name'],
            'monthly_fee' => floatval($s['monthly_fee']),
            'admission_date' => $adm_date,
            'billing_anchor_day' => $anchor,
            'room_no' => $s['room_no'] ?: 'N/A',
            'bed_no' => $s['bed_no'] ?: 'N/A'
        ];
    }
}
$json_students = json_encode($students_assoc, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

/* If invoice_id passed via GET, fetch for viewing */
if ($display_invoice === null && isset($_GET['invoice_id']) && is_numeric($_GET['invoice_id'])) {
    $iid = intval($_GET['invoice_id']);
    $err = null;
    $display_invoice = get_invoice_by_id($conn, $iid, $err);
    if ($display_invoice === null && $err) {
        $message = "<div class='alert alert-danger'>Error fetching invoice: ".htmlspecialchars($err)."</div>";
    } elseif ($display_invoice === null) {
        $message = "<div class='alert alert-warning'>Invoice #$iid not found.</div>";
    }
}

$json_fee_rates = json_encode(FEE_RATES, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

include 'includes/header.php';
?>

<style>
/* --- Print and Invoice Styles --- */
.fees-page { padding-top: 20px; min-height: 80vh; }
.fee-rate-group label { display: block; }

.printable-invoice { background:#fff; border-radius:6px; padding:10px 12px; color:#111827; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial; box-shadow:none; font-size:13px; page-break-inside:avoid; print-color-adjust:exact; -webkit-print-color-adjust:exact; max-width:780px; margin:0 auto; }
.invoice-header { text-align:left; border-bottom:1px solid #e6e9ef; padding-bottom:6px; margin-bottom:8px; display:flex; gap:10px; align-items:center; }
.invoice-header img { width:70px; height:70px; object-fit:cover; border-radius:6px; }
.invoice-title { font-size:16px; font-weight:700; letter-spacing:0.6px; }
.invoice-meta { margin-left:auto; text-align:right; font-size:12px; color:#374151; }
.invoice-table { width:100%; border-collapse:collapse; margin-top:8px; font-size:13px; }
.invoice-table th, .invoice-table td { padding:6px 8px; border-bottom:1px dashed #e6e9ef; text-align:left; vertical-align:top; }
.totals { margin-top:8px; display:flex; justify-content:flex-end; }
.totals .totals-table { width:280px; border-collapse:collapse; font-size:13px; }
.totals .totals-table td { padding:6px 8px; }
.totals .totals-table tr.total-row td { font-weight:700; font-size:13px; border-top:1px solid #e6e9ef; }
.amount-words { margin-top:8px; color:#374151; font-style:italic; font-size:13px; }
.invoice-footer { margin-top:10px; color:#6b7280; font-size:12px; display:flex; justify-content:space-between; align-items:center; gap:10px; }
.signature { text-align:right; min-width:150px; color:#374151; }
.signature .line { margin-top:12px; border-top:1px solid #cbd5e1; padding-top:4px; color:#6b7280; font-size:12px; }

@media print {
    html, body { margin:0; padding:0; background:#fff; color:#000; }
    .printable-invoice, .printable-invoice * { visibility: visible !important; }
    body * { visibility: hidden !important; }
    .printable-invoice, .printable-invoice * { visibility: visible !important; }
    .printable-invoice { position: absolute; left: 6mm; top: 6mm; width: calc(100% - 12mm); box-sizing: border-box; padding: 6mm; page-break-inside:avoid; }
    @page { size: A4 portrait; margin: 6mm; }
    .no-print { display:none !important; }
}
</style>

<div class="container-fluid fees-page">
    <div class="row justify-content-center">
        <div class="col-12 col-md-10 col-lg-8">
            <div class="card mb-3 no-print">
                <div class="card-body text-center">
                    <h2 class="mb-0">Fee Application and Payment Entry</h2>
                </div>
            </div>

            <?php if(!empty($message)): ?>
                <?= $message ?>
            <?php endif; ?>

            <div class="card mb-3 no-print">
                <div class="card-body">
                    <h4 class="mb-3 text-center">New Fee/Payment Entry</h4>
                    <form method="post" novalidate>
                        <div class="row g-3">

                            <div class="col-12 col-md-6">
                                <label class="form-label">Student</label>
                                <select name="student_id" id="student_id" class="form-select" required>
                                    <option value="">Select Student</option>
                                    <?php if($students): $students->data_seek(0); while($s = $students->fetch_assoc()): ?>
                                        <option value="<?= (int)$s['id'] ?>" <?= $sticky_data['student_id'] == $s['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($s['full_name']) ?> (ID: <?= (int)$s['id'] ?>) - Room: <?= htmlspecialchars($s['room_no'] ?: 'N/A') ?>
                                        </option>
                                    <?php endwhile; else: ?>
                                        <option value="">No students found</option>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label">Admission / Start Date (DD/MM/YYYY)</label>
                                <input type="text" name="admission_date" id="admission_date" class="form-control flatpickr-date" value="<?= !empty($sticky_data['admission_date']) ? formatUIDate($sticky_data['admission_date']) : date('d/m/Y') ?>" placeholder="DD/MM/YYYY" required autocomplete="off">
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label">Agreed Monthly Fee (₹)</label>
                                <input type="number" step="0.01" min="0" name="monthly_rate" id="monthly_rate" class="form-control fw-bold text-primary" value="<?= htmlspecialchars((string)($sticky_data['monthly_rate'] ?? '0.00')) ?>" required>
                                <small class="text-muted" id="student_fee_info">Auto-filled from student's agreed fee snapshot.</small>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label">Payment Plan (Basis for Total Fee)</label>
                                <select name="fee_plan" id="fee_plan" class="form-select" required>
                                    <option value="">Select Plan</option>
                                    <?php foreach(PLANS as $plan => $multiplier): ?>
                                        <option value="<?= htmlspecialchars($plan) ?>" <?= ($sticky_data['fee_plan'] == $plan || (empty($sticky_data['fee_plan']) && $plan=='Monthly')) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($plan) ?> (x<?= (int)$multiplier ?> Months)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label">Calculated Total Fee (Selected Plan)</label>
                                <div id="calculated_total_fee" class="form-control fw-bold bg-light text-primary" style="font-size:1.05rem;">
                                    ₹ 0.00
                                </div>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label">Full Year Total / Due Balance</label>
                                <div class="form-control bg-light">
                                    <div id="full_year_total" class="fw-semibold">Year total: ₹ 0.00</div>
                                    <div id="due_balance" class="fw-bold text-danger mt-1">Due for 1 year: ₹ 0.00</div>
                                </div>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label">Next Bill Due Date (DD/MM/YYYY)</label>
                                <input type="text" name="due_date" id="due_date" class="form-control flatpickr-date" value="<?= !empty($sticky_data['due_date']) ? formatUIDate($sticky_data['due_date']) : '' ?>" placeholder="DD/MM/YYYY" required autocomplete="off">
                                <small class="text-muted">Automatically calculated from Admission Date + plan duration.</small>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label">Amount Paid Now (₹)</label>
                                <input type="number" name="paid_amount" id="paid_amount" class="form-control" min="1" step="0.01" required value="<?= htmlspecialchars($sticky_data['paid_amount']) ?>">
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label">Payment Method</label>
                                <select name="payment_method" id="payment_method" class="form-select" required>
                                    <option value="Cash" <?= $sticky_data['payment_method'] == 'Cash' ? 'selected' : '' ?>>Cash</option>
                                    <option value="UPI" <?= $sticky_data['payment_method'] == 'UPI' ? 'selected' : '' ?>>UPI</option>
                                    <option value="Account Transfer" <?= $sticky_data['payment_method'] == 'Account Transfer' ? 'selected' : '' ?>>Account Transfer</option>
                                    <option value="Card" <?= $sticky_data['payment_method'] == 'Card' ? 'selected' : '' ?>>Card</option>
                                    <option value="Other" <?= $sticky_data['payment_method'] == 'Other' ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>

                            <div class="col-12 text-center mt-3" id="upi_qr_code" style="display: none;">
                                <h5>Scan for UPI Payment</h5>
                                <img src="assets/img/upi.jpg" alt="UPI QR Code" style="max-width: 200px; height: auto; border: 1px solid #ddd; padding: 5px;">
                            </div>

                            <div class="col-12" id="transaction_reference_group" style="display: none;">
                                <label class="form-label" id="transaction_reference_label">Transaction Reference (UTR No / Transaction No)</label>
                                <input type="text" name="transaction_reference" id="transaction_reference" class="form-control" placeholder="Enter UTR/Transaction Number" value="<?= htmlspecialchars($sticky_data['transaction_reference']) ?>">
                                <small class="form-text text-muted">Required for tracking digital payments.</small>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Description (e.g., Hostel fee for March-May 2024)</label>
                                <textarea name="description" class="form-control" rows="2" required><?= htmlspecialchars($sticky_data['description']) ?></textarea>
                            </div>

                            <div class="col-12">
                                <button class="btn btn-primary w-100">Record Payment and Generate Invoice</button>
                            </div>

                        </div>
                    </form>
                </div>
            </div>

            <?php if ($display_invoice):
                $fee_amount_total = floatval($display_invoice['fee_amount_total']);
                $paid_amount = floatval($display_invoice['paid_amount']);
                $monthly_rate_used = floatval($display_invoice['monthly_rate'] ?? 0);
                $full_year_total_invoice = $monthly_rate_used * 12;
                $due_balance_invoice = floatval($display_invoice['yearly_due'] ?? $full_year_total_invoice - $paid_amount);

                // admission date for invoice
                $invoice_admission_date = $display_invoice['student_admission_date'] ?? ($display_invoice['created_at'] ?? null);
            ?>
            <div class="card mb-4 printable-invoice">
                <div class="card-body">
                    <div class="invoice-header">
                        <img src="assets/img/logo.png" alt="Logo">
                        <div>
                            <div class="invoice-title"><?= htmlspecialchars($site_name ?? 'Dnyanashree Girls Hostel & Academics') ?></div>
                            <div style="font-size:12px; color:#374151;"><?= htmlspecialchars($site_address ?? 'Plot No - 04 N S 1 Sector F Shivajinagar, Garkheda Parisar, Chatrapati Sambhaji Nagar - 431009') ?></div>
                        </div>
                        <div class="invoice-meta">
                            <div><strong>Invoice #</strong> <?= (int)$display_invoice['id'] ?></div>
                            <div><?= formatUIDateTime($display_invoice['created_at']) ?></div>
                        </div>
                    </div>

                    <div style="display:flex; gap:12px; margin-top:10px;">
                        <div style="flex:1;">
                            <strong>Student:</strong><br>
                            <?= htmlspecialchars($display_invoice['full_name']) ?><br>
                            <small>Parent: <?= htmlspecialchars($display_invoice['father_name'] ?? 'N/A') ?></small><br>
                            <small>Contact: <?= htmlspecialchars($display_invoice['contact_number'] ?? 'N/A') ?></small>
                            <br>
                            <small><strong>Plan:</strong> <?= htmlspecialchars($display_invoice['fee_plan'] ?? 'N/A') ?></small><br>
                            <small><strong>Monthly Fee:</strong> ₹ <?= number_format($monthly_rate_used,2) ?></small>
                        </div>
                        <div style="width:220px; text-align:right;">
                            <strong>Payment</strong><br>
                            <div style="font-size:18px; font-weight:700; margin-top:6px;">₹ <?= number_format($paid_amount,2) ?></div>
                            <div style="font-size:12px; color:#374151; margin-top:6px;">Method: <?= htmlspecialchars($display_invoice['payment_method'] ?? '') ?></div>
                        </div>
                    </div>

                    <table class="invoice-table" style="margin-top:10px;">
                        <thead>
                            <tr>
                                <th style="width:60%;">Description</th>
                                <th style="text-align:right;">Amount (₹)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><?= nl2br(htmlspecialchars($display_invoice['description'])) ?></td>
                                <td style="text-align:right;"><?= number_format($paid_amount,2) ?></td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="totals">
                        <table class="totals-table">
                            <tr><td>Total Fee for Selected Plan</td><td style="text-align:right;">₹ <?= number_format($fee_amount_total,2) ?></td></tr>
                            <tr><td>Amount Paid Now</td><td style="text-align:right;">₹ <?= number_format($paid_amount,2) ?></td></tr>
                            <tr><td style="padding-top:8px;">Full Year Total (based on monthly)</td><td style="text-align:right; padding-top:8px;">₹ <?= number_format($full_year_total_invoice,2) ?></td></tr>
                            <tr><td>Due Balance for 1 Year</td><td style="text-align:right;">₹ <?= number_format($due_balance_invoice,2) ?></td></tr>
                        </table>
                    </div>

                    <div class="amount-words">
                        <strong>Amount Paid Now in words:</strong> <?= htmlspecialchars(amount_in_words($paid_amount)) ?>
                    </div>

                    <div class="invoice-footer">
                        <div>
                            <small>Admission Date: <?= htmlspecialchars(!empty($invoice_admission_date) ? formatUIDate($invoice_admission_date) : 'N/A') ?></small><br>
                            <small>Next Due Date: <?= htmlspecialchars(!empty($display_invoice['due_date']) ? formatUIDate($display_invoice['due_date']) : 'N/A') ?></small>
                        </div>
                        <div class="signature">
                            <div><strong>Prepared by:</strong> <?= htmlspecialchars($display_invoice['admin_name'] ?? $current_admin_name) ?></div>
                            <div class="line">Authorized Signatory</div>
                        </div>
                    </div>

                    <div style="margin-top:12px; border-top:1px dashed #e6e9ef; padding-top:10px; font-size:13px; color:#374151;">
                        <strong>Account Details for Payments</strong>
                        <div style="margin-top:6px;">
                            <div>Bank: Axis Bank Ltd</div>
                            <div>A/c No.: 912010001863465</div>
                            <div>IFSC: UTIB0000750</div>
                            <div>Branch: CIDCO, Aurangabad (Sambhajinagar)</div>
                            <div style="margin-top:6px;"><strong>UPI ID:</strong> 9423204077@ybl</div>
                        </div>
                        <div style="margin-top:8px; font-size:12px; color:#6b7280;">
                            Please include the Invoice # in your transaction reference for quick reconciliation.
                        </div>
                    </div>

                </div>
            </div>
            <?php endif; ?>

            <div class="card mb-4 no-print">
                <div class="card-body">
                    <h3 class="mb-3 text-center">Payment History (Today's Entries)</h3>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle small">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Student</th>
                                    <th>Room/Bed</th>
                                    <th>Monthly Fee</th>
                                    <th>Plan / Cycle Period</th>
                                    <th>Paid (₹)</th>
                                    <th>Balance (₹)</th>
                                    <th>Status</th>
                                    <th>Due Date</th>
                                    <th>Method</th>
                                    <th>Ref.</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(!empty($fees) && is_array($fees)): foreach($fees as $f):
                                    $balance_display = number_format(floatval($f['yearly_due']), 2);
                                    $status = strtolower($f['payment_status'] ?? ($f['yearly_due'] <= 0 ? 'paid' : 'pending'));
                                    $status_badge_class = ($status === 'paid') ? 'bg-success' : (($status === 'partial') ? 'bg-warning text-dark' : 'bg-danger');
                                ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($f['full_name']) ?></strong></td>
                                        <td><?= htmlspecialchars($f['room_no'] ?: '-') ?> / <?= htmlspecialchars($f['bed_no'] ?: '-') ?></td>
                                        <td>₹<?= number_format((float)$f['monthly_rate'], 2) ?></td>
                                        <td>
                                            <?= htmlspecialchars($f['fee_plan']) ?> (₹<?= number_format($f['fee_amount_total'],2) ?>)
                                            <?php if (!empty($f['cycle_start_date'])): ?>
                                                <br><small class="text-muted"><?= formatUIDate($f['cycle_start_date']) ?> to <?= formatUIDate($f['cycle_end_date'] ?: '') ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong class="text-success">₹<?= number_format($f['paid_amount'],2) ?></strong></td>
                                        <td><span class="text-danger">₹<?= $balance_display ?></span></td>
                                        <td><span class="badge <?= $status_badge_class ?>"><?= strtoupper($status) ?></span></td>
                                        <td><?= htmlspecialchars($f['due_date'] ? formatUIDate($f['due_date']) : 'N/A') ?></td>
                                        <td><?= htmlspecialchars($f['payment_method'] ?? '') ?></td>
                                        <td><?= htmlspecialchars(!empty($f['transaction_reference']) ? (strlen($f['transaction_reference']) > 10 ? substr($f['transaction_reference'],0,10).'...' : $f['transaction_reference']) : '-') ?></td>
                                        <td>
                                            <a href="fees-application.php?invoice_id=<?= intval($f['id']) ?>" class="btn btn-sm btn-outline-primary me-1 mb-1">View</a>
                                            <button 
                                                class="btn btn-sm btn-outline-success btn-pay-due mb-1"
                                                data-student-id="<?= (int)$f['student_id'] ?>"
                                                data-monthly-rate="<?= floatval($f['monthly_rate']) ?>"
                                                data-fee-plan="<?= htmlspecialchars($f['fee_plan']) ?>"
                                                data-due-amount="<?= floatval($f['yearly_due']) ?>"
                                                data-invoice-id="<?= intval($f['id']) ?>"
                                                title="Pay remaining yearly due amount">
                                                Pay Due
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; else: ?>
                                    <tr><td colspan="11" class="text-center py-3">No payment entries found for today</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
    const studentsData = <?= $json_students ?>;
    const PLANS_JS = { 'Monthly':1, 'Quarterly':3, 'Half-Yearly':6, 'Yearly':12 };

    function getDayOrdinal(day) {
        day = parseInt(day, 10);
        if (day >= 11 && day <= 13) return day + 'th';
        switch (day % 10) {
            case 1:  return day + 'st';
            case 2:  return day + 'nd';
            case 3:  return day + 'rd';
            default: return day + 'th';
        }
    }

    function parseJSDateParts(dateStr) {
        if (!dateStr) return null;
        let m1 = dateStr.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/);
        if (m1) return { day: parseInt(m1[1], 10), month: parseInt(m1[2], 10), year: parseInt(m1[3], 10) };
        let m2 = dateStr.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/);
        if (m2) return { year: parseInt(m2[1], 10), month: parseInt(m2[2], 10), day: parseInt(m2[3], 10) };
        return null;
    }

    function toUIDate(dateStr) {
        if (!dateStr) return '';
        const p = parseJSDateParts(dateStr);
        if (p) {
            let dd = p.day < 10 ? '0' + p.day : p.day;
            let mm = p.month < 10 ? '0' + p.month : p.month;
            return dd + '/' + mm + '/' + p.year;
        }
        return dateStr;
    }

    function calculateBillingDateJS(dateStr, monthsOffset, anchorDay) {
        if (!dateStr) return '';
        const p = parseJSDateParts(dateStr);
        if (!p) return '';
        
        let year = p.year;
        let month = p.month;
        anchorDay = anchorDay ? parseInt(anchorDay, 10) : p.day;

        let totalMonths = (year * 12 + month - 1) + monthsOffset;
        let targetYear = Math.floor(totalMonths / 12);
        let targetMonth = (totalMonths % 12) + 1;

        let daysInMonth = new Date(targetYear, targetMonth, 0).getDate();
        let targetDay = Math.min(anchorDay, daysInMonth);

        let mStr = targetMonth < 10 ? '0' + targetMonth : '' + targetMonth;
        let dStr = targetDay < 10 ? '0' + targetDay : '' + targetDay;
        return dStr + '/' + mStr + '/' + targetYear;
    }

    document.addEventListener('DOMContentLoaded', function() {
        const monthlyRateInput = document.getElementById('monthly_rate');
        const feePlanSelect = document.getElementById('fee_plan');
        const calculatedTotalFeeDisplay = document.getElementById('calculated_total_fee');
        const fullYearTotalEl = document.getElementById('full_year_total');
        const dueBalanceEl = document.getElementById('due_balance');
        const paidAmountInput = document.getElementById('paid_amount');
        const admissionDateInput = document.getElementById('admission_date');
        const dueDateInput = document.getElementById('due_date');
        const paymentMethodSelect = document.getElementById('payment_method');
        const upiQrDiv = document.getElementById('upi_qr_code');
        const refGroupDiv = document.getElementById('transaction_reference_group');
        const refInput = document.getElementById('transaction_reference');
        const refLabel = document.getElementById('transaction_reference_label');
        const studentSelect = document.getElementById('student_id');
        const studentInfoEl = document.getElementById('student_fee_info');
        const descriptionTextarea = document.querySelector('textarea[name="description"]');

        function updateStudentDetails() {
            if (!studentSelect || !studentSelect.value) return;
            const stu = studentsData[studentSelect.value];
            if (stu) {
                if (stu.monthly_fee > 0) {
                    monthlyRateInput.value = stu.monthly_fee.toFixed(2);
                }
                if (stu.admission_date) {
                    const formatted = toUIDate(stu.admission_date);
                    if (admissionDateInput._flatpickr) admissionDateInput._flatpickr.setDate(formatted, false);
                    else admissionDateInput.value = formatted;
                }
                if (studentInfoEl) {
                    studentInfoEl.innerHTML = `<strong>Room:</strong> ${stu.room_no} | <strong>Bed:</strong> ${stu.bed_no} | <strong>Billing Cycle:</strong> ${getDayOrdinal(stu.billing_anchor_day)} of every month | <strong>Agreed Fee:</strong> ₹${stu.monthly_fee.toFixed(2)}`;
                }
                updateFeeDetails();
            }
        }

        // Function to update fee calculation details
        function updateFeeDetails() {
            const monthlyRate = parseFloat(monthlyRateInput.value) || 0;
            const plan = feePlanSelect.value;
            const multiplier = PLANS_JS[plan] || 1;

            const totalForPlan = monthlyRate * multiplier;
            const fullYearTotal = monthlyRate * 12;
            const dueBalance = fullYearTotal - totalForPlan;

            calculatedTotalFeeDisplay.textContent = '₹ ' + totalForPlan.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            fullYearTotalEl.textContent = 'Year total: ₹ ' + fullYearTotal.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            dueBalanceEl.textContent = 'Due for 1 year: ₹ ' + dueBalance.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            
            // Calculate Next Due Date without date drift
            const admissionDate = admissionDateInput.value;
            const stu = studentSelect && studentsData[studentSelect.value];
            const pAdm = parseJSDateParts(admissionDate);
            const anchor = (stu && stu.billing_anchor_day) ? stu.billing_anchor_day : (pAdm ? pAdm.day : 1);

            if (admissionDate && multiplier > 0) {
                const newDue = calculateBillingDateJS(admissionDate, multiplier, anchor);
                if (newDue) {
                    if (dueDateInput._flatpickr) dueDateInput._flatpickr.setDate(newDue, false);
                    else dueDateInput.value = newDue;
                }
            }

            if (!paidAmountInput.value || parseFloat(paidAmountInput.value) === 0) {
                paidAmountInput.value = totalForPlan.toFixed(2);
            }
        }

        // Function to update fields based on payment method
        function updatePaymentFields() {
            const method = paymentMethodSelect.value;
            if (method === 'UPI') upiQrDiv.style.display = 'block'; else upiQrDiv.style.display = 'none';

            const requiresRef = method === 'UPI' || method === 'Account Transfer' || method === 'Card';
            if (requiresRef) {
                refGroupDiv.style.display = 'block';
                refInput.setAttribute('required','required');
                if (method === 'UPI') {
                    refLabel.textContent = 'UPI UTR Number - Required';
                    refInput.placeholder = 'Enter 12-digit UPI UTR Number';
                } else {
                    refLabel.textContent = 'Bank/Card Transaction Number - Required';
                    refInput.placeholder = 'Enter Transaction Number';
                }
            } else {
                refGroupDiv.style.display = 'none';
                refInput.removeAttribute('required');
            }
        }

        if (studentSelect) studentSelect.addEventListener('change', updateStudentDetails);
        monthlyRateInput.addEventListener('input', updateFeeDetails);
        feePlanSelect.addEventListener('change', updateFeeDetails);
        admissionDateInput.addEventListener('change', updateFeeDetails);
        paymentMethodSelect.addEventListener('change', updatePaymentFields);

        // Pay Due Button Logic
        const payDueButtons = document.querySelectorAll('.btn-pay-due');
        payDueButtons.forEach(button => {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                
                const studentId = this.dataset.studentId;
                const monthlyRate = parseFloat(this.dataset.monthlyRate || 0);
                const feePlan = this.dataset.feePlan;
                const dueAmount = parseFloat(this.dataset.dueAmount);
                const invoiceId = this.dataset.invoiceId;

                if (dueAmount <= 0) {
                    alert('Due amount is zero (₹0.00). No pending payment needed.');
                    return;
                }

                studentSelect.value = studentId;
                monthlyRateInput.value = monthlyRate.toFixed(2);
                feePlanSelect.value = feePlan;
                paidAmountInput.value = dueAmount.toFixed(2);
                descriptionTextarea.value = `Payment of remaining Yearly Due amount. (Ref Previous Invoice #${invoiceId})`;
                paymentMethodSelect.value = 'Cash';
                refInput.value = '';

                updatePaymentFields();
                updateFeeDetails(); 
                document.querySelector('.fees-page').scrollIntoView({ behavior: 'smooth' });
            });
        });

        // Initialize
        updatePaymentFields();
        if (studentSelect && studentSelect.value) {
            updateStudentDetails();
        } else {
            updateFeeDetails();
        }
    });
</script>
    });
</script>

<?php if (!empty($auto_print) && $display_invoice): ?>
<script>
/* Auto-print the generated invoice and then redirect back to form page */
document.addEventListener('DOMContentLoaded', function(){
    setTimeout(function(){ window.print(); }, 600);

    function afterPrintHandler(){
        try {
            // Redirect back to the main form
            window.location.href = 'fees-application.php';
        } catch(e){ /* ignore */ }
    }

    // Event listener for when printing stops
    if (window.matchMedia) {
        try {
            var mql = window.matchMedia('print');
            mql.addEventListener && mql.addEventListener('change', function(e){
                if (!e.matches) afterPrintHandler();
            });
        } catch(e) { /* ignore */ }
    }

    if ('onafterprint' in window) {
        window.onafterprint = afterPrintHandler;
    }

    // Fallback redirect after 7 seconds
    setTimeout(afterPrintHandler, 7000);
});
</script>
<?php endif; ?>

<?php
// --- Notification Functions ---

/**
 * Sends a WhatsApp message using the Meta/Facebook Cloud API.
 * @param string $to The recipient's mobile number (with country code, no +).
 * @param string $message The message content.
 * @return bool True on success, false on failure.
 */
function sendFeeWhatsAppMessage($to, $message) {
    global $whatsappApiUrl, $whatsappApiKey;

    $to = preg_replace('/[^0-9]/', '', $to);

    if (empty($whatsappApiUrl) || empty($whatsappApiKey) || empty($to)) {
        error_log("WhatsApp API config or recipient number is missing.");
        return false;
    }

    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => $to,
        'type' => 'text',
        'text' => [
            'preview_url' => false,
            'body' => $message
        ]
    ];

    $headers = [
        "Authorization: Bearer {$whatsappApiKey}",
        "Content-Type: application/json"
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $whatsappApiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    
    $result = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);

    // free the handle without calling the deprecated function directly
    $ch = null;

    if ($curl_error) {
        error_log("cURL Error sending WhatsApp message to {$to}: {$curl_error}");
        return false;
    }
    
    if ($http_code >= 200 && $http_code < 300) {
        error_log("WhatsApp message sent successfully to {$to}. Response: {$result}");
        return true;
    } else {
        error_log("WhatsApp message failed to {$to}. HTTP Code: {$http_code}. Response: {$result}");
        return false;
    }
}

/**
 * Sends an SMS using the Fast2SMS API.
 * @param string $to The recipient's mobile number.
 * @param string $message The message content.
 * @return bool True on success, false on failure.
 */
if (!function_exists('sendSMSMessage')) {
function sendSMSMessage($to, $message) {
    global $fast2smsApiUrl, $fast2smsApiKey, $fast2smsSenderId, $fast2smsRoute;

    if (empty($fast2smsApiUrl) || empty($fast2smsApiKey) || empty($to)) {
        error_log("Fast2SMS API config or recipient number is missing.");
        return false;
    }

    $fields = ["sender_id" => $fast2smsSenderId, "message" => $message, "language" => "english", "route" => $fast2smsRoute, "numbers" => $to];
    $headers = ["authorization: {$fast2smsApiKey}", "Content-Type: application/json"];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $fast2smsApiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
    $result = curl_exec($ch);

    // free the handle without calling curl_close directly
    $ch = null;

    return $result;
}
}
?>
<?php 
// You must include your HTML footer file here.
include 'includes/footer.php'; 