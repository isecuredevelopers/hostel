<?php
session_start();
// 🛑 DEBUGGING: Ensure errors are displayed if a Fatal Error occurs.
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

ob_start();

// 🛑 IMPORTANT: Update the path to your config file
include 'includes/config.php'; // Includes database connection ($conn)

// 🔒 SECURITY CHECK
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

// --- DYNAMIC USER MAPPING ---
$user_mapping = [];
$user_query = "SELECT id, name FROM users ORDER BY name";
$user_result = $conn->query($user_query);

if ($user_result) {
    while ($row = $user_result->fetch_assoc()) {
        $user_mapping[$row['id']] = $row['name'];
    }
    $user_result->free();
} 
$current_user_id = $_SESSION['ADMIN_ID'] ?? 0;

// --- Helpers ---
function bind_stmt_params(&$stmt, $types, $params) {
    if ($types === '' || empty($params)) return true;
    $refs = [];
    $refs[] = &$types;
    for ($i=0; $i<count($params); $i++) {
        $refs[] = &$params[$i]; // Pass parameters by reference
    }
    // Handle the function call dynamically
    return call_user_func_array([$stmt, 'bind_param'], $refs);
}
if (!function_exists('valid_date')) {
    function valid_date($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d); }
}
function qs($overrides = []) { 
    $qs = array_merge($_GET, $overrides); 
    unset($qs['update_status']); 
    return http_build_query($qs); 
}

// Get today's date
$today_date = date('Y-m-d');

// Page meta
$page_title = "Practitioner Reports | Dnyanashree Girls Hostel";
// 🛑 IMPORTANT: Update the path to your header file
include 'includes/header.php'; 

// Handle success message after PRG redirect
$update_msg = '';
if (isset($_SESSION['update_success_msg'])) {
    $update_msg = $_SESSION['update_success_msg'];
    unset($_SESSION['update_success_msg']);
}

// --- Handle inline update (POST/Redirect/GET Pattern) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_entry') {
    $id = intval($_POST['edit_id'] ?? 0);
    $student_name = trim($_POST['edit_student_name'] ?? '');
    $mobile_no    = trim($_POST['edit_mobile_no'] ?? '');
    $email        = trim($_POST['edit_email'] ?? '');
    $class        = trim($_POST['edit_class'] ?? '');
    $college_name = trim($_POST['edit_college_name'] ?? '');
    $session_date = trim($_POST['edit_session_date'] ?? '');
    $session_time = trim($_POST['edit_session_time'] ?? '');
    $duration     = max(0, intval($_POST['edit_duration'] ?? 0));
    $charge       = max(0.00, floatval($_POST['edit_charge'] ?? 0));
    $remarks      = trim($_POST['edit_remarks'] ?? '');
    $payment_method = trim($_POST['edit_payment_method'] ?? '');
    $transaction_id = trim($_POST['edit_transaction_id'] ?? '');
    $payment_amount = max(0.00, floatval($_POST['edit_payment_amount'] ?? 0));
    $payment_date   = trim($_POST['edit_payment_date'] ?? '');
    $status = trim($_POST['edit_status'] ?? '');
    
    $update_error_msg = '';

    if ($id <= 0) { $update_error_msg = "Invalid record ID."; } 
    elseif ($student_name === '' || !preg_match('/^\d{10}$/', $mobile_no)) {
        $update_error_msg = "Please provide valid name and 10-digit mobile.";
    } elseif ($session_date !== '' && !valid_date($session_date)) {
        $update_error_msg = "Invalid session date format.";
    } 
    
    if ($update_error_msg === '') {
        $update_sql = "UPDATE practitioner_entries SET student_name=?, mobile_no=?, email=?, class=?, college_name=?, session_date=?, session_time=?, duration=?, charge=?, remarks=?, payment_method=?, transaction_id=?, payment_amount=?, payment_date=?, status=? WHERE id=?";
        $stmt = $conn->prepare($update_sql);
        
        if ($stmt === false) {
             // Debugging Check 1: Check SQL preparation error
             die("SQL Prepare Failed: " . $conn->error); 
        }

        $types = "ssssssisdsssdssi";
        $params = [
            $student_name, $mobile_no, $email, $class, $college_name,
            $session_date, $session_time, $duration, $charge, $remarks,
            $payment_method, $transaction_id, $payment_amount, $payment_date, $status, $id
        ];
        
        if (!bind_stmt_params($stmt, $types, $params)) {
             // Debugging Check 2: Check parameter binding error
             die("Parameter binding failed.");
        }

        if ($stmt->execute()) {
            $_SESSION['update_success_msg'] = "Record updated successfully.";
            $stmt->close();
            header("Location: " . basename($_SERVER['PHP_SELF']) . "?" . qs());
            exit(); 
        } else {
            // Debugging Check 3: Check execution error
            die("Execute Failed: " . $stmt->error); 
        }
    } else {
        $_SESSION['update_success_msg'] = $update_error_msg;
    }

    // Redirect for validation failure or unhandled errors (if 'die' wasn't triggered)
    header("Location: " . basename($_SERVER['PHP_SELF']) . "?" . qs());
    exit(); 
}

// --- Filters, export, pagination (Default to current date) ---
$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');
$payment_method = trim($_GET['payment_method'] ?? '');
$created_by = trim($_GET['created_by'] ?? ''); // Filter based on 'created_by' column
$from_date = trim($_GET['from_date'] ?? $today_date); 
$to_date = trim($_GET['to_date'] ?? $from_date); 
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = intval($_GET['per_page'] ?? 20);
if ($per_page <= 0 || $per_page > 200) $per_page = 20;
$offset = ($page - 1) * $per_page;

$where = []; $params = []; $types = '';
if ($search !== '') { $where[] = " (student_name LIKE CONCAT('%', ?, '%') OR mobile_no LIKE CONCAT('%', ?, '%') OR transaction_id LIKE CONCAT('%', ?, '%')) "; $params[] = $search; $params[] = $search; $params[] = $search; $types .= 'sss'; }
if ($status !== '') { $where[] = " status = ? "; $params[] = $status; $types .= 's'; }
if ($payment_method !== '') { $where[] = " payment_method = ? "; $params[] = $payment_method; $types .= 's'; }
if ($created_by !== '') { $where[] = " created_by = ? "; $params[] = $created_by; $types .= 'i'; } 
if ($from_date !== '' && valid_date($from_date)) { $where[] = " DATE(created_at) >= ? "; $params[] = $from_date; $types .= 's'; }
if ($to_date !== '' && valid_date($to_date)) { $where[] = " DATE(created_at) <= ? "; $params[] = $to_date; $types .= 's'; }

$where_sql = count($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// --- Detailed Tally Report Calculation (by User and Payment Method) ---
$tally_report = [];
$tally_sql = "SELECT created_by, payment_method, SUM(payment_amount) as total_amount 
              FROM practitioner_entries $where_sql 
              GROUP BY created_by, payment_method 
              HAVING total_amount > 0 
              ORDER BY created_by, payment_method";
    
$stmt_tally = $conn->prepare($tally_sql);
if ($stmt_tally) {
    if ($types !== '') bind_stmt_params($stmt_tally, $types, $params);
    if ($stmt_tally->execute()) {
        $result_tally = $stmt_tally->get_result();
        while ($row = $result_tally->fetch_assoc()) {
            $user_id = $row['created_by'] ?? 0;
            $user_name = $user_mapping[$user_id] ?? "User ID: $user_id (Unknown)"; 
            
            if (!isset($tally_report[$user_name])) {
                $tally_report[$user_name] = [
                    'Cash' => 0.00,
                    'UPI' => 0.00,
                    'Online' => 0.00,
                    'Other' => 0.00,
                    'User_Total' => 0.00
                ];
            }
            
            $method = $row['payment_method'];
            $amount = floatval($row['total_amount']);
            
            if (in_array($method, ['Cash', 'UPI', 'Online'])) {
                $tally_report[$user_name][$method] = $amount;
            } else {
                $tally_report[$user_name]['Other'] += $amount;
            }
            $tally_report[$user_name]['User_Total'] += $amount;
        }
    }
    $stmt_tally->close();
}

// Calculate Grand Totals
$grand_tally = ['Cash' => 0.00, 'UPI' => 0.00, 'Online' => 0.00, 'Other' => 0.00, 'Total' => 0.00];
foreach ($tally_report as $data) {
    $grand_tally['Cash'] += $data['Cash'];
    $grand_tally['UPI'] += $data['UPI'];
    $grand_tally['Online'] += $data['Online'];
    $grand_tally['Other'] += $data['Other'];
    $grand_tally['Total'] += $data['User_Total'];
}


// --- Standard Pagination & Fetching ---
$total_rows = 0;
$count_sql = "SELECT COUNT(*) FROM practitioner_entries $where_sql";
$stmt = $conn->prepare($count_sql);
if ($stmt) {
    if ($types !== '') bind_stmt_params($stmt, $types, $params);
    if ($stmt->execute()) {
        $stmt->bind_result($total_rows);
        $stmt->fetch();
    }
    $stmt->close();
}

// Fetch page rows
$list_sql = "SELECT id, student_name, mobile_no, email, class, college_name, session_date, session_time, duration, charge, payment_method, transaction_id, payment_amount, payment_date, status, created_at, remarks, created_by FROM practitioner_entries $where_sql ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($list_sql);
if ($stmt) {
    $bind_types = $types . 'ii';
    $bind_values = array_merge($params, [$per_page, $offset]);
    bind_stmt_params($stmt, $bind_types, $bind_values);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = false;
}
?>

<style>
/* Base Layout & Modal Fixes (Adjust as per your admin template) */
.page-wrapper { 
    position: relative; 
    z-index: 2; 
    margin-left: 250px; /* Adjust as per your sidebar width */
    padding: 18px; 
    min-height: calc(100vh - 50px); 
} 

@media (max-width: 991px) { .page-wrapper { margin-left: 0; padding: 12px; } }
.modal-backdrop { z-index: 20040 !important; }
.modal { z-index: 20050 !important; pointer-events: auto !important; } 

.table-responsive { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.card { border-radius: 10px; box-shadow: 0 3px 10px rgba(0,0,0,0.05); }

/* Define a custom color for the highlight */
:root {
    --green-highlight: #28a745; /* Bootstrap Success Green */
}

/* Tally Table Readability Fixes (Ensures proper text visibility) */
.tally-table th, .tally-table td { 
    font-size: 14px; 
    vertical-align: middle; 
}
/* 🟢 Header Text Color Change */
.tally-table thead th { 
    background-color: #f8f9fa !important; 
    color: var(--green-highlight); /* Header Text in Green */
    font-weight: bold;
}
/* 🟢 Footer (Grand Total) Text Color Change and Background */
.tally-table tfoot td {
    font-weight: bold;
    color: var(--green-highlight); /* Footer Text in Green */
    background-color: #e2f9e7 !important; /* Light green background for better visibility */
}

.tally-table tbody td:not(:first-child), 
.tally-table tfoot td:not(:first-child) { 
    text-align: right; 
    white-space: nowrap; 
}

/* Column Width Control remains the same */
.tally-table thead th:nth-child(1) { 
    width: 25%; 
    white-space: normal; 
}
.tally-table thead th:nth-child(2),
.tally-table thead th:nth-child(3),
.tally-table thead th:nth-child(4),
.tally-table thead th:nth-child(5),
.tally-table thead th:nth-child(6) { 
    width: 15%; 
    text-align: center; 
}
</style>

<div class="page-wrapper">
    <div class="content container-fluid">
        <div class="d-sm-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">Practitioner Reports</h4>
            <div class="text-sm-end"></div>
        </div>

        <?php if ($update_msg): ?>
            <div class="alert alert-info"><?= htmlspecialchars($update_msg, ENT_QUOTES) ?></div>
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" id="filterForm" class="row g-2">
                    <div class="col-12 col-md-3">
                        <input type="text" name="search" class="form-control" placeholder="Search name, mobile, txn id" value="<?= htmlspecialchars($search, ENT_QUOTES) ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from_date, ENT_QUOTES) ?>" title="Start Date">
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to_date, ENT_QUOTES) ?>" title="End Date">
                    </div>
                    <div class="col-6 col-md-2">
                        <select name="created_by" class="form-select" title="Entry User">
                            <option value="">All Entry Users</option>
                            <?php foreach($user_mapping as $id => $name): ?>
                                <option value="<?= $id ?>" <?= (string)$created_by === (string)$id ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select name="status" class="form-select" title="Status">
                            <option value="">All Status</option>
                            <option value="scheduled" <?= $status==='scheduled' ? 'selected' : '' ?>>Scheduled</option>
                            <option value="completed" <?= $status==='completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="cancelled" <?= $status==='cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-1">
                        <select name="payment_method" class="form-select" title="Payment Method">
                            <option value="">All Payments</option>
                            <option value="Cash" <?= $payment_method==='Cash' ? 'selected' : '' ?>>Cash</option>
                            <option value="Online" <?= $payment_method==='Online' ? 'selected' : '' ?>>Online</option>
                            <option value="UPI" <?= $payment_method==='UPI' ? 'selected' : '' ?>>UPI</option>
                        </select>
                    </div>

                    <div class="col-12 text-end mt-2">
                        <button type="submit" class="btn btn-sm btn-primary me-2">Apply Filters</button>
                        <a href="?<?= qs(['export'=>1,'page'=>1]) ?>" class="btn btn-sm btn-success me-2">Export CSV</a>
                        <button type="button" onclick="printTable()" class="btn btn-sm btn-outline-secondary me-2">Print</button>
                        <a href="<?= basename($_SERVER['PHP_SELF']) ?>" class="btn btn-sm btn-outline-secondary">Reset (Today)</a>
                    </div>
                </form>
            </div>
        </div>
        
        <?php if (!empty($tally_report)): ?>
        <div class="card mb-3 tally-summary-card">
            <div class="card-header bg-light">
                <h6 class="mb-0 text-primary">💰 **Account Tally Report** (<?= htmlspecialchars($from_date) ?><?= ($from_date !== $to_date) ? ' to ' . htmlspecialchars($to_date) : '' ?>)</h6>
            </div>
            <div class="card-body p-2">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm tally-table mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>Entry User</th>
                                <th>Cash Amount (₹)</th>
                                <th>UPI Amount (₹)</th>
                                <th>Online Amount (₹)</th>
                                <th>Other Amount (₹)</th>
                                <th>Total (₹)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tally_report as $user_name => $data): ?>
                            <tr>
                                <td><?= htmlspecialchars($user_name) ?></td>
                                <td>₹<?= number_format($data['Cash'], 2) ?></td>
                                <td>₹<?= number_format($data['UPI'], 2) ?></td>
                                <td>₹<?= number_format($data['Online'], 2) ?></td>
                                <td>₹<?= number_format($data['Other'], 2) ?></td>
                                <td>**₹<?= number_format($data['User_Total'], 2) ?>**</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>**GRAND TOTAL**</td>
                                <td>**₹<?= number_format($grand_tally['Cash'], 2) ?>**</td>
                                <td>**₹<?= number_format($grand_tally['UPI'], 2) ?>**</td>
                                <td>**₹<?= number_format($grand_tally['Online'], 2) ?>**</td>
                                <td>**₹<?= number_format($grand_tally['Other'], 2) ?>**</td>
                                <td>**₹<?= number_format($grand_tally['Total'], 2) ?>**</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>


        <div class="card">
            <div class="card-body p-2">
                <div id="reportTableWrap" class="table-responsive">
                    <table class="table table-hover table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px">#</th>
                                <th>Student</th>
                                <th>Mobile</th>
                                <th>Session</th>
                                <th style="width:110px">Charge</th>
                                <th>Payment</th>
                                <th style="width:110px">Status</th>
                                <th style="width:160px">Created At / By</th>
                                <th style="width:120px">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($result && $result->num_rows): $i = $offset + 1;
                            while ($row = $result->fetch_assoc()):
                                $attrs = [];
                                foreach (['id','student_name','mobile_no','email','class','college_name','session_date','session_time','duration','charge','payment_method','transaction_id','payment_amount','payment_date','status','created_at','remarks','created_by'] as $k) {
                                    $val = $row[$k] ?? '';
                                    if (in_array($k, ['charge', 'payment_amount'])) {
                                        // Ensure numbers are formatted as clean strings for JS data attributes
                                        $val = number_format($val, 2, '.', ''); 
                                    }
                                    $attrs[] = 'data-'.$k.'="'.htmlspecialchars($val, ENT_QUOTES).'"';
                                }
                                $attr_str = implode(' ', $attrs);
                                $created_by_id = $row['created_by'] ?? 0;
                                $user_name_display = $user_mapping[$created_by_id] ?? "ID: $created_by_id (Unknown)";
                        ?>
                            <tr>
                                <td><?= $i++ ?></td>
                                <td>**<?= htmlspecialchars($row['student_name'], ENT_QUOTES) ?>**<br><small class="text-muted"><?= htmlspecialchars($row['email'], ENT_QUOTES) ?></small></td>
                                <td><?= htmlspecialchars($row['mobile_no'], ENT_QUOTES) ?></td>
                                <td><?= htmlspecialchars($row['session_date'], ENT_QUOTES) ?> <?= htmlspecialchars($row['session_time'], ENT_QUOTES) ?> <br><small><?= htmlspecialchars($row['duration'], ENT_QUOTES) ?> min</small></td>
                                <td>₹<?= htmlspecialchars(number_format($row['charge'] ?? 0, 2), ENT_QUOTES) ?></td>
                                <td>**<?= htmlspecialchars($row['payment_method'] ?? 'N/A', ENT_QUOTES) ?>**<br><small>₹<?= htmlspecialchars(number_format($row['payment_amount'] ?? 0, 2), ENT_QUOTES) ?></small><br><small class="text-muted"><?= htmlspecialchars($row['transaction_id'] ?? 'N/A', ENT_QUOTES) ?></small></td>
                                <td class="text-capitalize"><?= htmlspecialchars($row['status'], ENT_QUOTES) ?></td>
                                <td><?= htmlspecialchars($row['created_at'], ENT_QUOTES) ?><br><small class="text-muted">by: <?= htmlspecialchars($user_name_display) ?></small></td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-primary mb-1 view-btn" data-bs-toggle="modal" data-bs-target="#viewModal" <?= $attr_str ?>>View</button>
                                    <button type="button" class="btn btn-sm btn-secondary mb-1 edit-btn" data-bs-toggle="modal" data-bs-target="#editModal" <?= $attr_str ?>>Edit</button>
                                </td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="9" class="text-center py-4">No records found for the selected period/filters.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php
                $total_pages = max(1, ceil($total_rows / $per_page));
                if ($total_pages > 1): ?>
                <nav class="mt-3">
                    <ul class="pagination pagination-sm">
                        <?php 
                        for ($p=1; $p<=$total_pages; $p++): ?>
                            <li class="page-item <?= $p==$page ? 'active' : '' ?>"><a class="page-link" href="?<?= qs(['page'=>$p]) ?>"><?= $p ?></a></li>
                        <?php endfor; ?>
                    </ul>
                </nav>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">View Entry</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="viewContent" class="row g-2"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-success" id="viewPrintBtn">Print</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="update_entry">
                <input type="hidden" name="edit_id" id="edit_id" value="">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Entry</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label">Student Name</label><input type="text" name="edit_student_name" id="edit_student_name" class="form-control" required></div>
                        <div class="col-md-6"><label class="form-label">Mobile No</label><input type="text" name="edit_mobile_no" id="edit_mobile_no" class="form-control" maxlength="10" required pattern="\d{10}" title="10 digit mobile number"></div>
                        <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="edit_email" id="edit_email" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Class</label><input type="text" name="edit_class" id="edit_class" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">College</label><input type="text" name="edit_college_name" id="edit_college_name" class="form-control"></div>
                        <div class="col-md-3"><label class="form-label">Session Date</label><input type="date" name="edit_session_date" id="edit_session_date" class="form-control"></div>
                        <div class="col-md-3"><label class="form-label">Session Time</label><input type="time" name="edit_session_time" id="edit_session_time" class="form-control"></div>
                        <div class="col-md-3"><label class="form-label">Duration (min)</label><input type="number" name="edit_duration" id="edit_duration" class="form-control" min="0"></div>
                        <div class="col-md-3"><label class="form-label">Charge (₹)</label><input type="number" step="0.01" name="edit_charge" id="edit_charge" class="form-control" min="0"></div>

                        <div class="col-md-6"><label class="form-label">Payment Method</label><select name="edit_payment_method" id="edit_payment_method" class="form-select"><option value="">Select</option><option value="Cash">Cash</option><option value="Online">Online</option><option value="UPI">UPI</option></select></div>
                        <div class="col-md-6"><label class="form-label">Transaction ID</label><input type="text" name="edit_transaction_id" id="edit_transaction_id" class="form-control"></div>

                        <div class="col-md-4"><label class="form-label">Payment Amount (₹)</label><input type="number" step="0.01" name="edit_payment_amount" id="edit_payment_amount" class="form-control" min="0"></div>
                        <div class="col-md-4"><label class="form-label">Payment Date</label><input type="date" name="edit_payment_date" id="edit_payment_date" class="form-control"></div>
                        <div class="col-md-4"><label class="form-label">Status</label><select name="edit_status" id="edit_status" class="form-select"><option value="scheduled">Scheduled</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select></div>

                        <div class="col-12"><label class="form-label">Remarks</label><textarea name="edit_remarks" id="edit_remarks" class="form-control" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" id="saveEditBtn" class="btn btn-success">Save changes</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
/* Utility to read data-* attributes */
function readRowData(btn) {
    var fields = ['id','student_name','mobile_no','email','class','college_name','session_date','session_time','duration','charge','payment_method','transaction_id','payment_amount','payment_date','status','created_at','remarks','created_by']; 
    var obj = {};
    fields.forEach(function(f){
        var v = btn.getAttribute('data-' + f);
        obj[f] = (v === null) ? '' : v;
    });
    return obj;
}

/* Filter submit: build query and navigate */
(function(){
    var filterForm = document.getElementById('filterForm');
    if (filterForm) {
        filterForm.addEventListener('submit', function(e){
            e.preventDefault();
            var params = new URLSearchParams();
            var fm = new FormData(filterForm);
            for (var pair of fm.entries()) {
                var k = pair[0], v = pair[1];
                if (!v) continue;
                if (k === 'page' || k === 'export') continue;
                params.append(k, v);
            }
            var q = params.toString();
            window.location.href = window.location.pathname + (q ? ('?' + q) : '');
        });
    }
})();

/* Modals: delegated handlers & Bootstrap 5 API */
(function(){
    var viewModalEl = document.getElementById('viewModal');
    var editModalEl = document.getElementById('editModal');
    if (typeof bootstrap === 'undefined' || !viewModalEl || !editModalEl) {
        console.warn('Bootstrap JS or Modal elements not found. Check if Bootstrap bundle is loaded.');
        return;
    }
    
    var viewModal = new bootstrap.Modal(viewModalEl);
    var editModal = new bootstrap.Modal(editModalEl);

    var tableWrap = document.getElementById('reportTableWrap');
    if (!tableWrap) return;

    tableWrap.addEventListener('click', function(ev){
        var btn = ev.target.closest('.view-btn, .edit-btn');
        if (!btn) return;

        var data = readRowData(btn);

        if (btn.classList.contains('view-btn')) {
            var c = document.getElementById('viewContent');
            var html = '';
            html += '<div class="col-12 col-md-6">**Student**<br>' + (data.student_name || 'N/A') + '<br><small>' + (data.email || 'N/A') + '</small></div>';
            html += '<div class="col-12 col-md-6">**Mobile**<br>' + (data.mobile_no || 'N/A') + '</div>';
            html += '<div class="col-12 col-md-6">**Session**<br>' + (data.session_date || 'N/A') + ' ' + (data.session_time || 'N/A') + ' (' + (data.duration || 'N/A') + 'm)</div>';
            html += '<div class="col-12 col-md-6">**Charge**<br>₹' + (parseFloat(data.charge||0).toFixed(2)) + '</div>';
            html += '<div class="col-12 col-md-6">**Payment**<br>' + (data.payment_method || 'N/A') + ' ₹' + (parseFloat(data.payment_amount||0).toFixed(2)) + '<br><small>' + (data.transaction_id || 'N/A') + '</small></div>';
            html += '<div class="col-12 col-md-6">**Status**<br>' + (data.status || 'N/A') + '</div>';
            html += '<div class="col-12">**Remarks**<br>' + (data.remarks || 'N/A') + '</div>';
            c.innerHTML = '<div class="row g-2">' + html + '</div>';
            
            var printBtn = document.getElementById('viewPrintBtn');
            if (printBtn) {
                printBtn.onclick = function(){
                    var w = window.open('', '_blank');
                    var css = '<link rel="stylesheet" href="assets/css/bootstrap.min.css">';
                    var content = '<div style="padding:20px;font-family:Segoe UI, Tahoma, sans-serif;">';
                    content += '<h4>Dnyanashree Girls Hostel</h4><h6>Practitioner Entry (ID: ' + (data.id || 'N/A') + ')</h6><hr>';
                    content += c.innerHTML;
                    content += '</div>';
                    w.document.write('<html><head>' + css + '</head><body>' + content + '</body></html>');
                    w.document.close();
                    w.focus();
                    setTimeout(function(){ w.print(); w.close(); }, 500);
                };
            }
            viewModal.show();
            return;
        }

        if (btn.classList.contains('edit-btn')) {
            // Populate Edit Form
            var d = data;
            document.getElementById('edit_id').value = d.id || '';
            document.getElementById('edit_student_name').value = d.student_name || '';
            document.getElementById('edit_mobile_no').value = d.mobile_no || '';
            document.getElementById('edit_email').value = d.email || '';
            document.getElementById('edit_class').value = d.class || '';
            document.getElementById('edit_college_name').value = d.college_name || '';
            document.getElementById('edit_session_date').value = d.session_date || '';
            document.getElementById('edit_session_time').value = d.session_time || '';
            document.getElementById('edit_duration').value = d.duration || '0';
            // Use parseFloat to handle potential string issues and ensure correct numeric value
            document.getElementById('edit_charge').value = parseFloat(d.charge || '0.00').toFixed(2);
            document.getElementById('edit_remarks').value = d.remarks || '';
            document.getElementById('edit_payment_method').value = d.payment_method || '';
            document.getElementById('edit_transaction_id').value = d.transaction_id || '';
            document.getElementById('edit_payment_amount').value = parseFloat(d.payment_amount || '0.00').toFixed(2);
            document.getElementById('edit_payment_date').value = d.payment_date || '';
            document.getElementById('edit_status').value = d.status || 'scheduled';
            editModal.show();
            return;
        }
    });
})();

/* Disable Save while submitting */
(function(){
    var editForm = document.getElementById('editForm');
    if (!editForm) return;
    editForm.addEventListener('submit', function(){
        var btn = document.getElementById('saveEditBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }
    });
})();

function printTable() {
    var w = window.open('', '_blank');
    // NOTE: Ensure your Bootstrap CSS path is correct here:
    var css = '<link rel="stylesheet" href="assets/css/bootstrap.min.css">';
    var html = '<html><head><title>Practitioner Reports</title>' + css + '<style>body{font-family:Segoe UI, Tahoma, sans-serif;padding:12px} table{width:100%;border-collapse:collapse} th,td{padding:8px;border:1px solid #ddd} th{background:#f7f7f7}</style></head><body>';
    html += '<h3>Practitioner Reports</h3>';
    
    // Add Tally Table to print (Applying inline styles for green visibility in print)
    var tallyCard = document.querySelector('.tally-summary-card');
    if (tallyCard) {
        var printTallyHtml = tallyCard.innerHTML.replace(/<table/g, '<table style="border-collapse: collapse; width: 100%;"');
        printTallyHtml = printTallyHtml.replace(/<thead class="table-dark">/g, '<thead style="color: #28a745; font-weight: bold; background-color: #f8f9fa;">');
        printTallyHtml = printTallyHtml.replace(/<tfoot>\s*<tr>/g, '<tfoot style="color: #28a745; font-weight: bold;"><tr style="background-color: #e2f9e7;">');
        
        html += '<div style="margin-bottom: 20px;">' + printTallyHtml + '</div>';
    }

    html += document.getElementById('reportTableWrap').innerHTML;
    
    html += '</body></html>';
    w.document.open();
    w.document.write(html);
    w.document.close();
    w.focus();
    setTimeout(function(){ w.print(); w.close(); }, 600);
}

document.addEventListener('shown.bs.modal', function (e) {
    var el = e.target;
    if (el) {
        el.style.zIndex = 20050;
        var backdrop = document.querySelector('.modal-backdrop');
        if (backdrop) backdrop.style.zIndex = 20040;
    }
});
</script>

<?php
// 🛑 IMPORTANT: Update the path to your footer file
include 'includes/footer.php'; 
if (ob_get_level()) ob_end_flush();
?>