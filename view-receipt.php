<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

// --- Authentication & Access Control ---
$is_admin = isset($_SESSION['ADMIN_ID']) || isset($_SESSION['user_id']) && in_array(strtolower($_SESSION['role'] ?? ''), ['admin', 'superadmin', 'warden']);
$is_student = isset($_SESSION['STUDENT_ID']) && strtolower($_SESSION['STUDENT_ROLE'] ?? '') === 'student';

if (!$is_admin && !$is_student) {
    header("Location: student-login.php");
    exit();
}

$receipt_no = trim($_GET['receipt_no'] ?? '');
$receipt_id = intval($_GET['id'] ?? 0);

if (empty($receipt_no) && $receipt_id <= 0) {
    die("Invalid receipt request. Please provide a receipt number.");
}

// Fetch receipt record from fee_receipts
if (!empty($receipt_no)) {
    $stmt = $conn->prepare("
        SELECT fr.*, s.application_no, s.full_name as current_student_name, s.contact, s.email as student_email, 
               s.room_no as student_room_no, s.bed_no as student_bed_no, s.monthly_fee as student_monthly_fee 
        FROM fee_receipts fr 
        LEFT JOIN students s ON fr.student_id = s.id 
        WHERE fr.receipt_no = ? 
        LIMIT 1
    ");
    $stmt->bind_param("s", $receipt_no);
} else {
    $stmt = $conn->prepare("
        SELECT fr.*, s.application_no, s.full_name as current_student_name, s.contact, s.email as student_email, 
               s.room_no as student_room_no, s.bed_no as student_bed_no, s.monthly_fee as student_monthly_fee 
        FROM fee_receipts fr 
        LEFT JOIN students s ON fr.student_id = s.id 
        WHERE fr.id = ? 
        LIMIT 1
    ");
    $stmt->bind_param("i", $receipt_id);
}

$stmt->execute();
$receipt = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$receipt) {
    die("<div style='font-family:sans-serif; text-align:center; padding:50px;'><h3>Receipt Not Found</h3><p>The requested fee receipt could not be found or has not yet been approved.</p><a href='javascript:history.back()'>Go Back</a></div>");
}

// Security Check: If logged in as student, ensure student owns this receipt
if ($is_student && !$is_admin) {
    $current_student_user_id = (int)$_SESSION['STUDENT_ID'];
    $stu_chk = $conn->prepare("SELECT id FROM students WHERE user_id = ? LIMIT 1");
    $stu_chk->bind_param("i", $current_student_user_id);
    $stu_chk->execute();
    $curr_stu = $stu_chk->get_result()->fetch_assoc();
    $stu_chk->close();

    if (!$curr_stu || (int)$curr_stu['id'] !== (int)$receipt['student_id']) {
        die("<div style='font-family:sans-serif; text-align:center; padding:50px;'><h3>Unauthorized Access</h3><p>You do not have permission to view this receipt.</p></div>");
    }
}

// --- Resolve Room, Bed & Agreed Fee from Current Active Allocation ---
$stu_id = (int)$receipt['student_id'];
$room_val = '';
$bed_val = '';
$agreed_fee = 0.0;

// 1. Primary Source: Current active room allocation in room_allotments
// This guarantees that if a student was shifted to another room/bed, the current active allocation is shown.
$ra_stmt = $conn->prepare("
    SELECT r.room_no, ra.bed_no, ra.monthly_fee
    FROM room_allotments ra
    JOIN rooms r ON ra.room_id = r.id
    WHERE ra.student_id = ? AND ra.status = 'allocated'
    ORDER BY ra.id DESC LIMIT 1
");
if ($ra_stmt) {
    $ra_stmt->bind_param("i", $stu_id);
    $ra_stmt->execute();
    $ra_res = $ra_stmt->get_result()->fetch_assoc();
    $ra_stmt->close();
    if ($ra_res) {
        $room_val = trim($ra_res['room_no']);
        $bed_val = trim((string)$ra_res['bed_no']);
        if ((float)$ra_res['monthly_fee'] > 0) {
            $agreed_fee = (float)$ra_res['monthly_fee'];
        }
    }
}

// 2. Secondary Source: If no active allotment found, check students table
if (empty($room_val) && !empty($receipt['student_room_no'])) {
    $room_val = trim($receipt['student_room_no']);
}
if (empty($bed_val) && !empty($receipt['student_bed_no'])) {
    $bed_val = trim((string)$receipt['student_bed_no']);
}

// 3. Fallback: Use snapshot on receipt (e.g. historical receipt for an exited student)
if (empty($room_val) && !empty($receipt['room_no'])) {
    $room_val = trim($receipt['room_no']);
}
if (empty($bed_val) && !empty($receipt['bed_no'])) {
    $bed_val = trim((string)$receipt['bed_no']);
}

$room_display = !empty($room_val) ? $room_val : 'N/A';
$bed_display = !empty($bed_val) ? $bed_val : 'N/A';

// --- Resolve Agreed Monthly Hostel Fee (₹/Month) ---
// Priority: 1) Active student agreed fee, 2) Active allotment fee, 3) Receipt monthly rate
if (!empty($receipt['student_monthly_fee']) && (float)$receipt['student_monthly_fee'] > 0) {
    $agreed_fee = (float)$receipt['student_monthly_fee'];
} elseif ($agreed_fee <= 0 && (float)$receipt['monthly_rate'] > 0) {
    $agreed_fee = (float)$receipt['monthly_rate'];
}

// Student display name: prefer student_name on receipt, fall back to current student profile name
$student_display_name = !empty($receipt['student_name']) ? $receipt['student_name'] : ($receipt['current_student_name'] ?? 'Student');

// Parse billing months breakdown table
$months_data = json_decode($receipt['billing_months_json'], true) ?: [];
$months_count = count($months_data);

// Dynamic density class depending on month count to guarantee single page
$density_class = 'density-normal';
if ($months_count > 6) {
    $density_class = 'density-compact';
} elseif ($months_count > 3) {
    $density_class = 'density-medium';
}

$page_title = "Receipt " . htmlspecialchars($receipt['receipt_no']) . " | Dnyanashree Girls Hostel";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-navy: #1a2a3a;
            --receipt-text: #222222;
            --receipt-muted: #555555;
            --receipt-border: #cccccc;
            --receipt-light: #f8f9fa;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: #e4e9f0;
            color: var(--receipt-text);
            margin: 0;
            padding: 25px 15px;
            font-size: 13px;
            line-height: 1.4;
        }

        /* Top Action Buttons (Hidden on Print) */
        .receipt-actions {
            max-width: 860px;
            margin: 0 auto 16px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        /* 📄 Compact Receipt Sheet Container */
        .receipt-card {
            width: 100%;
            max-width: 860px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #c9d2dc;
            border-radius: 8px;
            padding: 24px 28px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
            box-sizing: border-box;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        /* 1. Header with Improved Logo & Clean Alignment */
        .receipt-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 12px;
            border-bottom: 1.5px solid #222222;
            margin-bottom: 14px;
            gap: 20px;
        }
        .header-logo-container {
            flex: 0 0 auto;
            display: flex;
            align-items: center;
        }
        .header-logo {
            height: 64px;
            max-height: 68px;
            width: auto;
            max-width: 280px;
            object-fit: contain;
            display: block;
        }
        .header-details {
            text-align: right;
            flex: 1 1 auto;
        }
        .hostel-title {
            font-size: 1.15rem;
            font-weight: 800;
            color: #8b0000;
            letter-spacing: 0.5px;
            margin: 0 0 3px 0;
            line-height: 1.25;
            text-transform: uppercase;
        }
        .hostel-subinfo {
            font-size: 11.5px;
            color: #444444;
            line-height: 1.35;
            margin-bottom: 2px;
        }
        .hostel-contact {
            font-size: 12px;
            font-weight: 700;
            color: var(--primary-navy);
        }

        /* 2. Receipt Title & Uncramped Metadata Bar */
        .receipt-title-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f4f6f8;
            border: 1px solid #dce1e7;
            border-radius: 4px;
            padding: 8px 14px;
            margin-bottom: 14px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .title-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }
        .receipt-title-text {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.6px;
            color: var(--primary-navy);
            text-transform: uppercase;
            margin: 0;
        }
        .status-badge {
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 3px;
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            display: inline-flex;
            align-items: center;
        }
        .meta-group {
            display: flex;
            align-items: center;
            gap: 14px;
            font-size: 12px;
            flex-wrap: wrap;
        }
        .meta-item {
            color: #444444;
            white-space: nowrap;
        }
        .meta-item strong {
            color: #111111;
            font-weight: 700;
        }
        .meta-divider {
            color: #bcc3cb;
            font-weight: 300;
        }

        /* 3. Student Details 5-Field Clean Compact Grid */
        .student-details-grid {
            border: 1px solid #dce1e7;
            border-radius: 4px;
            padding: 10px 14px;
            margin-bottom: 14px;
            background: #ffffff;
        }
        .grid-row {
            display: flex;
            flex-wrap: wrap;
            row-gap: 8px;
        }
        .grid-col {
            display: flex;
            font-size: 12px;
            align-items: center;
        }
        .grid-col-half {
            flex: 0 0 50%;
            max-width: 50%;
        }
        .grid-col-third {
            flex: 0 0 33.333%;
            max-width: 33.333%;
        }
        .grid-label {
            color: var(--receipt-muted);
            font-weight: 500;
            margin-right: 6px;
            flex-shrink: 0;
        }
        .grid-value {
            font-weight: 600;
            color: var(--receipt-text);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* 4. Billing Month Breakdown Table */
        .table-section {
            margin-bottom: 14px;
        }
        .receipt-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
            margin-bottom: 0;
        }
        .receipt-table th, .receipt-table td {
            border: 1px solid #d5dbdb;
            padding: 6px 12px;
            vertical-align: middle;
        }
        .receipt-table thead th {
            background-color: #f1f4f8;
            font-weight: 700;
            color: #1a2a3a;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .receipt-table tfoot td {
            background-color: #fafbfc;
            font-weight: 700;
        }
        .receipt-table .col-sr { width: 5%; text-align: center; }
        .receipt-table .col-month { width: 45%; }
        .receipt-table .col-status { width: 20%; text-align: center; }
        .receipt-table .col-amount { width: 30%; text-align: right; }

        .month-name-strong {
            color: #111111;
            font-weight: 700;
            font-size: 12.5px;
        }
        .period-text {
            color: #555555;
            font-size: 11.5px;
            margin-left: 4px;
        }

        .table-paid-tag {
            font-size: 10px;
            font-weight: 700;
            color: #2e7d32;
            background-color: #e8f5e9;
            padding: 1px 8px;
            border-radius: 2px;
            border: 1px solid #c8e6c9;
            display: inline-block;
        }

        /* 5. Payment Details & Amount Highlight */
        .payment-summary-box {
            border: 1px solid #dce1e7;
            border-radius: 4px;
            padding: 9px 14px;
            margin-bottom: 14px;
            background: #fafbfc;
        }
        .payment-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        .payment-left {
            font-size: 12px;
            color: #333333;
            flex: 1 1 500px;
        }
        .payment-left-item {
            margin-bottom: 3px;
            line-height: 1.4;
        }
        .words-line {
            font-size: 11.5px;
            color: #1b5e20;
            font-weight: 600;
            margin-top: 3px;
        }
        .amount-highlight-card {
            border: 1.5px solid #2e7d32;
            background: #ffffff;
            border-radius: 4px;
            padding: 7px 16px;
            text-align: right;
            flex-shrink: 0;
        }
        .amount-highlight-label {
            font-size: 10px;
            font-weight: 700;
            color: #555555;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .amount-highlight-val {
            font-size: 17px;
            font-weight: 800;
            color: #1b5e20;
            line-height: 1.2;
        }

        /* 6. Signature Area */
        .signature-area {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            padding-top: 16px;
            border-top: 1px dashed #cccccc;
            margin-top: 4px;
        }
        .sign-block {
            text-align: center;
            min-width: 190px;
        }
        .sign-line {
            width: 100%;
            height: 1px;
            background: #555555;
            margin-bottom: 5px;
        }
        .sign-title {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--receipt-text);
        }
        .sign-sub {
            font-size: 10.5px;
            color: var(--receipt-muted);
        }

        /* 🌟 DYNAMIC DENSITY RULES (Automatically scales down if many months) */
        .density-compact .receipt-table th, 
        .density-compact .receipt-table td {
            padding: 3.5px 8px;
            font-size: 11px;
        }
        .density-compact .student-details-grid {
            padding: 6px 10px;
            margin-bottom: 8px;
        }
        .density-compact .receipt-title-bar {
            padding: 6px 10px;
            margin-bottom: 8px;
        }
        .density-compact .payment-summary-box {
            padding: 6px 10px;
            margin-bottom: 10px;
        }
        .density-compact .signature-area {
            padding-top: 10px;
        }

        .density-medium .receipt-table th,
        .density-medium .receipt-table td {
            padding: 4.5px 9px;
            font-size: 12px;
        }

        /* 🖨️ STRICT SINGLE PAGE A4 PRINT CSS */
        @page {
            size: A4 portrait;
            margin: 8mm 10mm;
        }

        @media print {
            html, body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                color: #000000 !important;
                font-size: 12px !important;
            }

            .receipt-actions, .no-print {
                display: none !important;
            }

            .receipt-card {
                border: 1px solid #333333 !important;
                box-shadow: none !important;
                padding: 10mm 12mm !important;
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                page-break-after: avoid !important;
                overflow: hidden !important;
            }

            .hostel-title {
                color: #000000 !important;
            }

            .status-badge, .table-paid-tag {
                border: 1px solid #333333 !important;
                color: #000000 !important;
                background: #f0f0f0 !important;
            }

            .receipt-table th {
                background-color: #f2f2f2 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .amount-highlight-card {
                border: 1.5px solid #000000 !important;
            }

            .amount-highlight-val {
                color: #000000 !important;
            }
        }
    </style>
</head>
<body>

<!-- Non-printable Top Actions Bar -->
<div class="receipt-actions no-print">
    <div>
        <?php if ($is_student && !$is_admin): ?>
            <a href="student-invoices.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Back to Payment History
            </a>
        <?php else: ?>
            <a href="payment-receipts.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Back to Receipts
            </a>
            <a href="admin-dashboard.php" class="btn btn-outline-primary btn-sm rounded-pill px-3 ms-2">
                <i class="bi bi-speedometer2 me-1"></i> Dashboard
            </a>
        <?php endif; ?>
    </div>
    <div>
        <button onclick="window.print()" class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm fw-bold">
            <i class="bi bi-printer me-1"></i> Print / Save as PDF
        </button>
    </div>
</div>

<!-- 📄 Main Compact A4 Single-Page Receipt Sheet -->
<div class="receipt-card <?= $density_class ?>">

    <!-- 1. Header with Horizontal Logo (left) & Official Details (right) -->
    <header class="receipt-header">
        <div class="header-logo-container">
            <img src="assets/img/dnyanashree_logo_horizontal.jpg" 
                 onerror="this.src='assets/img/logo.png';" 
                 alt="Dnyanashree Girls Hostel Logo" 
                 class="header-logo">
        </div>
        <div class="header-details">
            <h1 class="hostel-title">DNYANASHREE GIRLS HOSTEL & ACADEMICS</h1>
            <div class="hostel-subinfo">Sara Raaj Nagar, Garkheda, Chhatrapati Sambhajinagar, Maharashtra – 431009</div>
            <div class="hostel-contact"><i class="bi bi-telephone-fill me-1" style="font-size:10.5px;"></i>Contact: 94230 24077</div>
        </div>
    </header>

    <!-- 2. Receipt Title & Uncramped Metadata Bar -->
    <div class="receipt-title-bar">
        <div class="title-left">
            <span class="receipt-title-text">HOSTEL FEE PAYMENT RECEIPT</span>
            <span class="status-badge"><i class="bi bi-check-circle-fill me-1" style="font-size:9.5px;"></i>PAYMENT APPROVED</span>
        </div>
        <div class="meta-group">
            <div class="meta-item">Receipt No: <strong><?= htmlspecialchars($receipt['receipt_no']) ?></strong></div>
            <div class="meta-divider">|</div>
            <div class="meta-item">Receipt Date: <strong><?= formatUIDate($receipt['approval_date'] ?: $receipt['created_at']) ?></strong></div>
            <div class="meta-divider">|</div>
            <div class="meta-item">Payment Date: <strong><?= formatUIDate($receipt['payment_date']) ?></strong></div>
        </div>
    </div>

    <!-- 3. Student Details (Compact 5-Field Clean Grid) -->
    <div class="student-details-grid">
        <div class="grid-row">
            <div class="grid-col grid-col-half">
                <span class="grid-label">Student Name:</span>
                <span class="grid-value text-uppercase fw-bold"><?= htmlspecialchars($student_display_name) ?></span>
            </div>
            <div class="grid-col grid-col-half">
                <span class="grid-label">Student / App ID:</span>
                <span class="grid-value font-monospace"><?= htmlspecialchars($receipt['application_no'] ?: ('STU-' . $receipt['student_id'])) ?></span>
            </div>
            <div class="grid-col grid-col-third">
                <span class="grid-label">Room Number:</span>
                <span class="grid-value fw-bold text-dark"><?= htmlspecialchars($room_display) ?></span>
            </div>
            <div class="grid-col grid-col-third">
                <span class="grid-label">Bed Number:</span>
                <span class="grid-value fw-bold text-primary"><?= htmlspecialchars($bed_display) ?></span>
            </div>
            <div class="grid-col grid-col-third">
                <span class="grid-label">Monthly Hostel Fee:</span>
                <span class="grid-value fw-semibold">₹ <?= number_format($agreed_fee, 2) ?></span>
            </div>
        </div>
    </div>

    <!-- 4. Billing Month Breakdown Table (Most Important) -->
    <div class="table-section">
        <table class="receipt-table">
            <thead>
                <tr>
                    <th class="col-sr">#</th>
                    <th class="col-month">Billing Month & Cycle Period</th>
                    <th class="col-status">Status</th>
                    <th class="col-amount">Monthly Fee (₹)</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $sr = 1;
                $calc_total = 0;
                if (!empty($months_data)):
                    foreach ($months_data as $m): 
                        $m_fee = (float)($m['fee_amount'] ?? $receipt['monthly_rate']);
                        $calc_total += $m_fee;
                        $period_text = !empty($m['period']) ? ' (' . htmlspecialchars($m['period']) . ')' : '';
                ?>
                    <tr>
                        <td class="col-sr"><?= $sr ?></td>
                        <td class="col-month">
                            <span class="month-name-strong"><?= htmlspecialchars($m['month_name'] ?? ('Month ' . ($m['month_number'] ?? $sr))) ?></span>
                            <span class="period-text"><?= $period_text ?></span>
                        </td>
                        <td class="col-status"><span class="table-paid-tag">PAID</span></td>
                        <td class="col-amount">₹ <?= number_format($m_fee, 2) ?></td>
                    </tr>
                <?php 
                    $sr++;
                    endforeach;
                else: 
                ?>
                    <tr>
                        <td class="col-sr">1</td>
                        <td class="col-month"><span class="month-name-strong">Hostel Monthly Fee</span></td>
                        <td class="col-status"><span class="table-paid-tag">PAID</span></td>
                        <td class="col-amount">₹ <?= number_format($receipt['total_amount'], 2) ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" style="text-align: right; font-weight: 700;">Total Fee Amount:</td>
                    <td class="col-status"><span class="table-paid-tag">PAID</span></td>
                    <td class="col-amount" style="font-weight: 800; font-size: 13px;">₹ <?= number_format($receipt['total_amount'], 2) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <!-- 5. Payment Details Summary Box -->
    <div class="payment-summary-box">
        <div class="payment-row">
            <div class="payment-left">
                <div class="payment-left-item">
                    <span>Payment Mode: <strong><?= htmlspecialchars($receipt['payment_mode']) ?></strong></span>
                    <?php if (!empty($receipt['transaction_reference'])): ?>
                        <span class="ms-3">Transaction Ref / UTR: <strong class="font-monospace text-primary"><?= htmlspecialchars($receipt['transaction_reference']) ?></strong></span>
                    <?php endif; ?>
                    <span class="ms-3">Approved By: <strong><?= htmlspecialchars($receipt['approved_by_name'] ?: 'Hostel Administrator') ?></strong></span>
                </div>
                <div class="words-line">
                    Amount in Words: <?= htmlspecialchars($receipt['amount_in_words'] ?: amountInWords($receipt['total_amount'])) ?>
                </div>
                <?php if (!empty($receipt['notes'])): ?>
                    <div class="text-muted small mt-1" style="font-size:11px;">
                        Remarks: <?= htmlspecialchars($receipt['notes']) ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Prominent Amount Highlight Card -->
            <div class="amount-highlight-card">
                <div class="amount-highlight-label">Total Amount Received</div>
                <div class="amount-highlight-val">₹ <?= number_format($receipt['total_amount'], 2) ?></div>
            </div>
        </div>
    </div>

    <!-- 6. Compact Signatures Area -->
    <footer class="signature-area">
        <div class="sign-block" style="text-align:left;">
            <div class="sign-line"></div>
            <div class="sign-title">Student / Payer Acknowledgement</div>
            <div class="sign-sub">Signature of Student / Guardian</div>
        </div>
        <div class="sign-block" style="text-align:right;">
            <div class="sign-line"></div>
            <div class="sign-title">Authorized Signatory</div>
            <div class="sign-sub">Dnyanashree Girls Hostel & Academics</div>
        </div>
    </footer>

</div>

</body>
</html>
