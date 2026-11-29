<?php
session_start();
include 'includes/config.php'; 

// --- 1. Security Check (Allow admin, superadmin, warden) ---
$allowed_roles = ['admin', 'superadmin', 'warden'];

if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Monthly Mess Invoice | Dnyanashree Girls Hostel";
$message = "";
$message_type = "";

// --- Input Variables ---
$current_month = date('Y-m');
$selected_month = $_GET['month'] ?? $current_month;
$selected_mess_id = $_GET['mess_id'] ?? null;

// Calculate start and end dates for the selected month
$start_date = date('Y-m-01', strtotime($selected_month));
$end_date = date('Y-m-t', strtotime($selected_month));
$month_name = date('F Y', strtotime($selected_month));

// Calculate total days in the month for cost division
$total_days_in_month = cal_days_in_month(CAL_GREGORIAN, date('m', strtotime($selected_month)), date('Y', strtotime($selected_month)));

// Assuming Hostel/Site details are available
$site_name = $site_name ?? 'Dnyanashree Girls Hostel & Academics';
$site_address = $site_address ?? 'Plot No - 04 N S 1 Sector F Shivajinagar, Garkheda Parisar, Chatrapati Sambhaji Nagar - 431009';
$site_logo = 'assets/img/logo.png'; // Update path if necessary

// --- Helper function for Amount in Words ---
if (!function_exists('amount_in_words')) {
function amount_in_words($amount){
    $amount = (float) $amount;
    if($amount <= 0) return 'Zero only';
    // Use IN_ locale for Indian numbering (e.g., Lakh, Crore) if possible
    if(class_exists('NumberFormatter')){
        try {
            $fmt = new NumberFormatter('en_IN', NumberFormatter::SPELLOUT);
            $words = $fmt->format($amount);
            if($words !== false) return ucfirst($words) . ' only';
        } catch(Throwable $e){
             // Fallback if formatting fails
        }
    }
    // Fallback if NumberFormatter is not available
    // NOTE: For proper production, a robust library should be included here.
    return number_format($amount, 2) . ' only (Fallback)';
}
}


// 1. Fetch active Mess List
$mess_list_sql = "SELECT id, mess_name, monthly_cost, final_cost FROM mess_list WHERE status = 'active' ORDER BY mess_name";
$mess_list_res = $conn->query($mess_list_sql);
$active_messes = [];
if ($mess_list_res) {
    while ($row = $mess_list_res->fetch_assoc()) {
        $active_messes[$row['id']] = $row;
    }
    $mess_list_res->free();
}

// Set default mess if none selected
if (empty($selected_mess_id) && !empty($active_messes)) {
    $selected_mess_id = array_key_first($active_messes);
}

$current_mess_details = $active_messes[$selected_mess_id] ?? null;
$bill_data = [];

/* -------------------------------------------------------------------------- */
/* Bill Generation Logic (Attendance & Cost Calculation)                      */
/* -------------------------------------------------------------------------- */

if ($selected_mess_id && $current_mess_details) {
    $monthly_cost = $current_mess_details['monthly_cost'];
    $final_cost = $current_mess_details['final_cost'];
    
    // Calculate daily rate based on final cost and total days in month
    $cost_per_day = round($final_cost / $total_days_in_month, 2);
    
    // 2. Fetch Attendance and Student Details for billing
    $billing_sql = "
        SELECT 
            s.full_name,
            s.application_no,
            ma.id AS allocation_id,
            ma.allocated_at,
            ml.mess_name,
            
            -- Get total meals present
            SUM(CASE WHEN mat.status = 'P' THEN 1 ELSE 0 END) AS total_meals_taken,
            
            -- Get individual meal counts
            SUM(CASE WHEN mat.meal_type = 'B' AND mat.status = 'P' THEN 1 ELSE 0 END) AS count_breakfast,
            SUM(CASE WHEN mat.meal_type = 'L' AND mat.status = 'P' THEN 1 ELSE 0 END) AS count_lunch,
            SUM(CASE WHEN mat.meal_type = 'D' AND mat.status = 'P' THEN 1 ELSE 0 END) AS count_dinner

        FROM mess_allocations ma
        JOIN students s ON s.id = ma.student_id
        JOIN mess_list ml ON ml.id = ma.mess_id
        LEFT JOIN mess_attendance mat ON mat.allocation_id = ma.id 
                                      AND mat.record_date BETWEEN ? AND ?
        WHERE 
            ma.mess_id = ? 
            AND ma.status = 'active'
        GROUP BY ma.id
        ORDER BY s.full_name
    ";

    // Use Prepared Statement for safety and efficiency
    $stmt_bill = $conn->prepare($billing_sql);

    if ($stmt_bill && $stmt_bill->bind_param("ssi", $start_date, $end_date, $selected_mess_id) && $stmt_bill->execute()) {
        $bill_result = $stmt_bill->get_result();
        
        while ($row = $bill_result->fetch_assoc()) {
            
            // Calculate Days Present (Total meals / 3, rounded up for part-days)
            // This is crucial: it converts meal count back to billed days.
            $days_present = ceil($row['total_meals_taken'] / 3); 
            
            // Calculate Bill Amount: Days Present * Daily Rate
            $final_amount_calc = $days_present * $cost_per_day; 

            // Prepare data for rendering and JavaScript
            $row['calculated_amount'] = number_format($final_amount_calc, 2, '.', ''); 
            $row['cost_per_day'] = number_format($cost_per_day, 2, '.', '');
            $row['days_present'] = $days_present;
            
            // Get the amount in words for this specific student/amount
            $row['amount_in_words'] = amount_in_words($final_amount_calc);

            $bill_data[] = $row;
        }
        $bill_result->free();
        $stmt_bill->close();
    } else {
        $message = "Error fetching billing data: " . $conn->error;
        $message_type = "danger";
    }
}


include 'includes/header.php'; // Assuming admin header is included
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css"/>
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.bootstrap5.min.css"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
/* Custom layout styles */
.content-area {
    min-height: calc(100vh - 70px);
    margin-left: var(--sidebar-current-width, 260px);
    padding: 40px 30px 20px 30px;
    max-width: calc(100% - var(--sidebar-current-width, 260px));
    box-sizing: border-box;
}
@media (max-width: 768px){
    .content-area { margin-left:0 !important; max-width:100% !important; width:100% !important; padding:80px 16px 90px 16px; }
}

/* --- Invoice Print Styles (For Modal Preview and Print) --- */
.printable-invoice { 
    background:#fff; 
    border:1px solid #e6e9ef; 
    border-radius:6px; 
    padding:1.5rem 2rem; /* Increased padding for better look */
    color:#222; 
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial; 
    box-shadow:0 2px 8px rgba(18,38,63,.06);
    max-width: 800px; 
    margin: 0 auto;
}
.printable-invoice .invoice-header {
    text-align:center; 
    border-bottom:2px solid #0f172a; 
    padding-bottom:1rem; 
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
    display:none; /* IMPORTANT: Initially hidden on screen */
}
/* --- End Invoice Print Styles --- */


/* Print styles (Crucial for print-only view) */
@media print {
    body * { visibility: hidden !important; }
    .printable-invoice, .printable-invoice * { visibility: visible !important; }
    html, body {
        margin: 0 !important;
        padding: 0 !important;
        height: auto !important;
        overflow: visible !important;
        background: #fff !important;
    }
    .printable-invoice {
        position: static !important;
        width: 100% !important;
        max-width: none !important;
        margin: 0 auto !important;
        padding: 10mm !important; /* Add standard print margin */
        border: none !important;
        box-shadow: none !important;
    }
    .invoice-header { margin-top:0 !important; } 
    .bank-details { display:block !important; } /* Show Bank Details ONLY on print */
    .no-print { display: none !important; }
    /* You may need to specify page size for correct scaling */
    @page { size: A4 portrait; margin: 10mm; } 
}
</style>

<div class="content-area">
    <div class="card shadow">
        <div class="card-body p-4">
            <h2 class="fw-bold text-center mb-4 no-print"><i class="bi bi-receipt-cutoff text-warning me-2"></i> Monthly Mess Invoice Generation</h2>
            
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show no-print" role="alert">
                    <?= htmlspecialchars($message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="p-3 mb-4 border rounded bg-light no-print">
                <form method="GET" action="" class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label for="month-selector" class="form-label">Select Billing Month</label>
                        <input type="month" class="form-control" id="month-selector" name="month" 
                               value="<?= htmlspecialchars($selected_month) ?>" max="<?= $current_month ?>" required>
                    </div>
                    <div class="col-md-5">
                        <label for="mess-selector" class="form-label">Select Mess Service</label>
                        <select class="form-select" id="mess-selector" name="mess_id" required>
                            <option value="">Choose Mess...</option>
                            <?php foreach ($active_messes as $id => $details): ?>
                                <option value="<?= $id ?>" <?= ($selected_mess_id == $id) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($details['mess_name']) ?> (₹<?= number_format($details['final_cost'], 2) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-calculator"></i> Generate Bill
                        </button>
                    </div>
                </form>
            </div>

            <?php if ($current_mess_details): ?>
                <h4 class="mt-4 mb-3 text-secondary text-center no-print">
                    Invoice Report for: 
                    <span class="text-primary"><?= htmlspecialchars($current_mess_details['mess_name']) ?></span> 
                    <span class="ms-2 badge bg-dark"><?= $month_name ?></span>
                </h4>
                
                <p class="text-center text-muted no-print">
                    Base Cost: ₹<?= number_format($current_mess_details['final_cost'], 2) ?> (Approx. daily rate: ₹<?= number_format($cost_per_day, 2) ?>)
                </p>

                <?php if (!empty($bill_data)): ?>
                    <div class="table-responsive">
                        <table id="invoiceTable" class="table table-striped table-hover align-middle mb-0 w-100">
                            <thead class="table-dark">
                                <tr>
                                    <th>#</th>
                                    <th>Student Name</th>
                                    <th>Alloc ID</th>
                                    <th class="text-center">Days Present</th>
                                    <th class="text-center">Total Meals (B/L/D)</th>
                                    <th class="text-end">Calculated Bill (₹)</th>
                                    <th class="no-print">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $i = 1;
                                foreach($bill_data as $bill):
                                ?>
                                    <tr>
                                        <td><?= $i ?></td>
                                        <td>
                                            <?= htmlspecialchars($bill['full_name']) ?>
                                            <small class="text-muted d-block">App No: <?= htmlspecialchars($bill['application_no']) ?></small>
                                        </td>
                                        <td><?= $bill['allocation_id'] ?></td>
                                        <td class="text-center" data-sort="<?= $bill['days_present'] ?>">
                                            <span class="badge bg-success"><?= $bill['days_present'] ?></span>
                                        </td>
                                        <td class="text-center text-muted small">
                                            B:<?= $bill['count_breakfast'] ?> / L:<?= $bill['count_lunch'] ?> / D:<?= $bill['count_dinner'] ?>
                                        </td>
                                        <td class="text-end fw-bold text-primary" data-sort="<?= $bill['calculated_amount'] ?>">
                                            ₹<?= htmlspecialchars($bill['calculated_amount']) ?>
                                        </td>
                                        <td class="no-print">
                                            <button class="btn btn-sm btn-outline-info print-single-btn" 
                                                    data-details='<?= htmlspecialchars(json_encode($bill + $current_mess_details + ['month_name' => $month_name, 'site_name' => $site_name, 'site_address' => $site_address, 'site_logo' => $site_logo, 'total_days_in_month' => $total_days_in_month]), ENT_QUOTES, 'UTF-8') ?>'>
                                                <i class="bi bi-printer"></i> Print Bill
                                            </button>
                                        </td>
                                    </tr>
                                <?php
                                $i++;
                                endforeach;
                                ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning text-center mt-4 no-print">
                        <i class="bi bi-exclamation-triangle-fill"></i> No attendance records found for active students in **<?= htmlspecialchars($current_mess_details['mess_name']) ?>** during **<?= $month_name ?>**.
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <div class="alert alert-info text-center mt-4 no-print">
                    <i class="bi bi-info-circle-fill"></i> Please select a **Billing Month** and a **Mess Service** to generate the invoice report.
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<div class="modal fade" id="invoiceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title">Print Invoice Preview</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-0">
        <div id="invoiceContent" class="printable-invoice">
        </div>
      </div>
      <div class="modal-footer no-print">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-success" onclick="printInvoice()">
            <i class="bi bi-printer"></i> Print Final Invoice
        </button>
      </div>
    </div>
  </div>
</div>

<div class="footer-fixed">
    <?php include 'includes/footer.php'; ?>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

<script>
/**
 * Global function to handle printing from the modal by opening a new window 
 * and injecting the content and print-specific styles.
 */
function printInvoice() {
    // 1. Clone the invoice content (to avoid modifying the original DOM)
    let contentNode = document.getElementById('invoiceContent').cloneNode(true);

    // 2. Get all print-specific styles from the current document
    let styles = '';
    // Look for both <style> tags and <link> tags (for bootstrap/datatables)
    $('style, link[rel="stylesheet"]').each(function() {
        if ($(this).is('style')) {
            styles += $(this).html();
        } else if ($(this).attr('href')) {
             // For simplicity, we assume all necessary styles are internal 
             // or handle external loading robustly. For now, we only inject internal styles.
        }
    });
    
    // 3. Open a new window and write the document structure
    let printWindow = window.open('', '', 'height=700,width=800');
    printWindow.document.write('<html><head><title>Mess Bill</title>');
    // Inject required CDN links and internal styles for a complete print output
    printWindow.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">');
    printWindow.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">');
    printWindow.document.write('<style>' + styles + '</style>'); // Inject internal CSS
    printWindow.document.write('</head><body>');
    printWindow.document.write(contentNode.outerHTML);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    
    // 4. Wait for content to load, then trigger print
    setTimeout(() => {
        printWindow.print();
        printWindow.close(); 
    }, 500); // Small delay to ensure styles apply
}

$(document).ready(function(){
    // 1. Initialize DataTables
    $('#invoiceTable').DataTable({
        dom: 'Bfrtip',
        buttons: [
            {
                extend: 'excel',
                title: 'Mess Invoice Report - <?= htmlspecialchars($current_mess_details['mess_name'] ?? '') ?> (<?= $month_name ?>)',
                // Export only relevant columns (excluding actions)
                exportOptions: { columns: [0, 1, 2, 3, 4, 5] } 
            },
            {
                extend: 'print',
                title: 'Mess Invoice Report - <?= htmlspecialchars($current_mess_details['mess_name'] ?? '') ?> (<?= $month_name ?>)',
                // Export only core columns for a summary print
                exportOptions: { columns: [0, 1, 3, 5] } 
            }
        ],
        paging: true,
        ordering: true,
        responsive: true,
        scrollX: false,
        columnDefs: [
            { targets: -1, orderable: false, searchable: false }
        ]
    });
    
    // 2. Handle Individual Print Button Click to generate and display the invoice
    $('#invoiceTable tbody').on('click', '.print-single-btn', function(){
        // Data is passed securely via data-details attribute (JSON encoded in PHP)
        const details = $(this).data('details');
        
        const totalAmount = parseFloat(details.calculated_amount);
        const amountWords = details.amount_in_words; // Already generated by PHP
        
        const dateNow = new Date().toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
        const timeNow = new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });

        // --- HTML STRUCTURE for the Printable Invoice (injected into the Modal) ---
        let html = `
            <div class="printable-invoice">
                <div class="invoice-header">
                    <img src="${details.site_logo}" alt="Logo">
                    <h3 class="mt-2 mb-1 fw-bold text-uppercase">${details.site_name}</h3>
                    <p class="mb-0" style="color:#374151; font-size: 0.9rem;">${details.site_address}</p>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-top:1.5rem; margin-bottom:1.5rem;">
                    <div><h5 style="font-weight:bold; color:#0f172a;">Mess Invoice / Bill</h5></div>
                    <div style="text-align:right;">
                        <div style="font-size: 0.9rem;"><strong>Bill ID #</strong> M-${details.allocation_id}-${details.month_name.split(' ')[0]}</div>
                        <div style="font-size: 0.9rem;">Date: ${dateNow}, ${timeNow}</div>
                    </div>
                </div>

                <div style="display:flex; justify-content:space-between; margin-bottom:1.5rem; border:1px solid #e6e9ef; padding:1rem; border-radius:6px;">
                    <div style="width:60%;">
                        <h6 style="margin-bottom:.5rem; font-weight:600; color:#475569;">Student Details (Bill To)</h6>
                        <strong>${details.full_name}</strong><br>
                        <span style="font-size: 0.9rem;">App No: ${details.application_no}</span><br>
                        <span style="font-size: 0.9rem;">Mess Allocated: ${details.mess_name}</span>
                    </div>
                    <div style="width:40%; text-align:right;">
                        <h6 style="margin-bottom:.5rem; font-weight:600; color:#475569;">Billing Period</h6>
                        <div style="font-size:1.5rem; font-weight:800; color:#111827;">${details.month_name}</div>
                    </div>
                </div>

                <table class="invoice-table">
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th style="text-align:center;">Days</th>
                            <th style="text-align:right;">Rate (₹)</th>
                            <th style="text-align:right;">Amount (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                Monthly Mess Charges (Attendance Based)<br>
                                <span class="small text-muted">Billed Days: ${details.days_present} of ${details.total_days_in_month}</span>
                            </td>
                            <td style="text-align:center;">${details.days_present}</td>
                            <td style="text-align:right;">${parseFloat(details.cost_per_day).toFixed(2)}</td>
                            <td style="text-align:right; font-weight:600;">${totalAmount.toFixed(2)}</td>
                        </tr>
                        <tr>
                            <td colspan="4" class="p-0">
                                <table class="table table-sm table-borderless mb-0" style="font-size: 0.8rem; border-top: 1px dashed #e6e9ef;">
                                    <tr>
                                        <td style="width: 25%;" class="small text-muted">Breakfast: ${details.count_breakfast}</td>
                                        <td style="width: 25%;" class="small text-muted">Lunch: ${details.count_lunch}</td>
                                        <td style="width: 25%;" class="small text-muted">Dinner: ${details.count_dinner}</td>
                                        <td style="width: 25%;"></td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div class="totals mt-3">
                    <table class="totals-table">
                        <tr><td>Subtotal</td><td style="text-align:right;">₹ ${totalAmount.toFixed(2)}</td></tr>
                        <tr><td>Discount</td><td style="text-align:right;">₹ 0.00</td></tr>
                        <tr class="total-row"><td>Total Due</td><td style="text-align:right; color:#1e40af;">₹ ${totalAmount.toFixed(2)}</td></tr>
                    </table>
                </div>

                <div class="amount-words mt-3">
                    <strong>Amount in words:</strong> ${amountWords}
                </div>

                <div class="invoice-footer mt-5">
                    <div style="max-width:60%;">
                        <small style="color:#6b7280;">Note: This is an attendance-based bill. Payment is due immediately.</small>
                        <div class="bank-details">
                            <strong>Account Details:</strong><br>
                            Bank Name: HDFC Bank<br>
                            Account No: XXXXXX012<br>
                            IFSC Code: HDFC000XXXX<br>
                            UPI ID: dnyanashree@hdfcbank
                        </div>
                    </div>
                    <div class="signature text-end">
                        <div class="line">For ${details.site_name}</div>
                    </div>
                </div>

            </div>
        `;

        $('#invoiceContent').html(html);
        const invoiceModal = new bootstrap.Modal(document.getElementById('invoiceModal'));
        invoiceModal.show();
    });
});
</script>