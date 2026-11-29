<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include 'includes/config.php';
include_once 'includes/functions.php';

// --- Security Check ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Payment Receipts | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- Filters ---
$filter_from = $_GET['from_date'] ?? date('Y-m-01');
$filter_to = $_GET['to_date'] ?? date('Y-m-t');
$filter_method = $_GET['payment_method'] ?? '';
$filter_student = $_GET['student_name'] ?? '';

// validate dates (fallback to defaults if invalid)
if (!function_exists('valid_date')) {
    function valid_date($d){
        $dt = DateTime::createFromFormat('Y-m-d', $d);
        return $dt && $dt->format('Y-m-d') === $d;
    }
}
if (!valid_date($filter_from)) $filter_from = date('Y-m-01');
if (!valid_date($filter_to)) $filter_to = date('Y-m-t');

// --- Queries (UNION) ---
$q_fees = "SELECT f.id AS receipt_id, 'Fees' AS type, s.full_name AS student_name, f.paid_amount AS amount,
f.payment_method, f.transaction_reference AS txn_ref, f.admin_name, f.description, f.created_at
FROM fees f LEFT JOIN students s ON f.student_id = s.id
WHERE DATE(f.created_at) BETWEEN ? AND ?";

$q_income = "SELECT i.id AS receipt_id, 'Other Income' AS type, i.source AS student_name, i.amount,
i.payment_method, i.transaction_reference AS txn_ref, i.admin_name, i.description, i.created_at
FROM income i WHERE DATE(i.created_at) BETWEEN ? AND ?";

$q_expense = "SELECT e.id AS receipt_id, 'Expense' AS type, e.category AS student_name, e.amount,
e.payment_method, e.transaction_reference AS txn_ref, e.admin_name, e.description, e.created_at
FROM expenses e WHERE DATE(e.created_at) BETWEEN ? AND ?";

$q_payroll = "SELECT sp.payroll_id AS receipt_id, 'Staff Payroll' AS type, st.name AS student_name, sp.net_payable AS amount,
sp.payment_method, '' AS txn_ref, 'System' AS admin_name, CONCAT('Salary for ', sp.pay_month) AS description, sp.payment_date AS created_at
FROM staff_payroll sp LEFT JOIN hostel_staff st ON sp.staff_id = st.id
WHERE DATE(sp.payment_date) BETWEEN ? AND ?";

// wrap union and apply optional filters server-side
$sql = "SELECT * FROM ( ($q_fees) UNION ALL ($q_income) UNION ALL ($q_expense) UNION ALL ($q_payroll) ) AS all_receipts WHERE 1=1";

$params = [];
$types = "";

// push date params for each subquery (4 * from/to)
for ($i = 0; $i < 4; $i++) {
    $params[] = $filter_from;
    $params[] = $filter_to;
    $types .= "ss";
}

// optional filters
if ($filter_method !== '') {
    $sql .= " AND all_receipts.payment_method = ?";
    $params[] = $filter_method;
    $types .= "s";
}
if ($filter_student !== '') {
    $sql .= " AND all_receipts.student_name LIKE ?";
    $params[] = "%{$filter_student}%";
    $types .= "s";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if ($stmt === false) {
    // prepare error: fallback to empty receipts
    $receipts = [];
} else {
    // bind params dynamically
    if (count($params) > 0) {
        // mysqli bind_param requires references
        $bind_names[] = $types;
        for ($i = 0; $i < count($params); $i++) {
            $bind_names[] = &$params[$i];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_names);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $receipts = [];
    while ($r = $result->fetch_assoc()) $receipts[] = $r;
    $stmt->close();
}

// --- Query Official Fee Receipts (fee_receipts) ---
$fr_sql = "
    SELECT fr.*, s.application_no, s.contact
    FROM fee_receipts fr
    LEFT JOIN students s ON fr.student_id = s.id
    WHERE 1=1
";
$fr_params = [];
$fr_types = "";

if ($filter_from !== '' && $filter_to !== '') {
    $fr_sql .= " AND DATE(fr.payment_date) BETWEEN ? AND ?";
    $fr_params[] = $filter_from;
    $fr_params[] = $filter_to;
    $fr_types .= "ss";
}
if ($filter_method !== '') {
    $fr_sql .= " AND fr.payment_mode LIKE ?";
    $fr_params[] = "%{$filter_method}%";
    $fr_types .= "s";
}
if ($filter_student !== '') {
    $fr_sql .= " AND (fr.student_name LIKE ? OR fr.receipt_no LIKE ?)";
    $fr_params[] = "%{$filter_student}%";
    $fr_params[] = "%{$filter_student}%";
    $fr_types .= "ss";
}
$fr_sql .= " ORDER BY fr.id DESC";

$stmt_fr = $conn->prepare($fr_sql);
$official_receipts = [];
if ($stmt_fr) {
    if (!empty($fr_params)) {
        $bind_fr = [$fr_types];
        for ($k = 0; $k < count($fr_params); $k++) {
            $bind_fr[] = &$fr_params[$k];
        }
        call_user_func_array([$stmt_fr, 'bind_param'], $bind_fr);
    }
    $stmt_fr->execute();
    $res_fr = $stmt_fr->get_result();
    while ($fro = $res_fr->fetch_assoc()) {
        $official_receipts[] = $fro;
    }
    $stmt_fr->close();
}
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.5/css/dataTables.bootstrap5.min.css"/>
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.bootstrap5.min.css"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<div class="container-fluid mt-3">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4">
            <h4 class="mb-3">📄 Payment Receipts</h4>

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
                            <label class="form-label">Payment Method</label>
                            <select name="payment_method" class="form-select">
                                <option value="">All</option>
                                <option value="Cash" <?= $filter_method=='Cash'?'selected':'' ?>>Cash</option>
                                <option value="Online" <?= $filter_method=='Online'?'selected':'' ?>>Online/UPI</option>
                                <option value="Bank Transfer" <?= $filter_method=='Bank Transfer'?'selected':'' ?>>Bank Transfer</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Search Student / Receipt #</label>
                            <input type="text" name="student_name" value="<?= htmlspecialchars($filter_student) ?>" class="form-control" placeholder="Student name or HST-REC-...">
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
                            <a href="payment-receipts.php" class="btn btn-secondary"><i class="bi bi-arrow-clockwise me-1"></i>Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- TABS NAVIGATION -->
            <ul class="nav nav-pills mb-3" id="receiptTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-bold" id="official-tab" data-bs-toggle="pill" data-bs-target="#officialTabContent" type="button" role="tab">
                        <i class="bi bi-patch-check-fill text-success me-1"></i> Official Hostel Fee Receipts (<?= count($official_receipts) ?>)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold" id="all-tab" data-bs-toggle="pill" data-bs-target="#allTabContent" type="button" role="tab">
                        <i class="bi bi-journal-text me-1"></i> Combined Cash & Accounts Ledger (<?= count($receipts) ?>)
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="receiptTabContents">
                <!-- TAB 1: OFFICIAL HOSTEL FEE RECEIPTS -->
                <div class="tab-pane fade show active" id="officialTabContent" role="tabpanel">
                    <div class="card shadow-sm border-0 rounded-3 mb-4">
                        <div class="card-body p-0 table-responsive">
                            <table class="table table-hover table-striped align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>#</th>
                                        <th>Receipt No</th>
                                        <th>Student Details</th>
                                        <th>Unit</th>
                                        <th>Billing Months Covered</th>
                                        <th>Amount (₹)</th>
                                        <th>Payment Mode & Ref</th>
                                        <th>Date</th>
                                        <th>Approved By</th>
                                        <th class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($official_receipts)): ?>
                                        <tr>
                                            <td colspan="10" class="text-center py-4 text-muted">
                                                <i class="bi bi-receipt text-muted fs-3 d-block mb-1"></i>
                                                No official hostel fee receipts found for the selected criteria.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php $oi = 1; foreach ($official_receipts as $ofrec): 
                                            $m_breakdown = json_decode($ofrec['billing_months_json'], true) ?: [];
                                            $m_list = [];
                                            if (!empty($m_breakdown)) {
                                                foreach ($m_breakdown as $mb) {
                                                    $m_list[] = $mb['month_name'] ?? ('Month ' . ($mb['month_number'] ?? ''));
                                                }
                                            }
                                            $months_str = !empty($m_list) ? implode(', ', $m_list) : '-';
                                        ?>
                                            <tr>
                                                <td><?= $oi++ ?></td>
                                                <td>
                                                    <a href="view-receipt.php?receipt_no=<?= urlencode($ofrec['receipt_no']) ?>" target="_blank" class="fw-bold text-primary font-monospace text-decoration-none">
                                                        <?= htmlspecialchars($ofrec['receipt_no']) ?>
                                                    </a>
                                                </td>
                                                <td>
                                                    <strong class="text-dark"><?= htmlspecialchars($ofrec['student_name']) ?></strong>
                                                    <?php if (!empty($ofrec['application_no'])): ?>
                                                        <small class="d-block text-muted"><?= htmlspecialchars($ofrec['application_no']) ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-light text-dark border">
                                                        Rm <?= htmlspecialchars($ofrec['room_no'] ?: '-') ?> / Bed <?= htmlspecialchars($ofrec['bed_no'] ?: '-') ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle text-wrap" style="max-width: 260px;">
                                                        <?= htmlspecialchars($months_str) ?>
                                                    </span>
                                                </td>
                                                <td class="fw-bold text-success fs-6">
                                                    ₹ <?= number_format($ofrec['total_amount'], 2) ?>
                                                </td>
                                                <td>
                                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($ofrec['payment_mode']) ?></div>
                                                    <small class="text-muted font-monospace"><?= htmlspecialchars($ofrec['transaction_reference'] ?: '-') ?></small>
                                                </td>
                                                <td><small class="text-muted"><?= formatUIDate($ofrec['payment_date']) ?></small></td>
                                                <td>
                                                    <small class="fw-semibold text-success"><i class="bi bi-shield-check me-1"></i><?= htmlspecialchars($ofrec['approved_by_name'] ?: 'Admin') ?></small>
                                                </td>
                                                <td class="text-center text-nowrap">
                                                    <a href="view-receipt.php?receipt_no=<?= urlencode($ofrec['receipt_no']) ?>" target="_blank" class="btn btn-sm btn-success rounded-pill px-3 shadow-sm fw-semibold">
                                                        <i class="bi bi-printer me-1"></i> View / Print
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: COMBINED CASH & ACCOUNTS LEDGER -->
                <div class="tab-pane fade" id="allTabContent" role="tabpanel">
                    <div class="card shadow-sm">
                        <div class="card-body table-responsive">
                            <table id="receiptsTable" class="table table-striped table-bordered align-middle">
                                <thead class="table-dark text-center">
                                    <tr>
                                        <th>#</th>
                                        <th>Type</th>
                                        <th>Name / Source</th>
                                        <th>Amount (₹)</th>
                                        <th>Method</th>
                                        <th>Txn Ref</th>
                                        <th>Admin</th>
                                        <th>Description</th>
                                        <th>Date & Time</th>
                                        <th>Print</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <th>Admin</th>
                                <th>Description</th>
                                <th>Date & Time</th>
                                <th>Print</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $i=1;
                            foreach($receipts as $r):
                            ?>
                            <tr>
                                <td><?= $i++ ?></td>
                                <td><?= htmlspecialchars($r['type']) ?></td>
                                <td><?= htmlspecialchars($r['student_name']) ?></td>
                                <td class="text-success fw-bold">₹ <?= number_format($r['amount'],2) ?></td>
                                <td><?= htmlspecialchars($r['payment_method']) ?></td>
                                <td><?= htmlspecialchars($r['txn_ref']) ?></td>
                                <td><?= htmlspecialchars($r['admin_name']) ?></td>
                                <td><?= htmlspecialchars($r['description']) ?></td>
                                <td><?= date('d-M-Y h:i A', strtotime($r['created_at'])) ?></td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-primary" onclick="printReceipt('<?= $r['receipt_id'] ?>')">
                                        <i class="bi bi-printer"></i> Print
                                    </button>

                                    <!-- Hidden Professional A4 Invoice -->
                                    <div id="receipt-<?= $r['receipt_id'] ?>" class="d-none">
                                        <div class="invoice-a4">
                                            <header class="inv-header">
                                                <div class="left">
                                                    <img src="assets/img/logo.png" alt="Dnyanashree Logo" class="inv-logo">
                                                </div>
                                                <div class="center">
                                                    <h2 class="org-name">Dnyanashree Girls Hostel</h2>
                                                    <div class="org-meta">Plot No - 04 N S Sector 1 F Shivaji Nagar, Garkheda Parisar, Chhatrapati Sambhaji Nagar - 431009</div>
                                                </div>
                                                <div class="right inv-meta">
                                                    <h3>INVOICE</h3>
                                                    <div><strong>Receipt ID:</strong> <?= $r['receipt_id'] ?></div>
                                                    <div><strong>Date:</strong> <?= date('d-M-Y', strtotime($r['created_at'])) ?></div>
                                                    <div><strong>Time:</strong> <?= date('h:i A', strtotime($r['created_at'])) ?></div>
                                                </div>
                                            </header>

                                            <main class="inv-body">
                                                <section class="bill-to">
                                                    <div><strong>Recipient:</strong> <?= htmlspecialchars($r['student_name']) ?></div>
                                                    <div><strong>Payment Method:</strong> <?= htmlspecialchars($r['payment_method']) ?></div>
                                                    <div><strong>Admin:</strong> <?= htmlspecialchars($r['admin_name']) ?></div>
                                                    <div class="desc"><strong>Description:</strong> <?= htmlspecialchars($r['description']) ?></div>
                                                </section>

                                                <section class="items">
                                                    <table class="items-table" width="100%">
                                                        <thead>
                                                            <tr>
                                                                <th style="width:10%;">#</th>
                                                                <th style="width:70%;">Particulars</th>
                                                                <th style="width:20%;">Amount (₹)</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <tr>
                                                                <td>1</td>
                                                                <td><?= htmlspecialchars($r['type']) ?></td>
                                                                <td class="amount">₹ <?= number_format($r['amount'],2) ?></td>
                                                            </tr>
                                                        </tbody>
                                                        <tfoot>
                                                            <tr>
                                                                <td colspan="2" class="text-right"><strong>Total</strong></td>
                                                                <td class="amount"><strong>₹ <?= number_format($r['amount'],2) ?></strong></td>
                                                            </tr>
                                                        </tfoot>
                                                    </table>
                                                </section>

                                                <section class="notes">
                                                    <div class="note">This is a computer generated receipt and does not require physical signature.</div>
                                                    <div class="note" style="margin-top:8px;">
                                                        <strong>Please include the Invoice # in your transaction reference for quick reconciliation.</strong>
                                                    </div>
                                                </section>
                                            </main>

                                            <footer class="inv-footer">
                                                <div class="left-bank">
                                                    <strong>Bank / Payment Details:</strong>
                                                    <div>Bank: Axis Bank Ltd</div>
                                                    <div>A/c No.: 912010001863465</div>
                                                    <div>IFSC: UTIB0000750</div>
                                                    <div>Branch: CIDCO, Aurangabad (Sambhajinagar)</div>
                                                    <div>UPI ID: <strong>9423204077@ybl</strong></div>
                                                    <div style="margin-top:6px;"><em>Please include the Invoice # in your transaction reference for quick reconciliation.</em></div>
                                                </div>
                                                <div class="right-sign">
                                                    <div class="sig-box">Authorised Signatory</div>
                                                    <div class="sig-name">Dnyanashree Hostel</div>
                                                </div>
                                            </footer>
                                        </div>
                                    </div>

                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div> <!-- end #allTabContent -->
    </div> <!-- end #receiptTabContents -->

        </main>
    </div>
</div>

<!-- CSS for Professional A4 Invoice -->
<style id="invoice-style">
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap');
/* A4 page + print specific styling */
@page { size: A4; margin: 12mm; }
:root { --accent:#0d6efd; --muted:#666; --border:#ddd; --font: 'Inter', Arial, sans-serif; }
.invoice-a4 {
    width: 210mm;
    height: 297mm;
    padding: 18mm;
    box-sizing: border-box;
    font-family: var(--font);
    color: #111;
    background: #fff;
    position: relative;
    overflow: hidden;
}
.inv-header { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:12px; }
.inv-logo { height:70px; object-fit:contain; }
.org-name { margin:0; font-size:18px; letter-spacing:0.5px; }
.org-meta { font-size:12px; color:var(--muted); margin-top:6px; }
.inv-meta { text-align:right; font-size:12px; color:var(--muted); }
.inv-meta h3 { margin:0 0 6px 0; color:var(--accent); letter-spacing:1px; }
.inv-body { margin-top:10px; }
.bill-to { margin-bottom:12px; font-size:13px; }
.bill-to .desc { margin-top:6px; color:var(--muted); }
.items-table { border-collapse:collapse; font-size:13px; }
.items-table th, .items-table td { border:1px solid var(--border); padding:10px; }
.items-table th { background:#f8f9fa; text-align:left; }
.amount { text-align:right; }
.notes { margin-top:12px; font-size:12px; color:var(--muted); }
.inv-footer { display:flex; justify-content:space-between; align-items:center; margin-top:24px; font-size:12px; color:var(--muted); }
.sig-box { width:140px; height:40px; border-top:2px solid #333; margin-bottom:6px; }
.right-sign { text-align:center; }
/* ensure single page print & hide everything else on page */
@media print {
    html,body { width:210mm; height:297mm; margin:0; padding:0; }
    body * { visibility:hidden; }
    .invoice-a4, .invoice-a4 * { visibility:visible; }
    .invoice-a4 { position: absolute; left: 0; top: 0; width:210mm; height:297mm; box-shadow:none; }
}
</style>

<!-- JS & DataTables -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js"></script>

<script>
$(document).ready(function(){
    $('#receiptsTable').DataTable({
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-secondary btn-sm' },
            { extend: 'csv', className: 'btn btn-info btn-sm' },
            { extend: 'excel', className: 'btn btn-success btn-sm' },
            { extend: 'pdf', className: 'btn btn-danger btn-sm' },
            { extend: 'print', className: 'btn btn-primary btn-sm' }
        ],
        order:[[8,'desc']], pageLength:25, responsive:true
    });
});

// Print Function for Single A4 Page (inject invoice-only style + font)
function printReceipt(id){
    var content = document.getElementById('receipt-'+id).innerHTML;
    var style = document.getElementById('invoice-style').innerHTML || '';
    var html = `
        <!doctype html>
        <html>
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width,initial-scale=1">
            <title>Invoice - Print</title>
            <style>${style}</style>
        </head>
        <body>
            <div class="invoice-a4">${content}</div>
        </body>
        </html>
    `;
    var myWindow = window.open('', '_blank', 'width=900,height=700');
    myWindow.document.open();
    myWindow.document.write(html);
    myWindow.document.close();
    // allow assets to load (logo) then print
    setTimeout(function(){
        myWindow.focus();
        myWindow.print();
        myWindow.close();
    }, 500);
}
</script>

<?php include 'includes/footer.php'; ?>
