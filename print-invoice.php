<?php
session_start();
include 'includes/config.php'; 
include_once 'includes/functions.php'; 

// Ensure DB connection exists
if (!isset($conn) || !$conn) {
    die("Server configuration error. Please try again later.");
}

// --- START: SECURITY CHECK & ID FETCH (FIXED) ---
$is_admin = (isset($_SESSION['user_role']) && in_array(strtolower($_SESSION['user_role']), ['admin','superadmin','warden']))
         || (isset($_SESSION['ADMIN_ROLE']) && in_array(strtolower($_SESSION['ADMIN_ROLE']), ['admin','superadmin','warden']));
$is_student = isset($_SESSION['STUDENT_ID']) && strtolower($_SESSION['STUDENT_ROLE'] ?? '') === 'student';

if (!$is_admin && !$is_student) {
    die("Access Denied. Please log in.");
}

if (!isset($_GET['invoice_id']) || !is_numeric($_GET['invoice_id'])) {
    die("Invalid Invoice ID.");
}

$invoice_id = intval($_GET['invoice_id']);
$student_profile_id = 0;

if ($is_student) {
    $session_student_id = (int)($_SESSION['STUDENT_ID'] ?? 0);
    $student_profile_id = resolve_student_profile_id($conn, $session_student_id);
    if ($student_profile_id === 0) {
        die("Student profile not found. Cannot verify invoice ownership.");
    }
}
$display_invoice = null;


/* --- Helper functions (Copied from admin page for consistency) --- */

if (!function_exists('amount_in_words')) {
function amount_in_words($amount){
    $amount = (float) $amount;
    if($amount <= 0) return 'Zero only';
    if(class_exists('NumberFormatter')){
        try {
            $fmt = new NumberFormatter('en_IN', NumberFormatter::SPELLOUT);
            $words = $fmt->format($amount);
            if($words !== false) return ucfirst($words) . ' only';
        } catch(Exception $e){ /* fallback */ }
    }
    return number_format($amount,2) . ' only';
}
}

/**
 * Fetches invoice details and verifies ownership.
 * (Based on admin's get_invoice_by_id for consistent fields)
 */
function print_get_invoice_by_id($conn, $id, $student_profile_id, &$error = null, $is_admin = false) {
    if ($is_admin) {
        $q = $conn->prepare("
            SELECT 
                f.*, s.full_name, s.father_name, s.id AS student_id
            FROM fees f 
            JOIN students s ON s.id = f.student_id 
            WHERE f.id = ?
            LIMIT 1
        ");
        if ($q === false) { $error = $conn->error; return null; }
        $q->bind_param("i", $id);
    } else {
        $q = $conn->prepare("
            SELECT 
                f.*, s.full_name, s.father_name, s.id AS student_id
            FROM fees f 
            JOIN students s ON s.id = f.student_id 
            WHERE f.id = ? AND f.student_id = ?
            LIMIT 1
        ");
        if ($q === false) { $error = $conn->error; return null; }
        $q->bind_param("ii", $id, $student_profile_id);
    } 
    
    if (!$q->execute()) { $error = $q->error; $q->close(); return null; }

    if (method_exists($q, 'get_result')) {
        $res = $q->get_result();
        $invoice = ($res && $res->num_rows) ? $res->fetch_assoc() : null;
        if (isset($res) && $res) $res->free();
        $q->close();

        // (Copied from admin) Fetch student contact/admission date if available
        if ($invoice && !empty($invoice['student_id'])) {
            $sid = intval($invoice['student_id']);
            $sstmt = $conn->prepare("SELECT contact_number, admission_date FROM students WHERE id = ? LIMIT 1");
            if ($sstmt) {
                $sstmt->bind_param("i", $sid);
                if ($sstmt->execute() && method_exists($sstmt, 'get_result')) {
                    $sres = $sstmt->get_result();
                    if ($sres && $sres->num_rows) {
                        $srow = $sres->fetch_assoc();
                        $invoice['contact_number'] = $srow['contact_number'] ?? $srow['phone'] ?? $srow['mobile'] ?? null;
                        if (isset($srow['admission_date'])) $invoice['student_admission_date'] = $srow['admission_date'];
                    }
                    if (isset($sres) && $sres) $sres->free();
                }
                $sstmt->close();
            }
        }
        return $invoice;
    } 
    // Fallback for older PHP/mysqlnd not needed as admin page implies get_result() exists
    $q->close();
    return null;
}
/* --- End Helper functions --- */


// --- 2. Fetch and Verify Invoice ---
$error = null;
$display_invoice = print_get_invoice_by_id($conn, $invoice_id, $student_profile_id, $error, $is_admin); 

if ($display_invoice === null) {
    if ($error) {
         die("Error fetching invoice: " . htmlspecialchars($error));
    }
    die("Invoice not found or you do not have permission to view this receipt.");
}

// Config variables (same as admin page)
$site_name = $site_name ?? 'Dnyanashree Girls Hostel & Academics';
$site_address = $site_address ?? 'Plot No - 04 N S 1 Sector F Shivajinagar, Garkheda Parisar, Chatrapati Sambhaji Nagar - 431009';

// Define PLANS const if not already defined (it's in admin page, may not be here)
if (!defined('PLANS')) {
    define('PLANS', [
        'Monthly' => 1,
        'Quarterly' => 3,
        'Half-Yearly' => 6,
        'Yearly' => 12,
    ]);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1"> 
    <title>Print Invoice #<?= htmlspecialchars($invoice_id) ?></title>
    <!-- Using Bootstrap for base styles, consistent with admin page -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- STYLES COPIED FROM fees-application.php FOR IDENTICAL PRINT LAYOUT -->
    <style>
    /* Compact single-page print styles and form styles kept but optimized for print */
    .fees-page { padding-top: 20px; min-height: 80vh; }
    .fee-rate-group label { display: block; }

    /* Make invoice avoid page breaks and constrain width for single-page printing */
    .printable-invoice { background:#fff; border-radius:6px; padding:10px 12px; color:#111827; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial; box-shadow:none; font-size:13px; page-break-inside:avoid; -webkit-print-color-adjust:exact; max-width:780px; margin:0 auto; }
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
</head>
<body>

<!--
    HTML INVOICE BLOCK
    Copied directly from fees-application.php
    It uses the $display_invoice variable which we fetched and verified above.
-->
<?php if ($display_invoice):
    // --- Variable calculations copied from admin page ---
    $fee_amount_total = floatval($display_invoice['fee_amount_total']);
    $paid_amount = floatval($display_invoice['paid_amount']);
    $plan_balance = $fee_amount_total - $paid_amount;

    // Determine monthly rate used (using the stored `monthly_rate` field first)
    $monthly_rate_used = 0.0;
    if (isset($display_invoice['monthly_rate']) && floatval($display_invoice['monthly_rate']) > 0) {
        $monthly_rate_used = floatval($display_invoice['monthly_rate']);
    } else {
        // Fallback calculation
        $mult = PLANS[$display_invoice['fee_plan']] ?? 0;
        if ($mult > 0) {
            $monthly_rate_used = ($fee_amount_total / $mult);
        }
    }

    // Use stored total_fee and yearly_due if they exist, otherwise calculate
    $full_year_total_invoice = isset($display_invoice['total_fee']) ? 
                               floatval($display_invoice['total_fee']) : 
                               ($monthly_rate_used * 12);
                               
    $due_balance_invoice = isset($display_invoice['yearly_due']) ?
                           floatval($display_invoice['yearly_due']) :
                           ($full_year_total_invoice - $paid_amount); // Note: This logic might differ from admin's form, but uses stored data.

    // admission date for invoice
    $invoice_admission_date = $display_invoice['admission_date'] ?? ($display_invoice['student_admission_date'] ?? ($display_invoice['created_at'] ?? null));
?>
<div class="card mb-4 printable-invoice">
    <div class="card-body">
        <div class="invoice-header">
            <!-- Use asset/img/logo.png, consistent with admin page -->
            <img src="assets/img/logo.png" alt="Logo" onerror="this.style.display='none';">
            <div>
                <div class="invoice-title"><?= htmlspecialchars($site_name) ?></div>
                <div style="font-size:12px; color:#374151;"><?= htmlspecialchars($site_address) ?></div>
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
                <?php if (!empty($display_invoice['cycle_start_date'])): ?>
                    <br><small><strong>Billing Cycle:</strong> <?= formatUIDate($display_invoice['cycle_start_date']) ?> to <?= formatUIDate($display_invoice['cycle_end_date'] ?? '') ?></small>
                <?php endif; ?>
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
                <!-- Displaying the stored yearly_due -->
                <tr><td>Due Balance for 1 Year</td><td style="text-align:right;">₹ <?= number_format($due_balance_invoice,2) ?></td></tr>
            </table>
        </div>

        <div class="amount-words">
            <strong>Amount Paid Now in words:</strong> <?= htmlspecialchars(amount_in_words($paid_amount)) ?>
        </div>

        <div class="invoice-footer">
            <div>
                <small>Admission Date: <?= htmlspecialchars(!empty($invoice_admission_date) ? formatUIDate($invoice_admission_date) : 'N/A') ?></small><br>
                <small>Billing Cycle: <?= (!empty($display_invoice['cycle_start_date']) && !empty($display_invoice['cycle_end_date'])) ? (formatUIDate($display_invoice['cycle_start_date']) . ' to ' . formatUIDate($display_invoice['cycle_end_date'])) : 'Current Cycle' ?></small><br>
                <small>Next Due Date: <?= htmlspecialchars(!empty($display_invoice['due_date']) ? formatUIDate($display_invoice['due_date']) : 'N/A') ?></small>
            </div>
            <div class="signature">
                <div><strong>Prepared by:</strong> <?= htmlspecialchars($display_invoice['admin_name'] ?? 'Admin') ?></div>
                <div class="line">Authorized Signatory</div>
            </div>
        </div>

        <!-- Account / Payment Details -->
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

<div class="no-print" style="text-align:center; margin-top:20px;">
    <button class="btn btn-success" onclick="window.print();">Print / Save as PDF</button>
</div>

<?php endif; ?>


<?php
/* SCRIPT (Simple auto-print, no redirect) */
?>
<script>
    (function(){
        try {
            if (typeof window.print === 'function') {
                // Delay slightly to ensure layout & fonts have loaded
                window.addEventListener('load', function() {
                    setTimeout(function(){
                        try { window.print(); } catch(e){ /* ignore */ }
                    }, 400);
                });
            }
        } catch(e){}
    })();
</script>
</body>
</html>