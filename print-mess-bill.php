<?php
session_start();
include 'includes/config.php'; // Include database connection and configuration

// --- 1. Security Check (FIXED: Using correct Session Keys) ---
if (!isset($_SESSION['STUDENT_ID']) || strtolower($_SESSION['STUDENT_ROLE'] ?? '') !== 'student') {
    // Redirect to login if not logged in as a student
    session_unset();
    session_destroy();
    header("Location: student-login.php");
    exit();
}
// --- END: SECURITY CHECK ---

// Ensure bill_id is present and numeric
if (!isset($_GET['bill_id']) || !is_numeric($_GET['bill_id'])) {
    die("Invalid Bill ID.");
}

$bill_id = intval($_GET['bill_id']);
// FIXED: Get logged-in user ID using the correct session key
$student_user_id = intval($_SESSION['STUDENT_ID']); 
$billing_month_str = $_GET['month'] ?? date('F Y'); // Month name passed from history page
$error_message = '';
$bill_data = null;

// Configuration variables (fallbacks are good)
$site_name = $site_name ?? 'Dnyanashree Girls Hostel & Academics';
$site_address = $site_address ?? 'Plot No - 04 N S 1 Sector F Shivajinagar, Garkheda Parisar, Chatrapati Sambhaji Nagar - 431009';
$site_logo = 'assets/img/logo.png'; 

// --- Helper function for Amount in Words (Kept as is) ---
if (!function_exists('amount_in_words')) {
function amount_in_words($amount){
    $amount = (float) $amount;
    if($amount <= 0) return 'Zero only';
    if(class_exists('NumberFormatter')){
        try {
            $fmt = new NumberFormatter('en_IN', NumberFormatter::SPELLOUT);
            $words = $fmt->format($amount);
            if($words !== false) return ucfirst($words) . ' only';
        } catch(Throwable $e){}
    }
    return number_format($amount, 2) . ' only (Fallback)';
}
}

// --- Bill ID / Month Validation ---
if (!$bill_id) {
    $error_message = "Invalid bill ID provided.";
} else {
    $current_month_timestamp = strtotime('1 ' . $billing_month_str);
    if ($current_month_timestamp === false) {
        $error_message = "Invalid billing month provided.";
    } else {
        $start_date = date('Y-m-01', $current_month_timestamp);
        $end_date = date('Y-m-t', $current_month_timestamp);
        $total_days_in_month = cal_days_in_month(CAL_GREGORIAN, date('m', $current_month_timestamp), date('Y', $current_month_timestamp));
        
        // --- Fetch and Verify Bill Data (SECURED) ---
        // The query uses ma.id = ? AND u.id = ? to ensure the allocation belongs to the logged-in user.
        $billing_sql = "
            SELECT 
                s.full_name,
                s.application_no,
                ma.id AS allocation_id,
                ml.mess_name,
                ml.final_cost,
                
                -- Get total meals present
                SUM(CASE WHEN mat.status = 'P' THEN 1 ELSE 0 END) AS total_meals_taken,
                
                -- Get individual meal counts
                SUM(CASE WHEN mat.meal_type = 'B' AND mat.status = 'P' THEN 1 ELSE 0 END) AS count_breakfast,
                SUM(CASE WHEN mat.meal_type = 'L' AND mat.status = 'P' THEN 1 ELSE 0 END) AS count_lunch,
                SUM(CASE WHEN mat.meal_type = 'D' AND mat.status = 'P' THEN 1 ELSE 0 END) AS count_dinner

            FROM mess_allocations ma
            JOIN students s ON s.id = ma.student_id
            JOIN users u ON u.id = s.user_id  -- JOIN USERS TABLE FOR AUTH
            JOIN mess_list ml ON ml.id = ma.mess_id
            LEFT JOIN mess_attendance mat ON mat.allocation_id = ma.id 
                                             AND mat.record_date BETWEEN ? AND ?
            WHERE 
                ma.id = ? AND u.id = ?  -- RESTRICT BY ALLOCATION ID AND LOGGED-IN USER ID
            GROUP BY ma.id, s.full_name, s.application_no, ml.mess_name, ml.final_cost
        ";

        $stmt_bill = $conn->prepare($billing_sql);

        // Bind parameters: ss for dates, ii for bill_id (allocation_id) and user_id
        if ($stmt_bill && $stmt_bill->bind_param("ssii", $start_date, $end_date, $bill_id, $student_user_id) && $stmt_bill->execute()) {
            $bill_result = $stmt_bill->get_result();
            
            if ($row = $bill_result->fetch_assoc()) {
                
                // --- Calculations (Kept as is) ---
                $days_present = ceil($row['total_meals_taken'] / 3); 
                // Prevent division by zero
                $cost_per_day = ($total_days_in_month > 0) ? round($row['final_cost'] / $total_days_in_month, 2) : 0;
                $final_amount_calc = $days_present * $cost_per_day; 

                // --- Final Data Structure ---
                $row['calculated_amount'] = number_format($final_amount_calc, 2, '.', '');
                $row['cost_per_day'] = number_format($cost_per_day, 2, '.', '');
                $row['days_present'] = $days_present;
                $row['amount_in_words'] = amount_in_words($final_amount_calc);
                $row['month_name'] = $billing_month_str;
                $row['total_days_in_month'] = $total_days_in_month;
                $bill_data = $row;
                
            } else {
                $error_message = "No bill record found for this ID, or you are not authorized to view it.";
            }
            $stmt_bill->close();
        } else {
            $error_message = "Database error: Failed to prepare or execute query. " . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Mess Bill - <?= htmlspecialchars($bill_data['full_name'] ?? 'Error') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        /* --- Invoice Print Styles (Matching previous requests) --- */
        body { background-color: #f8f9fa; }
        .printable-invoice { 
            background:#fff; 
            border:1px solid #e6e9ef; 
            border-radius:6px; 
            padding:1rem 1.25rem; 
            color:#222; 
            font-family: 'Arial', sans-serif;
            box-shadow:0 2px 8px rgba(18,38,63,.06);
            max-width: 800px; 
            margin: 20px auto;
        }
        .printable-invoice .invoice-header {
            text-align:center; 
            border-bottom:2px solid #0f172a; 
            padding-bottom:.5rem; 
        }
        .printable-invoice .invoice-header img {
            width:110px; 
            height:110px; 
            object-fit:cover; 
            border-radius:10px;
        }
        .invoice-table { width:100%; border-collapse:collapse; margin-top:.75rem; }
        .invoice-table th, .invoice-table td { padding:.6rem .5rem; border-bottom:1px dashed #e6e9ef; text-align:left; vertical-align:top; }
        .invoice-table th { background:#fbfbfc; font-weight:600; font-size:.95rem; }
        .totals { margin-top:.75rem; display:flex; justify-content:flex-end; }
        .totals .totals-table { width:320px; border-collapse:collapse; }
        .totals .totals-table td { padding:.4rem .5rem; }
        .totals .totals-table tr.total-row td { font-weight:700; font-size:1.05rem; border-top:2px solid #e6e9ef; }
        .amount-words { margin-top:.75rem; color:#374151; font-style:italic; }
        .invoice-footer { margin-top:1.25rem; color:#6b7280; font-size:.9rem; display:flex; justify-content:space-between; align-items:flex-end; gap:1rem; }
        .signature { text-align:right; min-width:180px; color:#374151; }
        .signature .line { margin-top:2.25rem; border-top:1px solid #cbd5e1; padding-top:.25rem; color:#6b7280; font-size:.85rem; }
        .bank-details {
            margin-top:10px;
            border:1px solid #0f172a;
            padding:8px 10px;
            border-radius:6px;
            background:#f9fafb;
            font-size:13px;
            line-height:1.5;
        }

        /* Print styles */
        @media print {
            body { background: none; }
            .printable-invoice {
                margin: 0;
                padding: 0;
                border: none;
                box-shadow: none;
            }
            .no-print { display: none !important; }
            @page { size: A4 portrait; margin: 10mm; }
        }
    </style>
</head>
<body>

<div class="container-fluid">
    
    <?php if ($error_message): ?>
        <div class="alert alert-danger text-center mt-5">
            <?= htmlspecialchars($error_message) ?>
            <p class="mt-3"><a href="javascript:history.back()" class="btn btn-danger">Go Back</a></p>
        </div>
    <?php else: ?>

        <div class="text-center my-4 no-print">
            <button class="btn btn-success btn-lg" onclick="window.print()">
                <i class="bi bi-printer-fill"></i> Print Bill Now
            </button>
            <a href="javascript:history.back()" class="btn btn-secondary ms-3">Go Back</a>
        </div>
        
        <div id="invoiceContent" class="printable-invoice">
            
            <div class="invoice-header">
                <img src="<?= htmlspecialchars($site_logo) ?>" alt="Logo">
                <h3 class="mt-2 mb-1 fw-bold text-uppercase"><?= htmlspecialchars($site_name) ?></h3>
                <p class="mb-0" style="color:#374151;"><?= htmlspecialchars($site_address) ?></p>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-top:1.5rem; margin-bottom:1.5rem;">
                <div><h5 style="font-weight:bold;">Monthly Mess Invoice / Bill</h5></div>
                <div style="text-align:right;">
                    <div><strong>Bill ID #</strong> M-<?= htmlspecialchars($bill_data['allocation_id']) ?></div>
                    <div>Date: <?= date('d M Y, h:i A') ?></div>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; margin-bottom:1.5rem;">
                <div style="width:60%;">
                    <h6 style="margin-bottom:.5rem;">Student Details (Bill To)</h6>
                    <strong class="text-capitalize"><?= htmlspecialchars($bill_data['full_name']) ?></strong><br>
                    App No: <?= htmlspecialchars($bill_data['application_no']) ?><br>
                    Mess Service: <?= htmlspecialchars($bill_data['mess_name']) ?>
                </div>
                <div style="width:40%; text-align:right;">
                    <h6 style="margin-bottom:.5rem;">Billing Month</h6>
                    <div style="font-size:1.5rem; font-weight:800; color:#111827;"><?= htmlspecialchars($bill_data['month_name']) ?></div>
                </div>
            </div>

            <table class="invoice-table">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th style="text-align:center;">Days</th>
                        <th style="text-align:right;">Daily Rate (₹)</th>
                        <th style="text-align:right;">Amount (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            Monthly Mess Charges (Attendance Based)<br>
                            <span class="small text-muted">Billed Days: <?= $bill_data['days_present'] ?> of <?= $bill_data['total_days_in_month'] ?></span>
                        </td>
                        <td style="text-align:center;"><?= $bill_data['days_present'] ?></td>
                        <td style="text-align:right;"><?= number_format($bill_data['cost_per_day'], 2) ?></td>
                        <td style="text-align:right;"><?= number_format($bill_data['calculated_amount'], 2) ?></td>
                    </tr>
                    <tr>
                        <td colspan="4" class="p-0">
                            <table class="table table-sm table-borderless mb-0" style="font-size: 0.8rem;">
                                <tr>
                                    <td style="width: 25%;" class="small text-muted">Breakfast Taken: <?= $bill_data['count_breakfast'] ?></td>
                                    <td style="width: 25%;" class="small text-muted">Lunch Taken: <?= $bill_data['count_lunch'] ?></td>
                                    <td style="width: 25%;" class="small text-muted">Dinner Taken: <?= $bill_data['count_dinner'] ?></td>
                                    <td style="width: 25%;"></td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="totals mt-3">
                <table class="totals-table">
                    <tr><td>Subtotal</td><td style="text-align:right;">₹ <?= number_format($bill_data['calculated_amount'], 2) ?></td></tr>
                    <tr><td>Adjustment/Discount</td><td style="text-align:right;">₹ 0.00</td></tr>
                    <tr class="total-row"><td>Total Amount Due</td><td style="text-align:right;">₹ <?= number_format($bill_data['calculated_amount'], 2) ?></td></tr>
                </table>
            </div>

            <div class="amount-words mt-3">
                <strong>Amount in words:</strong> <?= htmlspecialchars($bill_data['amount_in_words']) ?>
            </div>

            <div class="invoice-footer mt-5">
                <div style="max-width:60%;">
                    <small style="color:#6b7280;">Note: This is an attendance-based monthly bill. Please pay by the due date to avoid service interruption.</small>
                    <div class="bank-details">
                        <strong>Account Details:</strong><br>
                         Bank Name: Axis Bank Ltd.<br>
                         Bank Holder Name: SACHIN DADARAO HAVLE<br>
                         Account No: 912010001863465<br>
                         IFSC Code: UTIB0000750<br>
                         UPI ID: 9423204077@ybl
                     </div>
                </div>
                <div class="signature text-end">
                    <div class="line">For <?= htmlspecialchars($site_name) ?></div>
                </div>
            </div>
            
        </div>
        <?php endif; ?>

</div>

<script>
    // Automatically print the page when loaded
    window.onload = function() {
        // We delay the print slightly to ensure all CSS is loaded
        setTimeout(function() {
            // Check if there's an error before printing
            if (document.querySelector('.alert-danger') === null) {
                window.print();
            }
        }, 500);
    }
</script>
</body>
</html>