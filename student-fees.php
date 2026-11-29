<?php
session_start();
include 'includes/config.php';

// --- ROLE VALIDATION ---
$role = strtolower($_SESSION['ADMIN_ROLE'] ?? $_SESSION['user_role'] ?? '');
$allowed_roles = ['admin', 'superadmin', 'warden'];
if ((!isset($_SESSION['ADMIN_ID']) && !isset($_SESSION['user_id'])) || !in_array($role, $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

include_once 'includes/functions.php';

// --- AJAX ACTION: UPDATE BILLING CYCLE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_billing_cycle') {
    header('Content-Type: application/json');
    $fee_id = intval($_POST['fee_id'] ?? 0);
    $cycle_start = parseUIDateToDB($_POST['cycle_start_date'] ?? '');
    $cycle_end = parseUIDateToDB($_POST['cycle_end_date'] ?? '');
    $due_date = parseUIDateToDB($_POST['due_date'] ?? '');
    $update_anchor = !empty($_POST['update_anchor']);

    if ($fee_id <= 0 || !$cycle_start || !$cycle_end) {
        echo json_encode(['success' => false, 'message' => 'Please provide valid Cycle Start Date and End Date.']);
        exit();
    }

    $chk = $conn->prepare("SELECT id, student_id FROM fees WHERE id = ? LIMIT 1");
    $chk->bind_param("i", $fee_id);
    $chk->execute();
    $f_row = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$f_row) {
        echo json_encode(['success' => false, 'message' => 'Fee record not found.']);
        exit();
    }

    $stmt = $conn->prepare("UPDATE fees SET cycle_start_date = ?, cycle_end_date = ?, due_date = ?, updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("sssi", $cycle_start, $cycle_end, $due_date, $fee_id);
    if ($stmt->execute()) {
        $stmt->close();
        if ($update_anchor && !empty($f_row['student_id'])) {
            $new_anchor = (int)date('j', strtotime($cycle_start));
            $conn->query("UPDATE students SET billing_anchor_day = {$new_anchor} WHERE id = {$f_row['student_id']}");
        }
        echo json_encode([
            'success' => true,
            'message' => 'Fee billing cycle updated successfully!',
            'cycle_display' => formatUIDate($cycle_start) . ' - ' . formatUIDate($cycle_end),
            'due_date_display' => formatUIDate($due_date)
        ]);
        exit();
    } else {
        echo json_encode(['success' => false, 'message' => 'Database update failed: ' . $stmt->error]);
        exit();
    }
}

// --- AJAX ACTION: GET STUDENT 12-MONTH SCHEDULE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_student_schedule') {
    header('Content-Type: application/json');
    $student_id = intval($_POST['student_id'] ?? 0);
    if ($student_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student ID.']);
        exit();
    }

    $stu_q = $conn->query("SELECT id, full_name, room_no, bed_no, admission_date, monthly_fee, billing_anchor_day FROM students WHERE id = {$student_id}");
    $stu = $stu_q ? $stu_q->fetch_assoc() : null;
    if (!$stu) {
        echo json_encode(['success' => false, 'message' => 'Student record not found.']);
        exit();
    }

    $adm = $stu['admission_date'] ?: date('Y-m-d');
    $fee = (float)($stu['monthly_fee'] ?: 0);
    $anchor = $stu['billing_anchor_day'] ?: (int)date('j', strtotime($adm));
    generateStudent12MonthSchedule($conn, $student_id, $adm, $fee, $anchor);

    $req_year = isset($_POST['year']) && (int)$_POST['year'] > 0 ? (int)$_POST['year'] : null;
    $schedule = getStudent12MonthSchedule($conn, $student_id, $req_year);
    foreach ($schedule as &$item) {
        $item['cycle_start_fmt'] = formatUIDate($item['cycle_start_date']);
        $item['cycle_end_fmt'] = formatUIDate($item['cycle_end_date']);
        $item['due_date_fmt'] = formatUIDate($item['due_date']);
        $item['month_name_year'] = date('F Y', strtotime($item['cycle_start_date']));
        $item['calendar_month'] = (int)date('n', strtotime($item['cycle_start_date']));
    }
    unset($item);

    // Available distinct years for this student
    $avail_years = [];
    $yq = $conn->query("SELECT DISTINCT YEAR(cycle_start_date) as yr FROM student_fee_schedules WHERE student_id = {$student_id} ORDER BY yr ASC");
    if ($yq) {
        while ($yr_r = $yq->fetch_assoc()) {
            $avail_years[] = (int)$yr_r['yr'];
        }
    }

    echo json_encode([
        'success' => true,
        'student' => $stu,
        'schedule' => $schedule,
        'years' => $avail_years,
        'active_year' => $req_year
    ]);
    exit();
}

// --- AJAX ACTION: SUBMIT FEE PAYMENT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_fee_payment') {
    header('Content-Type: application/json');
    $student_id = intval($_POST['student_id'] ?? 0);
    $months = $_POST['months'] ?? [];
    if (!is_array($months) && is_string($months)) {
        $months = json_decode($months, true) ?: [];
    }
    $amount = floatval($_POST['amount_submitted'] ?? 0);
    $pay_date = parseUIDateToDB($_POST['payment_date'] ?? date('Y-m-d')) ?: date('Y-m-d');
    $mode = trim($_POST['payment_mode'] ?? 'Other');
    $ref = trim($_POST['transaction_reference'] ?? '');
    $submitted_by = $_SESSION['ADMIN_NAME'] ?? 'Staff / Admin';

    // Handle receipt proof upload
    $proof_path = '';
    if (isset($_FILES['proof_receipt']) && $_FILES['proof_receipt']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/receipts/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        $ext = strtolower(pathinfo($_FILES['proof_receipt']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'pdf', 'webp'];
        if (in_array($ext, $allowed)) {
            $fname = 'proof_' . $student_id . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['proof_receipt']['tmp_name'], $upload_dir . $fname)) {
                $proof_path = 'uploads/receipts/' . $fname;
            }
        }
    }

    $sub_data = [
        'student_id' => $student_id,
        'months' => $months,
        'amount_submitted' => $amount,
        'payment_date' => $pay_date,
        'payment_mode' => $mode,
        'transaction_reference' => $ref,
        'proof_path' => $proof_path,
        'submitted_by' => $submitted_by
    ];

    $err = null;
    $sub_id = recordFeePaymentSubmission($conn, $sub_data, $err);
    if ($sub_id) {
        echo json_encode([
            'success' => true,
            'message' => 'Payment submitted successfully! It is now pending admin approval.',
            'submission_id' => $sub_id
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => $err ?: 'Payment submission failed.']);
    }
    exit();
}

$page_title = "Fees Report | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- FILTERS ---
$current_date = date('Y-m-d');
$raw_from = $_GET['from'] ?? ''; 
$raw_to = $_GET['to'] ?? ''; 
$filter_date_from = !empty($raw_from) ? (parseUIDateToDB($raw_from) ?: $raw_from) : '';
$filter_date_to = !empty($raw_to) ? (parseUIDateToDB($raw_to) ?: $raw_to) : '';
$filter_admin = $_GET['admin_name'] ?? '';
$filter_student = $_GET['student_name'] ?? '';

$where = [];

if ($filter_date_from && $filter_date_to) {
    $where[] = "DATE(f.created_at) BETWEEN '" . $conn->real_escape_string($filter_date_from) . "' AND '" . $conn->real_escape_string($filter_date_to) . "'";
}
if ($filter_admin) {
    $where[] = "f.admin_name LIKE '%" . $conn->real_escape_string($filter_admin) . "%'";
}
if ($filter_student) {
    $where[] = "s.full_name LIKE '%" . $conn->real_escape_string($filter_student) . "%'";
}
$where_clause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// --- MAIN DATA QUERY ---
$sql = "SELECT 
            f.id, f.student_id, s.full_name AS student_name, s.room_no, s.bed_no, s.admission_date, s.billing_anchor_day, s.monthly_fee AS student_monthly_fee,
            f.admin_name, f.paid_amount, f.monthly_rate, f.yearly_due, f.fee_amount_total,
            f.cycle_start_date, f.cycle_end_date, f.payment_status,
            f.payment_method, f.transaction_reference, 
            f.fee_plan, f.due_date, f.description, f.created_at
        FROM fees f
        LEFT JOIN students s ON f.student_id = s.id
        $where_clause
        ORDER BY f.created_at DESC";
$result = $conn->query($sql);

$total_paid = 0;
$fees_data = [];

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $total_paid += $row['paid_amount'];
        $fees_data[] = $row;
    }
}

/* ===========================
   💰 ACCOUNT TALLY CALCULATION (EXTENDED)
   =========================== */
$tally = [];
$grand = [
    'cash' => 0,
    'upi' => 0,
    'online' => 0,
    'account' => 0,
    'card' => 0,
    'other' => 0,
    'total' => 0
];

if (!empty($fees_data)) {
    foreach ($fees_data as $row) {
        $admin = $row['admin_name'] ?: 'Unknown';
        $method = strtolower(trim($row['payment_method']));
        $amt = (float)$row['paid_amount'];

        if (!isset($tally[$admin])) {
            $tally[$admin] = [
                'cash' => 0,
                'upi' => 0,
                'online' => 0,
                'account' => 0,
                'card' => 0,
                'other' => 0,
                'total' => 0
            ];
        }

        if (strpos($method, 'cash') !== false) {
            $tally[$admin]['cash'] += $amt;
            $grand['cash'] += $amt;
        } elseif (strpos($method, 'upi') !== false) {
            $tally[$admin]['upi'] += $amt;
            $grand['upi'] += $amt;
        } elseif (strpos($method, 'online') !== false) {
            $tally[$admin]['online'] += $amt;
            $grand['online'] += $amt;
        } elseif (strpos($method, 'account') !== false || strpos($method, 'transfer') !== false) {
            $tally[$admin]['account'] += $amt;
            $grand['account'] += $amt;
        } elseif (strpos($method, 'card') !== false) {
            $tally[$admin]['card'] += $amt;
            $grand['card'] += $amt;
        } else {
            $tally[$admin]['other'] += $amt;
            $grand['other'] += $amt;
        }

        $tally[$admin]['total'] += $amt;
        $grand['total'] += $amt;
    }
}
// Fetch all students for quick payment modal
$all_students_res = $conn->query("SELECT id, full_name, room_no, bed_no, monthly_fee FROM students ORDER BY full_name ASC");
$all_students_list = [];
if ($all_students_res) {
    while ($stu_r = $all_students_res->fetch_assoc()) {
        $all_students_list[] = $stu_r;
    }
}
?>

<style>
.page-header {
    background: #f8f9fa;
    padding: 18px 20px;
    border-radius: 10px;
    margin-bottom: 18px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.05);
}
.page-header h4 { font-weight: 600; color: #0d6efd; }
.table th, .table td { vertical-align: middle !important; }

.account-tally {
    margin-top: 30px;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    padding: 20px;
}
.account-tally h5 {
    font-weight: 600;
    color: #198754;
    margin-bottom: 15px;
}
.account-tally table {
    width: 100%;
    border-collapse: collapse;
}
.account-tally th, .account-tally td {
    border: 1px solid #ddd;
    padding: 8px 10px;
    text-align: center;
}
.account-tally th {
    background: #198754;
    color: white;
}
.account-tally tfoot td {
    font-weight: 700;
    background: #f1f1f1;
}

/* 12-Month Schedule Grid Styling */
.sched-card {
    border: 2px solid #dee2e6;
    border-radius: 10px;
    padding: 12px;
    background: #fff;
    transition: all 0.2s ease;
    height: 100%;
    position: relative;
}
.sched-card.status-paid {
    border-color: #198754;
    background: #f0fbf4;
}
.sched-card.status-submitted {
    border-color: #fd7e14;
    background: #fff9f4;
}
.sched-card.status-rejected {
    border-color: #dc3545;
    background: #fff5f5;
}
.sched-card.status-unpaid {
    border-color: #dc3545;
    background: #fff8f8;
}
.sched-badge-paid { background-color: #198754; color: #fff; }
.sched-badge-submitted { background-color: #fd7e14; color: #fff; }
.sched-badge-rejected { background-color: #dc3545; color: #fff; }
.sched-badge-unpaid { background-color: #dc3545; color: #fff; }
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">
            <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="mb-1">💰 Fees & Billing Cycle Report</h4>
                    <p class="mb-0 text-muted">View all collected fees, individual 12-month billing schedules, and advance payment submissions.</p>
                </div>
                <div>
                    <button type="button" class="btn btn-success fw-semibold shadow-sm" id="btnOpenNewPaymentModal">
                        <i class="bi bi-credit-card-2-front me-2"></i>Record / Submit Fee Payment
                    </button>
                </div>
            </div>

            <!-- FILTER FORM -->
            <div class="card filter-card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">From Date (DD/MM/YYYY)</label>
                            <input type="text" name="from" value="<?= !empty($filter_date_from) ? formatUIDate($filter_date_from) : '' ?>" class="form-control flatpickr-date" placeholder="DD/MM/YYYY" autocomplete="off">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">To Date (DD/MM/YYYY)</label>
                            <input type="text" name="to" value="<?= !empty($filter_date_to) ? formatUIDate($filter_date_to) : '' ?>" class="form-control flatpickr-date" placeholder="DD/MM/YYYY" autocomplete="off">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Admin / Staff</label>
                            <input type="text" name="admin_name" value="<?= htmlspecialchars($filter_admin) ?>" placeholder="Enter admin name" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Student Name</label>
                            <input type="text" name="student_name" value="<?= htmlspecialchars($filter_student) ?>" placeholder="Enter student name" class="form-control">
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                            <a href="fees-report.php" class="btn btn-secondary btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- FEES TABLE -->
            <div class="alert alert-info py-2 px-3 small d-flex align-items-center mb-3 shadow-sm border-info-subtle">
                <i class="bi bi-info-circle-fill me-2 fs-5 text-primary"></i>
                <div>
                    <strong>Monthly Hostel Fee Note:</strong> The <em>Monthly Hostel Fee (₹/Month)</em> column shows the student's fixed hostel charge for one month. Paid and pending amounts are shown separately.
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body table-responsive">
                    <table id="feesTable" class="table table-bordered table-striped align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>#</th>
                                <th>Student Name</th>
                                <th>Room/Bed</th>
                                <th>Admission Date</th>
                                <th title="This is the student's fixed hostel charge for one month. Paid and pending amounts are shown separately.">
                                    Monthly Hostel Fee (₹/Month) <i class="bi bi-info-circle text-info ms-1" data-bs-toggle="tooltip" data-bs-placement="top" title="This is the student's fixed hostel charge for one month. Paid and pending amounts are shown separately."></i>
                                </th>
                                <th>Billing Cycle</th>
                                <th>Paid (₹)</th>
                                <th>Pending (₹)</th>
                                <th>Payment Status</th>
                                <th>Due Date</th>
                                <th>Method</th>
                                <th>Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if (!empty($fees_data)) {
                                $i = 1;
                                foreach ($fees_data as $row) {
                                    $monthly_fee_val = floatval($row['monthly_rate'] ?? 0);
                                    if ($monthly_fee_val <= 0 && !empty($row['student_monthly_fee'])) {
                                        $monthly_fee_val = floatval($row['student_monthly_fee']);
                                    }
                                    $paid_val = floatval($row['paid_amount'] ?? 0);
                                    $pending_val = floatval($row['yearly_due'] ?? max(0, $row['fee_amount_total'] - $paid_val));
                                    $adm_date_fmt = formatUIDate($row['admission_date'] ?? '');
                                    
                                    // Billing Cycle label in DD/MM/YYYY
                                    $cycle_display = '-';
                                    if (!empty($row['cycle_start_date'])) {
                                        $cycle_display = formatUIDate($row['cycle_start_date']) . ' - ' . (!empty($row['cycle_end_date']) ? formatUIDate($row['cycle_end_date']) : '-');
                                    } elseif (!empty($row['billing_anchor_day'])) {
                                        $cycle_display = 'Anchor: ' . $row['billing_anchor_day'] . 'th/mo';
                                    }

                                    // Payment Status
                                    $status = strtolower($row['payment_status'] ?? ($pending_val <= 0 ? 'paid' : 'pending'));
                                    $badge = 'bg-danger';
                                    if ($status === 'paid') $badge = 'bg-success';
                                    elseif ($status === 'partial') $badge = 'bg-warning text-dark';
                                    elseif ($status === 'overdue') $badge = 'bg-danger';

                                    $room_bed = (!empty($row['room_no']) ? 'Rm ' . htmlspecialchars($row['room_no']) : '-') . ' / ' . (!empty($row['bed_no']) ? 'Bed ' . htmlspecialchars($row['bed_no']) : '-');
                                    $due_date_fmt = formatUIDate($row['due_date'] ?? '');
                                    $entry_date_fmt = formatUIDate($row['created_at'] ?? '');

                                    echo "<tr id='feeRow_{$row['id']}'>
                                        <td>{$i}</td>
                                        <td><strong>" . htmlspecialchars($row['student_name'] ?: 'N/A') . "</strong></td>
                                        <td>{$room_bed}</td>
                                        <td>{$adm_date_fmt}</td>
                                        <td class='text-primary fw-bold'>₹" . number_format($monthly_fee_val, 2) . "</td>
                                        <td class='cycle-cell'><small class='fw-semibold'>" . htmlspecialchars($cycle_display) . "</small></td>
                                        <td class='text-success fw-bold'>₹" . number_format($paid_val, 2) . "</td>
                                        <td class='text-danger fw-bold'>₹" . number_format($pending_val, 2) . "</td>
                                        <td><span class='badge {$badge} text-uppercase'>" . htmlspecialchars($status) . "</span></td>
                                        <td class='due-cell'>" . $due_date_fmt . "</td>
                                        <td>" . htmlspecialchars($row['payment_method']) . "</td>
                                        <td>" . $entry_date_fmt . "</td>
                                        <td class='text-center text-nowrap'>
                                            <button type='button' class='btn btn-sm btn-outline-success py-0 px-2 btn-view-schedule me-1'
                                                data-student-id='{$row['student_id']}'
                                                data-student-name='" . htmlspecialchars($row['student_name'] ?: 'Student', ENT_QUOTES) . "'
                                                title='View 12-Month Schedule & Pay'>
                                                <i class='bi bi-calendar3 me-1'></i>12-Mo Schedule
                                            </button>
                                            <button type='button' class='btn btn-sm btn-outline-primary py-0 px-2 btn-edit-cycle'
                                                data-id='{$row['id']}'
                                                data-student='" . htmlspecialchars($row['student_name'] ?: 'Student', ENT_QUOTES) . "'
                                                data-rate='{$monthly_fee_val}'
                                                data-start='" . htmlspecialchars($row['cycle_start_date'] ?? '') . "'
                                                data-end='" . htmlspecialchars($row['cycle_end_date'] ?? '') . "'
                                                data-due='" . htmlspecialchars($row['due_date'] ?? '') . "'
                                                title='Edit Billing Cycle'>
                                                <i class='bi bi-calendar-range me-1'></i>Edit Cycle
                                            </button>
                                        </td>
                                    </tr>";
                                    $i++;
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if (!empty($fees_data)) : ?>
                <div class="alert alert-primary fw-bold text-end mt-3 p-2 shadow-sm">
                    Total Fees Collected: ₹<?= number_format($total_paid, 2) ?>
                </div>

                <!-- 💰 ACCOUNT TALLY REPORT -->
                <div class="account-tally">
                    <h5>💰 Account Tally Report (<?= date('Y-m-d') ?>)</h5>
                    <table>
                        <thead>
                            <tr>
                                <th>Entry User</th>
                                <th>Cash (₹)</th>
                                <th>UPI (₹)</th>
                                <th>Online (₹)</th>
                                <th>Account Transfer (₹)</th>
                                <th>Card (₹)</th>
                                <th>Other (₹)</th>
                                <th>Total (₹)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tally as $admin => $vals): ?>
                            <tr>
                                <td><?= htmlspecialchars($admin) ?></td>
                                <td>₹<?= number_format($vals['cash'], 2) ?></td>
                                <td>₹<?= number_format($vals['upi'], 2) ?></td>
                                <td>₹<?= number_format($vals['online'], 2) ?></td>
                                <td>₹<?= number_format($vals['account'], 2) ?></td>
                                <td>₹<?= number_format($vals['card'], 2) ?></td>
                                <td>₹<?= number_format($vals['other'], 2) ?></td>
                                <td><b>₹<?= number_format($vals['total'], 2) ?></b></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td><b>GRAND TOTAL</b></td>
                                <td><b>₹<?= number_format($grand['cash'], 2) ?></b></td>
                                <td><b>₹<?= number_format($grand['upi'], 2) ?></b></td>
                                <td><b>₹<?= number_format($grand['online'], 2) ?></b></td>
                                <td><b>₹<?= number_format($grand['account'], 2) ?></b></td>
                                <td><b>₹<?= number_format($grand['card'], 2) ?></b></td>
                                <td><b>₹<?= number_format($grand['other'], 2) ?></b></td>
                                <td><b>₹<?= number_format($grand['total'], 2) ?></b></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- ✏️ EDIT BILLING CYCLE MODAL -->
<div class="modal fade" id="editCycleModal" tabindex="-1" aria-labelledby="editCycleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="editCycleModalLabel"><i class="bi bi-calendar-range me-2"></i>Edit Fee Billing Cycle</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="editCycleForm">
                <input type="hidden" name="action" value="update_billing_cycle">
                <input type="hidden" name="fee_id" id="edit_fee_id">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-semibold">Student Name</label>
                        <input type="text" class="form-control fw-bold bg-light" id="edit_student_name" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-semibold">Monthly Agreed Fee (₹)</label>
                        <input type="text" class="form-control fw-bold text-primary bg-light" id="edit_monthly_fee" readonly>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Cycle Start Date (DD/MM/YYYY): <span class="text-danger">*</span></label>
                            <input type="text" name="cycle_start_date" id="edit_cycle_start" class="form-control flatpickr-date" placeholder="DD/MM/YYYY" required autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Cycle End Date (DD/MM/YYYY): <span class="text-danger">*</span></label>
                            <input type="text" name="cycle_end_date" id="edit_cycle_end" class="form-control flatpickr-date" placeholder="DD/MM/YYYY" required autocomplete="off">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Payment Due Date (DD/MM/YYYY): <span class="text-danger">*</span></label>
                        <input type="text" name="due_date" id="edit_due_date" class="form-control flatpickr-date" placeholder="DD/MM/YYYY" required autocomplete="off">
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="update_anchor" id="edit_update_anchor" value="1" checked>
                        <label class="form-check-label small text-muted" for="edit_update_anchor">
                            Update student's monthly billing anchor day to match the new start date
                        </label>
                    </div>
                    <div class="small text-info border border-info-subtle bg-info-subtle p-2 rounded">
                        <i class="bi bi-info-circle me-1"></i>Manually adjusting this cycle updates the next due date and avoids altering historical fee payments.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold" id="btnSaveCycle">
                        <i class="bi bi-check-circle me-1"></i>Save Billing Cycle
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 📅 12-MONTH SCHEDULE & PAYMENT SUBMISSION MODAL -->
<div class="modal fade" id="schedulePaymentModal" tabindex="-1" aria-labelledby="schedulePaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h5 class="modal-title fw-bold" id="schedulePaymentModalLabel">
                        <i class="bi bi-calendar3 me-2 text-warning"></i>12-Month Individual Billing Schedule & Advance Payment
                    </h5>
                    <small class="text-white-50" id="schedStudentSubtitle">Loading student details...</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-light">
                <!-- Status Legend -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 bg-white p-3 rounded-3 shadow-sm border">
                    <div class="fw-bold text-dark"><i class="bi bi-palette me-1"></i>Status Color Guide:</div>
                    <div class="d-flex align-items-center gap-3 flex-wrap small">
                        <span><span class="badge sched-badge-unpaid me-1">UNPAID</span> (Red)</span>
                        <span><span class="badge sched-badge-submitted me-1">PAYMENT SUBMITTED</span> (Orange - Pending Approval)</span>
                        <span><span class="badge sched-badge-paid me-1">APPROVED / PAID</span> (Green)</span>
                        <span><span class="badge sched-badge-rejected me-1">REJECTED</span> (Red - Can Resubmit)</span>
                    </div>
                </div>

                <!-- 12-Month Timeline Grid Container -->
                <div class="row g-3 mb-4" id="schedTimelineGrid">
                    <div class="col-12 text-center py-4">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-2 text-muted">Loading 12-month billing schedule...</p>
                    </div>
                </div>

                <!-- Advance Payment Submission Box -->
                <div class="card border-0 shadow-sm rounded-3">
                    <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="bi bi-cash-stack me-2"></i>Submit Fee Payment (Single or Advance Multiple Months)</span>
                        <span class="badge bg-light text-dark fs-6" id="badgeSelectedCount">0 Month(s) Selected</span>
                    </div>
                    <div class="card-body p-4 bg-white">
                        <form id="submitPaymentForm" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="submit_fee_payment">
                            <input type="hidden" name="student_id" id="sched_student_id">

                            <div class="alert alert-info border-info-subtle py-2 small mb-3">
                                <i class="bi bi-info-circle-fill me-1"></i>
                                Select one or multiple unpaid/rejected months above to submit a payment. 
                                <strong>Payment will show Orange (Submitted) until reviewed and approved by the Admin.</strong>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Monthly Agreed Fee (₹)</label>
                                    <input type="text" class="form-control fw-bold bg-light" id="sched_rate_display" readonly value="₹0.00">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold text-success">Total Amount (₹) <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="1" name="amount_submitted" id="sched_amount_submitted" class="form-control fw-bold text-success" required placeholder="0.00">
                                    <small class="text-muted d-block mt-1" id="sched_calc_hint">Auto-calculated from selected months</small>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Payment Date (DD/MM/YYYY) <span class="text-danger">*</span></label>
                                    <input type="text" name="payment_date" id="sched_payment_date" class="form-control flatpickr-date" value="<?= date('d/m/Y') ?>" required autocomplete="off">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Payment Mode <span class="text-danger">*</span></label>
                                    <select name="payment_mode" id="sched_payment_mode" class="form-select" required>
                                        <option value="UPI">UPI / QR</option>
                                        <option value="Cash">Cash</option>
                                        <option value="Account Transfer">Account Transfer / NEFT</option>
                                        <option value="Card">Debit / Credit Card</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Transaction Reference / UTR Number</label>
                                    <input type="text" name="transaction_reference" id="sched_txn_ref" class="form-control" placeholder="e.g. UTR123456789 or Receipt No">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Upload Payment Proof / Receipt (Optional)</label>
                                    <input type="file" name="proof_receipt" id="sched_proof_file" class="form-control" accept="image/*,application/pdf">
                                </div>
                            </div>

                            <div class="mt-4 text-end">
                                <button type="button" class="btn btn-secondary btn-sm me-2" data-bs-dismiss="modal">Close</button>
                                <button type="submit" class="btn btn-warning fw-bold text-dark" id="btnSubmitSchedPayment">
                                    <i class="bi bi-send-check me-1"></i>Submit Payment for Admin Approval
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 👥 SELECT STUDENT MODAL (Triggered from Top Button) -->
<div class="modal fade" id="selectStudentForPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-check me-2"></i>Select Student for Fee Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <label class="form-label fw-semibold">Choose Student</label>
                <select class="form-select form-select-lg mb-3" id="quickStudentSelect">
                    <option value="">-- Choose Student --</option>
                    <?php foreach ($all_students_list as $st): ?>
                        <option value="<?= $st['id'] ?>" data-name="<?= htmlspecialchars($st['full_name']) ?>" data-fee="<?= (float)$st['monthly_fee'] ?>">
                            <?= htmlspecialchars($st['full_name']) ?> (<?= !empty($st['room_no']) ? 'Rm ' . htmlspecialchars($st['room_no']) : 'No Room' ?> - <?= !empty($st['bed_no']) ? 'Bed ' . htmlspecialchars($st['bed_no']) : '' ?>) - ₹<?= number_format($st['monthly_fee'], 2) ?>/mo
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm fw-semibold" id="btnProceedToStudentSchedule">
                    Proceed to 12-Month Schedule <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- DATATABLES -->
<link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.bootstrap5.min.css" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

<script>
$(document).ready(function(){
    $('#feesTable').DataTable({
        dom: 'Bfrtip',
        buttons: [
            { extend: 'copy', className: 'btn btn-secondary btn-sm' },
            { extend: 'csv', className: 'btn btn-info btn-sm' },
            { extend: 'excel', className: 'btn btn-success btn-sm' },
            { extend: 'pdf', className: 'btn btn-danger btn-sm' },
            { extend: 'print', className: 'btn btn-primary btn-sm' }
        ],
        pageLength: 25,
        order: [[11, "desc"]],
        language: { search: "Search all columns:" }
    });

    const editCycleModal = new bootstrap.Modal(document.getElementById('editCycleModal'));
    const selectStudentModal = new bootstrap.Modal(document.getElementById('selectStudentForPaymentModal'));
    const schedulePaymentModal = new bootstrap.Modal(document.getElementById('schedulePaymentModal'));

    function toUIDateStr(iso) {
        if (!iso) return '';
        const m = iso.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/);
        if (m) return (m[3].length === 1 ? '0' + m[3] : m[3]) + '/' + (m[2].length === 1 ? '0' + m[2] : m[2]) + '/' + m[1];
        return iso;
    }

    function escapeHtml(text) {
        if (!text) return '';
        return $('<div>').text(text).html();
    }

    let currentStudentId = 0;
    let currentStudentName = '';
    let currentStudentMonthlyFee = 0;
    let currentScheduleData = [];

    function loadStudentSchedule(studentId, studentName, selectedYear) {
        currentStudentId = studentId;
        currentStudentName = studentName;

        $('#sched_student_id').val(studentId);
        $('#schedStudentSubtitle').text('Loading schedule for ' + studentName + '...');
        $('#schedTimelineGrid').html('<div class="col-12 text-center py-4"><div class="spinner-border text-primary" role="status"></div><p class="mt-2 text-muted">Loading 12-month billing schedule (January to December)...</p></div>');
        $('#badgeSelectedCount').text('0 Month(s) Selected');
        $('#sched_amount_submitted').val('');
        $('#submitPaymentForm')[0].reset();
        $('#sched_student_id').val(studentId);

        schedulePaymentModal.show();

        const postData = { action: 'get_student_schedule', student_id: studentId };
        if (selectedYear) {
            postData.year = selectedYear;
        }

        $.ajax({
            url: 'student-fees.php',
            type: 'POST',
            data: postData,
            dataType: 'json'
        }).done(function(res) {
            if (!res.success) {
                alert('❌ ' + res.message);
                schedulePaymentModal.hide();
                return;
            }

            const stu = res.student;
            currentStudentMonthlyFee = parseFloat(stu.monthly_fee || 0);
            $('#sched_rate_display').val('₹' + currentStudentMonthlyFee.toFixed(2));
            
            let subtitleHtml = '<strong>' + escapeHtml(stu.full_name) + '</strong> | Room ' + escapeHtml(stu.room_no || 'N/A') + ' • Bed ' + escapeHtml(stu.bed_no || 'N/A') + ' | Monthly Fee: ₹' + currentStudentMonthlyFee.toFixed(2);
            
            // Year filter if student has multiple distinct years
            if (res.years && res.years.length > 1) {
                subtitleHtml += ' | <span class="badge bg-secondary me-1">Year:</span>';
                subtitleHtml += '<div class="btn-group btn-group-sm d-inline-flex align-middle" role="group">';
                subtitleHtml += '<button type="button" class="btn btn-xs ' + (!res.active_year ? 'btn-light text-dark fw-bold' : 'btn-outline-light text-white') + ' sched-year-btn" data-yr="">All</button>';
                res.years.forEach(function(y) {
                    const isAct = (String(res.active_year) === String(y));
                    subtitleHtml += '<button type="button" class="btn btn-xs ' + (isAct ? 'btn-light text-dark fw-bold' : 'btn-outline-light text-white') + ' sched-year-btn" data-yr="' + y + '">' + y + '</button>';
                });
                subtitleHtml += '</div>';
            } else if (res.years && res.years.length === 1) {
                subtitleHtml += ' | <span class="badge bg-light text-dark">Schedule: January → December ' + res.years[0] + '</span>';
            }

            $('#schedStudentSubtitle').html(subtitleHtml);

            currentScheduleData = res.schedule;
            renderScheduleGrid(res.schedule);
        }).fail(function() {
            alert('❌ Network or server error fetching schedule.');
            schedulePaymentModal.hide();
        });
    }

    $(document).on('click', '.sched-year-btn', function() {
        const yr = $(this).data('yr');
        loadStudentSchedule(currentStudentId, currentStudentName, yr);
    });

    function getCalendarMonthNum(dateStr) {
        if (!dateStr) return 0;
        if (dateStr.indexOf('-') !== -1) return parseInt(dateStr.split('-')[1], 10);
        if (dateStr.indexOf('/') !== -1) return parseInt(dateStr.split('/')[1], 10);
        return 0;
    }

    function formatMonthYear(dateStr) {
        if (!dateStr) return '';
        let year = '', month = 0;
        if (dateStr.indexOf('-') !== -1) {
            const parts = dateStr.split('-');
            year = parts[0];
            month = parseInt(parts[1], 10);
        } else if (dateStr.indexOf('/') !== -1) {
            const parts = dateStr.split('/');
            month = parseInt(parts[1], 10);
            year = parts[2];
        }
        const monthNames = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];
        if (month >= 1 && month <= 12) {
            return monthNames[month - 1] + ' ' + year;
        }
        return dateStr;
    }

    function renderScheduleGrid(schedule) {
        // ALWAYS sort strictly from January (1) to December (12)
        schedule.sort(function(a, b) {
            const mA = a.calendar_month || getCalendarMonthNum(a.cycle_start_date);
            const mB = b.calendar_month || getCalendarMonthNum(b.cycle_start_date);
            if (mA !== mB) return mA - mB;
            return (a.cycle_start_date || '').localeCompare(b.cycle_start_date || '');
        });

        let html = '';
        schedule.forEach(function(m) {
            const status = m.status.toLowerCase();
            let borderClass = 'status-' + status;
            let badgeClass = 'sched-badge-' + status;
            let badgeLabel = status.toUpperCase();
            if (status === 'paid') badgeLabel = 'PAID / APPROVED';
            else if (status === 'submitted') badgeLabel = 'PAYMENT SUBMITTED';
            else if (status === 'rejected') badgeLabel = 'REJECTED';
            else badgeLabel = 'UNPAID';

            const canSelect = (status === 'unpaid' || status === 'rejected');
            const notesHtml = m.notes ? '<div class="small text-danger mt-1 fst-italic">' + escapeHtml(m.notes) + '</div>' : '';
            const monthTitle = m.month_name_year || formatMonthYear(m.cycle_start_date);

            html += '<div class="col-12 col-sm-6 col-md-4 col-lg-3">';
            html += '  <div class="sched-card ' + borderClass + '">';
            html += '    <div class="d-flex justify-content-between align-items-center mb-1">';
            html += '      <strong class="text-dark fs-6">' + escapeHtml(monthTitle) + '</strong>';
            html += '      <span class="badge ' + badgeClass + '">' + badgeLabel + '</span>';
            html += '    </div>';
            html += '    <div class="small text-muted mb-1"><i class="bi bi-calendar-event me-1"></i>' + m.cycle_start_fmt + ' – ' + m.cycle_end_fmt + '</div>';
            html += '    <div class="d-flex justify-content-between align-items-center mt-2">';
            html += '      <span class="fw-bold text-primary">₹' + parseFloat(m.fee_amount).toFixed(2) + '</span>';
            if (canSelect) {
                html += '      <div class="form-check m-0">';
                html += '        <input class="form-check-input sched-month-checkbox" type="checkbox" value="' + m.id + '" id="chk_month_' + m.id + '" data-amount="' + m.fee_amount + '">';
                html += '        <label class="form-check-label small fw-semibold text-dark" for="chk_month_' + m.id + '">Select</label>';
                html += '      </div>';
            } else if (status === 'paid') {
                html += '      <span class="text-success small fw-bold"><i class="bi bi-check-circle-fill me-1"></i>Approved</span>';
            } else if (status === 'submitted') {
                html += '      <span class="text-warning small fw-bold"><i class="bi bi-hourglass-split me-1"></i>Pending</span>';
            }
            html += '    </div>';
            html += notesHtml;
            html += '  </div>';
            html += '</div>';
        });
        $('#schedTimelineGrid').html(html);
    }

    function updateSelectedMonthsTotal() {
        let count = 0;
        let total = 0;
        $('.sched-month-checkbox:checked').each(function() {
            count++;
            total += parseFloat($(this).data('amount') || currentStudentMonthlyFee || 0);
        });
        $('#badgeSelectedCount').text(count + ' Month(s) Selected');
        $('#sched_amount_submitted').val(total > 0 ? total.toFixed(2) : '');
        $('#sched_calc_hint').text(count > 0 ? (count + ' month(s) × ₹' + currentStudentMonthlyFee.toFixed(2) + ' = ₹' + total.toFixed(2)) : 'Auto-calculated from selected months');
    }

    $(document).on('change', '.sched-month-checkbox', function() {
        updateSelectedMonthsTotal();
    });

    // Top button to open student select modal
    $('#btnOpenNewPaymentModal').on('click', function() {
        selectStudentModal.show();
    });

    $('#btnProceedToStudentSchedule').on('click', function() {
        const selOpt = $('#quickStudentSelect option:selected');
        const sId = selOpt.val();
        const sName = selOpt.data('name');
        if (!sId) {
            alert('Please select a student.');
            return;
        }
        selectStudentModal.hide();
        loadStudentSchedule(sId, sName);
    });

    // Click 12-Mo Schedule button on table row
    $(document).on('click', '.btn-view-schedule', function() {
        const btn = $(this);
        const sId = btn.data('student-id');
        const sName = btn.data('student-name');
        if (!sId) {
            alert('Invalid student reference for this fee row.');
            return;
        }
        loadStudentSchedule(sId, sName);
    });

    // Submit Payment Form (Advance / Single Payment)
    $('#submitPaymentForm').on('submit', function(e) {
        e.preventDefault();
        const checked = $('.sched-month-checkbox:checked');
        if (checked.length === 0) {
            alert('⚠️ Please select at least one billing month checkbox above to pay.');
            return;
        }
        const studentId = $('#sched_student_id').val();
        const selectedMonthIds = [];
        checked.each(function() {
            selectedMonthIds.push($(this).val());
        });

        const formData = new FormData(this);
        selectedMonthIds.forEach(id => formData.append('months[]', id));

        const btn = $('#btnSubmitSchedPayment');
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Submitting...');

        $.ajax({
            url: 'student-fees.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function(res) {
            btn.prop('disabled', false).html('<i class="bi bi-send-check me-1"></i>Submit Payment for Admin Approval');
            if (res.success) {
                alert('✅ ' + res.message);
                loadStudentSchedule(studentId, $('#schedStudentSubtitle').text());
            } else {
                alert('❌ ' + res.message);
            }
        }).fail(function() {
            btn.prop('disabled', false).html('<i class="bi bi-send-check me-1"></i>Submit Payment for Admin Approval');
            alert('❌ Network or server error submitting payment.');
        });
    });

    $(document).on('click', '.btn-edit-cycle', function(){
        const btn = $(this);
        $('#edit_fee_id').val(btn.data('id'));
        $('#edit_student_name').val(btn.data('student'));
        $('#edit_monthly_fee').val('₹' + parseFloat(btn.data('rate') || 0).toFixed(2));
        
        const sVal = toUIDateStr(String(btn.data('start') || ''));
        const eVal = toUIDateStr(String(btn.data('end') || ''));
        const dVal = toUIDateStr(String(btn.data('due') || ''));

        const elStart = document.getElementById('edit_cycle_start');
        const elEnd = document.getElementById('edit_cycle_end');
        const elDue = document.getElementById('edit_due_date');

        if (elStart && elStart._flatpickr) elStart._flatpickr.setDate(sVal, false); else if (elStart) elStart.value = sVal;
        if (elEnd && elEnd._flatpickr) elEnd._flatpickr.setDate(eVal, false); else if (elEnd) elEnd.value = eVal;
        if (elDue && elDue._flatpickr) elDue._flatpickr.setDate(dVal, false); else if (elDue) elDue.value = dVal;

        editCycleModal.show();
    });

    $('#editCycleForm').on('submit', function(e){
        e.preventDefault();
        const submitBtn = $('#btnSaveCycle');
        submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

        $.ajax({
            url: 'student-fees.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json'
        }).done(function(res){
            submitBtn.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i>Save Billing Cycle');
            if (res.success) {
                const feeId = $('#edit_fee_id').val();
                const row = $('#feeRow_' + feeId);
                if (row.length) {
                    row.find('.cycle-cell small').text(res.cycle_display);
                    row.find('.due-cell').text(res.due_date_display);
                    const btn = row.find('.btn-edit-cycle');
                    btn.data('start', $('#edit_cycle_start').val());
                    btn.data('end', $('#edit_cycle_end').val());
                    btn.data('due', $('#edit_due_date').val());
                }
                editCycleModal.hide();
                alert('✅ ' + res.message);
            } else {
                alert('❌ ' + res.message);
            }
        }).fail(function(){
            submitBtn.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i>Save Billing Cycle');
            alert('❌ Network or server error updating billing cycle.');
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
