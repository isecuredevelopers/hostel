<?php
session_start();
// Include the database configuration
include 'includes/config.php'; 
include_once 'includes/functions.php'; 

// --- 🛑 CRITICAL FIX: Robust Access Control Check ---
// If the STUDENT_ID is not set OR the STUDENT_ROLE is not 'student', 
// redirect the user to the login page. This check must be at the start of ALL student pages.
if (!isset($_SESSION['STUDENT_ID']) || ($_SESSION['STUDENT_ROLE'] ?? null) !== 'student') {
    
    // Defensive coding: Destroy session if access is unauthorized
    session_unset();
    session_destroy();
    header("Location: student-login.php");
    exit();
}

// 💡 Data Initialization and Setup
$student_user_id = (int)$_SESSION['STUDENT_ID']; 
$page_title = "Student Dashboard | Dnyanashree Girls Hostel";

// Initialize data arrays with safe defaults
$room_info = ['room_no' => 'N/A', 'room_name' => 'N/A', 'bed_no' => 'N/A', 'mess_name' => 'Not Allotted', 'allot_date' => null];
$fees_info = ['invoice_count' => 0, 'total_paid' => 0.00];
$next_due_amount = 0.00; // <-- Initialize Next Due
$profile = [];
$checkin_info = null;
$pending_complaints = 0;
$student_profile_id = 0; // Represents students.id (the FK for room/fees)

// --- Leave Status Variables ---
$latest_leave_status = 'No Application'; // Default
$latest_leave_id = 'N/A';
$latest_leave_out_date = 'N/A';
$pending_leave_count = 0;


// ----------------------------------------------------------------------
// --- 1. Fetch Student's Profile Information (students table) ---
// ----------------------------------------------------------------------
// This links the login user (users.id) to the student profile (students.id)
$profile_sql = "SELECT id, full_name, college, field, guardian_name, contact, application_no, photo, admission_date, monthly_fee, billing_anchor_day FROM students WHERE user_id = ?";  
$stmt_profile = $conn->prepare($profile_sql);

if ($stmt_profile && $stmt_profile->bind_param("i", $student_user_id) && $stmt_profile->execute()) {
    $profile_result = $stmt_profile->get_result();
    $profile = $profile_result->fetch_assoc() ?? [];
    $stmt_profile->close();
} 


$full_name = $profile['full_name'] ?? $_SESSION['STUDENT_NAME'] ?? 'Student';
$application_id = $profile['application_no'] ?? '-';

// --- PHOTO LOGIC ---
$photo_path = $profile['photo'] ?? ''; // Get the path from the database
$display_photo_path = (!empty($photo_path) && file_exists($photo_path)) ? $photo_path : ''; 
// --- END PHOTO LOGIC ---


// *** IMPORTANT: Get the students.id for foreign key lookups (Room/Mess/Fees) ***
$student_profile_id = $profile['id'] ?? 0;


// ----------------------------------------------------------------------
// --- 2. Fetch Room & Mess Information (room_allotments, rooms, mess_allocations, mess_list) ---
// ----------------------------------------------------------------------
if ($student_profile_id > 0) {
    $room_info_sql = "
        SELECT 
            r.room_no, 
            r.name AS room_name, 
            ra.bed_no, 
            ra.allot_date,
            ml.mess_name 
        FROM room_allotments ra
        JOIN rooms r ON r.id = ra.room_id
        
        LEFT JOIN mess_allocations ma ON ma.student_id = ra.student_id AND ma.status = 'active' 
        
        LEFT JOIN mess_list ml ON ml.id = ma.mess_id
        WHERE ra.student_id = ? AND ra.status = 'allocated' 
        ORDER BY ra.id DESC LIMIT 1
    ";
    $stmt_room = $conn->prepare($room_info_sql);

    if ($stmt_room && $stmt_room->bind_param("i", $student_profile_id) && $stmt_room->execute()) {
        $room_result = $stmt_room->get_result();
        $fetched_room_info = $room_result->fetch_assoc();
        if ($fetched_room_info) {
            $room_info = array_merge($room_info, $fetched_room_info);
            // Ensure mess_name shows 'Not Allotted' if NULL came from LEFT JOIN
            if (empty($room_info['mess_name'])) {
               $room_info['mess_name'] = 'Not Allotted';
            }
        }
        $stmt_room->close();
    }
}
// ----------------------------------------------------------------------
// --- 3. Fetch Fees Information (fees table) --- [FIXED]
// ----------------------------------------------------------------------
if ($student_profile_id > 0) {
    // --- Query 3a: Get aggregates (Total Paid, Count) ---
    // [FIX] Changed SUM(amount) to SUM(paid_amount)
    $fees_info_sql = "
        SELECT COUNT(id) AS invoice_count, SUM(paid_amount) AS total_paid
        FROM fees
        WHERE student_id = ?
    ";
    $stmt_fees = $conn->prepare($fees_info_sql);

    if ($stmt_fees && $stmt_fees->bind_param("i", $student_profile_id) && $stmt_fees->execute()) {
        $fees_result = $stmt_fees->get_result();
        $fetched_fees_info = $fees_result->fetch_assoc();
        
        if ($fetched_fees_info) {
            // Cast values safely
            $fees_info['total_paid'] = (float)($fetched_fees_info['total_paid'] ?? 0.00);
            $fees_info['invoice_count'] = (int)($fetched_fees_info['invoice_count'] ?? 0);
        }
        $stmt_fees->close();
    }

    // --- Query 3b: Get latest fee details (due_date, yearly_due, payment_status, cycle dates) ---
    $next_due_date_str = 'N/A';
    $cycle_display = 'N/A';
    $is_overdue = false;
    $student_monthly_fee = (float)($profile['monthly_fee'] ?? 0.00);

    $next_due_sql = "
        SELECT yearly_due, due_date, payment_status, cycle_start_date, cycle_end_date, fee_amount_total, paid_amount 
        FROM fees 
        WHERE student_id = ? 
        ORDER BY due_date DESC, id DESC 
        LIMIT 1
    ";
    $stmt_due = $conn->prepare($next_due_sql);
    if ($stmt_due && $stmt_due->bind_param("i", $student_profile_id) && $stmt_due->execute()) {
        $due_result = $stmt_due->get_result();
        $due_row = $due_result->fetch_assoc();
        if ($due_row) {
            $next_due_amount = (float)($due_row['yearly_due'] ?? 0.00);
            if (!empty($due_row['due_date'])) {
                $next_due_date_str = formatUIDate($due_row['due_date']);
                $is_overdue = ($due_row['due_date'] < date('Y-m-d') && $next_due_amount > 0);
            }
            if (!empty($due_row['cycle_start_date']) && !empty($due_row['cycle_end_date'])) {
                $cycle_display = formatUIDate($due_row['cycle_start_date']) . ' - ' . formatUIDate($due_row['cycle_end_date']);
            }
        }
        $stmt_due->close();
    }

    // If cycle_display is still N/A, compute based on admission_date & anchor day
    if ($cycle_display === 'N/A' && !empty($profile['admission_date'])) {
        $cycleInfo = calculateBillingCycleDates($profile['admission_date'], 1, $profile['billing_anchor_day'] ?? null);
        $cycle_display = $cycleInfo['cycle_label'];
        if ($next_due_date_str === 'N/A') {
            $next_due_date_str = formatUIDate($cycleInfo['due_date']);
        }
    }

    // Fetch or generate student's 12-month schedule
    $adm = $profile['admission_date'] ?: date('Y-m-d');
    $anchor = $profile['billing_anchor_day'] ?: (int)date('j', strtotime($adm));
    generateStudent12MonthSchedule($conn, $student_profile_id, $adm, $student_monthly_fee, $anchor);
    $student_12_month_schedule = getStudent12MonthSchedule($conn, $student_profile_id);
    if (!empty($student_12_month_schedule)) {
        // ALWAYS sort strictly from January (1) to December (12)
        usort($student_12_month_schedule, function($a, $b) {
            $mA = (int)date('n', strtotime($a['cycle_start_date']));
            $mB = (int)date('n', strtotime($b['cycle_start_date']));
            if ($mA !== $mB) return $mA - $mB;
            return strcmp($a['cycle_start_date'], $b['cycle_start_date']);
        });
    }
} else {
    $student_12_month_schedule = [];
}
// ----------------------------------------------------------------------
// --- 4. Fetch Latest Check-in/Check-out Status (checkin_checkout table) ---
// ----------------------------------------------------------------------
$checkin_sql = "
    SELECT action_type, action_date, action_time 
    FROM checkin_checkout 
    WHERE student_id = ? 
    ORDER BY id DESC LIMIT 1
";
$stmt_checkin = $conn->prepare($checkin_sql);

if ($stmt_checkin && $stmt_checkin->bind_param("i", $student_profile_id) && $stmt_checkin->execute()) {
    $checkin_result = $stmt_checkin->get_result();
    $checkin_info = $checkin_result->fetch_assoc();
    $stmt_checkin->close();
}

// ----------------------------------------------------------------------
// --- 5. Fetch Latest Leave Application Status (student_leaves) ---
// ----------------------------------------------------------------------
$leave_sql = "
    SELECT id, status, out_date
    FROM student_leaves
    WHERE student_id = ?
    ORDER BY requested_at DESC LIMIT 1
";
$stmt_leave = $conn->prepare($leave_sql);

if ($stmt_leave && $stmt_leave->bind_param("i", $student_profile_id) && $stmt_leave->execute()) {
    $leave_result = $stmt_leave->get_result();
    $latest_leave_info = $leave_result->fetch_assoc();
    
    if ($latest_leave_info) {
        $latest_leave_status = htmlspecialchars($latest_leave_info['status']);
        $latest_leave_id = htmlspecialchars($latest_leave_info['id']);
        $latest_leave_out_date = formatUIDate($latest_leave_info['out_date']);
    }
    $stmt_leave->close();
}

// ----------------------------------------------------------------------
// --- 6. Count Pending Leave Requests ---
// ----------------------------------------------------------------------
$pending_leave_sql = "
    SELECT COUNT(id) AS pending_count 
    FROM student_leaves 
    WHERE student_id = ? AND status = 'Pending'
";
$stmt_pending_leave = $conn->prepare($pending_leave_sql);

if ($stmt_pending_leave && $stmt_pending_leave->bind_param("i", $student_profile_id) && $stmt_pending_leave->execute()) {
    $pending_leave_count = $stmt_pending_leave->get_result()->fetch_assoc()['pending_count'] ?? 0;
    $stmt_pending_leave->close();
}

// ----------------------------------------------------------------------
// --- 7. Count Pending Complaints (student_complaints table) ---
// ----------------------------------------------------------------------
$complaints_sql = "
    SELECT COUNT(id) AS pending_count 
    FROM student_complaints 
    WHERE student_id = ? AND status != 'Resolved'
";
$stmt_complaints = $conn->prepare($complaints_sql);

if ($stmt_complaints && $stmt_complaints->bind_param("i", $student_profile_id) && $stmt_complaints->execute()) {
    $complaints_result = $stmt_complaints->get_result();
    $pending_complaints = $complaints_result->fetch_assoc()['pending_count'] ?? 0;
    $stmt_complaints->close();
}


// Determine Gate Pass Status based on last checkin/checkout action
$gate_pass_status = 'IN HOSTEL'; // Default status if no records exist
$last_action_date = 'N/A';
$last_action_type = 'N/A';

if ($checkin_info) {
    $last_action_type = ucfirst($checkin_info['action_type']);
    if ($checkin_info['action_type'] === 'checkout') {
        $gate_pass_status = 'OUTSIDE (Gate Pass)';
    } else {
        $gate_pass_status = 'IN HOSTEL';
    }
    $last_action_date = date('d M, h:i A', strtotime($checkin_info['action_date'] . ' ' . $checkin_info['action_time']));
}


include 'includes/header-2.php'; 
?>

<style>
/* --- Global Styles & Layout --- */
.main-content { padding: 15px; } 
.dashboard-grid {
    display: grid;
    grid-template-columns: 1fr; /* Default to single column for mobile */
    gap: 20px; 
    margin-top: 15px;
}

/* --- Welcome/Profile Header (RESPONSIVE) --- */
.profile-header {
    background: #ffffff;
    padding: 20px; 
    border-radius: 15px;
    box-shadow: 0 4px 18px rgba(0,0,0,0.05);
    display: flex;
    flex-direction: column; /* Default stack for mobile */
    align-items: flex-start;
    gap: 15px;
}
.profile-details {
    display: flex;
    align-items: center;
    gap: 15px;
    width: 100%; 
}

/* Added cursor pointer to indicate it's clickable */
.profile-details a { 
    cursor: pointer;
}

.profile-avatar {
    width: 60px; 
    height: 60px;
    border-radius: 50%;
    background: #e9ecef;
    display: grid;
    place-items: center;
    font-size: 2rem;
    color: #6a11cb;
    overflow: hidden; /* Photo will be clipped to the circle */
    transition: transform 0.2s;
}
.profile-avatar:hover {
    transform: scale(1.05); /* Slight zoom effect on hover */
}
.profile-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover; /* Ensures photo covers the circular area without distortion */
}
.profile-info h2 {
    font-weight: 700;
    font-size: 1.5rem; 
    color: #343a40;
    margin-bottom: 0;
}
.profile-info p {
    font-size: 0.9rem;
    color: #6c757d;
    margin: 0;
}
.quick-access-buttons {
    display: flex;
    gap: 10px;
    width: 100%; 
    flex-direction: column; /* Stack buttons vertically on mobile */
}
.quick-access-buttons .btn {
    width: 100%; 
}

/* --- General Card Styles (Original Design Preserved) --- */
.dash-card {
    background: #fff;
    border-radius: 15px;
    padding: 20px;
    box-shadow: 0 3px 15px rgba(0,0,0,0.06); 
    display: flex;
    flex-direction: column;
    transition: all 0.3s ease;
}
.dash-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.1);
}

.dash-card-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}
.dash-card-icon {
    font-size: 1.5rem; 
    width: 45px;
    height: 45px;
    display: grid;
    place-items: center;
    border-radius: 10px; 
    color: #fff;
}
/* Color schemes (Original Design) */
.icon-profile { background: linear-gradient(135deg, #667eea, #764ba2); }
.icon-room { background: linear-gradient(135deg, #2af598, #009efd); }
.icon-fees { background: linear-gradient(135deg, #f6d365, #fda085); }
.icon-gatepass { background: linear-gradient(135deg, #FF6B6B, #EE4D4D); } 
.icon-actions { background: linear-gradient(135deg, #ff758c, #ff7eb3); } 
.icon-complaint { background: linear-gradient(135deg, #0d6efd, #0aa19d); }

.dash-card-header h4 {
    margin: 0;
    font-size: 1.1rem;
    font-weight: 600;
    color: #343a40;
}

.dash-card-body .info-row {
    padding: 8px 0;
    font-size: 0.95rem;
    border-bottom: 1px dashed #f1f1f1; 
    display: flex;
    justify-content: space-between;
}
.dash-card-body .info-row:last-child {
    border-bottom: none;
}
.info-row .label {
    color: #6c757d;
    font-weight: 400; 
}
.info-row .value {
    color: #212529;
    font-weight: 600;
}
.value .badge {
    font-weight: 500;
}

/* --- Media Queries for Tablet/Desktop Layout (Responsiveness) --- */
@media (min-width: 576px) {
    .main-content { padding: 20px; }
    
    .profile-header {
        flex-direction: row; /* Tablet+ devices: Horizontal layout */
        align-items: center;
        padding: 25px;
    }
    .profile-details {
        width: auto;
    }
    .quick-access-buttons {
        flex-direction: row; /* Buttons back to horizontal */
        width: auto;
    }
    .quick-access-buttons .btn {
        width: auto;
    }
    
    .dashboard-grid {
        grid-template-columns: repeat(2, 1fr); /* 2 columns on small tablets */
        gap: 20px;
    }
    
    .grid-span-2 { 
        grid-column: span 2;
    }
}

@media (min-width: 992px) {
    .dashboard-grid {
        grid-template-columns: repeat(3, minmax(250px, 1fr)); /* 3 columns on desktop */
        gap: 24px;
    }
    .grid-span-2 { 
        grid-column: span 2;
    }
    .profile-avatar {
        width: 70px; 
        height: 70px;
        font-size: 2.5rem;
    }
    .dash-card-icon {
        font-size: 1.8rem;
        width: 50px;
        height: 50px;
    }
    .dash-card-header h4 {
        font-size: 1.2rem;
    }
}
</style>

<div class="main-content">
    <div class="container-fluid">
        <div class="profile-header">
            <div class="profile-details">
                <a href="#" data-bs-toggle="modal" data-bs-target="#photoViewModal" class="text-decoration-none">
                    <div class="profile-avatar">
                        <?php 
                        if (!empty($display_photo_path)): 
                        ?>
                            <img src="<?= htmlspecialchars($display_photo_path) ?>" alt="Student Photo">
                        <?php else: ?>
                            <i class="bi bi-person-fill"></i>
                        <?php endif; ?>
                    </div>
                </a>
            <div class="profile-info">
                    <h2 class="mb-0">Welcome back, <?= htmlspecialchars($full_name) ?>!</h2>
                    <p>Application ID: <span class="fw-bold text-primary"><?= htmlspecialchars($application_id) ?></span> | College: <?= htmlspecialchars($profile['college'] ?? '-') ?></p>
                </div>
            </div>
            <div class="quick-access-buttons">
                <a href="students-mess-menu.php" class="btn btn-outline-primary"><i class="bi bi-basket3"></i> Mess Menu</a>
                <a href="complaints.php" class="btn btn-outline-danger"><i class="bi bi-megaphone"></i> Complaint (<?= $pending_complaints ?>)</a>
            </div>
        </div>

        <div class="dashboard-grid">
            
            <div class="dash-card">
                <div class="dash-card-header">
                    <div class="dash-card-icon icon-profile"><i class="bi bi-person-circle"></i></div>
                    <h4>My Details</h4>
                </div>
                <div class="dash-card-body">
                    <div class="info-row"><span class="label">Course/Field</span><span class="value"><?= htmlspecialchars($profile['field'] ?? '-') ?></span></div>
                    <div class="info-row"><span class="label">Guardian</span><span class="value"><?= htmlspecialchars($profile['guardian_name'] ?? '-') ?></span></div>
                    <div class="info-row"><span class="label">Contact</span><span class="value"><?= htmlspecialchars($profile['contact'] ?? '-') ?></span></div>
                    <div class="info-row"><span class="label">Hostel Status</span><span class="value"><span class="badge bg-success">Active</span></span></div>
                </div>
            </div>

            <div class="dash-card">
                <div class="dash-card-header">
                    <div class="dash-card-icon icon-room"><i class="bi bi-house-door-fill"></i></div>
                    <h4>Room & Mess Allotment</h4>
                </div>
                <div class="dash-card-body">
                    <div class="info-row">
                        <span class="label">Room</span>
                        <span class="value">
                            <?= htmlspecialchars($room_info['room_no']) ?> 
                            <?php if (!empty($room_info['room_name']) && $room_info['room_name'] !== $room_info['room_no']): ?>
                                (<?= htmlspecialchars($room_info['room_name']) ?>)
                            <?php endif; ?>
                        </span>
                    </div>
                    
                    <div class="info-row"><span class="label">Bed No</span><span class="value"><span class="badge bg-primary"><?= htmlspecialchars($room_info['bed_no']) ?></span></span></div>
                    
                    <div class="info-row"><span class="label">Mess Service</span><span class="value"><?= htmlspecialchars($room_info['mess_name']) ?></span></div>
                    
                    <div class="info-row"><span class="label">Allotment Date</span><span class="value"><?= isset($room_info['allot_date']) ? formatUIDate($room_info['allot_date']) : 'N/A' ?></span></div>
                </div>
            </div>
            
            <div class="dash-card">
                <div class="dash-card-header">
                    <div class="dash-card-icon icon-gatepass"><i class="bi bi-geo-alt-fill"></i></div>
                    <h4>Gate Pass & Check-In Status</h4>
                </div>
                <div class="dash-card-body">
                    <div class="info-row">
                        <span class="label">Latest App Status</span>
                        <span class="value">
                            <?php
                                $badge_class = 'secondary';
                                $icon = 'bi-file-earmark';
                                if ($latest_leave_status === 'Approved') {
                                    $badge_class = 'success';
                                    $icon = 'bi-check-circle-fill';
                                } elseif ($latest_leave_status === 'Pending') {
                                    $badge_class = 'warning';
                                    $icon = 'bi-hourglass-split';
                                } elseif ($latest_leave_status === 'Rejected') {
                                    $badge_class = 'danger';
                                    $icon = 'bi-x-octagon-fill';
                                }
                            ?>
                            <span class="badge bg-<?= $badge_class ?>">
                                <i class="bi <?= $icon ?> me-1"></i>
                                <?= htmlspecialchars($latest_leave_status) ?>
                            </span>
                        </span>
                    </div>
                    <?php if ($latest_leave_status !== 'No Application'): ?>
                        <div class="info-row">
                            <span class="label">Departure Date</span>
                            <span class="value"><?= $latest_leave_out_date ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <div class="info-row">
                        <span class="label">Current Hosteling</span>
                        <span class="value">
                            <?php
                                $gate_badge_class = 'secondary';
                                if ($gate_pass_status === 'IN HOSTEL') {
                                    $gate_badge_class = 'success';
                                } elseif ($gate_pass_status === 'OUTSIDE (Gate Pass)') {
                                    $gate_badge_class = 'danger';
                                }
                            ?>
                            <span class="badge bg-<?= $gate_badge_class ?>">
                                <?= htmlspecialchars($gate_pass_status) ?>
                            </span>
                        </span>
                    </div>
                    <div class="info-row"><span class="label">Last Action (In/Out)</span><span class="value"><?= htmlspecialchars($last_action_type) ?></span></div>
                    <div class="info-row"><span class="label">Time/Date</span><span class="value"><?= htmlspecialchars($last_action_date) ?></span></div>
                    
                    <a href="apply-leave.php" class="btn btn-sm btn-outline-danger mt-3 w-100">
                        Apply for Gate Pass 
                        <?php if ($pending_leave_count > 0): ?>
                            <span class="badge bg-danger ms-1"><?= $pending_leave_count ?> Pending</span>
                        <?php endif; ?>
                    </a>
                </div>
            </div>
            
            <div class="dash-card">
                <div class="dash-card-header">
                    <div class="dash-card-icon icon-fees"><i class="bi bi-wallet-fill"></i></div>
                    <h4>Hostel Fees & Cycle</h4>
                </div>
                <div class="dash-card-body">
                    <div class="info-row"><span class="label">Monthly Rate</span><span class="value text-primary fw-bold">₹ <?= number_format($student_monthly_fee, 2) ?></span></div>
                    <div class="info-row"><span class="label">Billing Cycle</span><span class="value"><small class="badge bg-light text-dark border"><?= htmlspecialchars($cycle_display) ?></small></span></div>
                    <div class="info-row"><span class="label">Next Due Date</span><span class="value fw-bold <?= ($is_overdue ? 'text-danger' : 'text-warning') ?>"><?= $next_due_date_str ?></span></div>
                    <div class="info-row"><span class="label">Pending Balance</span><span class="value <?= ($next_due_amount > 0 ? 'text-danger fw-bold' : 'text-success') ?>">₹ <?= number_format($next_due_amount, 2) ?></span></div>
                    <div class="info-row"><span class="label">Total Paid</span><span class="value text-success">₹ <?= number_format($fees_info['total_paid'], 2) ?></span></div>
                    <div class="d-flex gap-2 mt-3">
                        <a href="student-fee-payment.php" class="btn btn-sm btn-primary flex-grow-1 fw-bold shadow-sm"><i class="bi bi-credit-card me-1"></i> Pay Fees</a>
                        <a href="student-invoices.php" class="btn btn-sm btn-outline-dark"><i class="bi bi-receipt me-1"></i> Receipts</a>
                    </div>
                </div>
            </div>

            <!-- 📅 12-MONTH FEE SCHEDULE TIMELINE CARD -->
            <div class="dash-card grid-span-2">
                <div class="dash-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="dash-card-icon" style="background: linear-gradient(135deg, #0d6efd, #0dcaf0);"><i class="bi bi-calendar3"></i></div>
                        <h4 class="mb-0">12-Month Billing Schedule Timeline</h4>
                    </div>
                    <div class="d-flex align-items-center gap-2 small flex-wrap">
                        <a href="student-fee-payment.php" class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-semibold me-2">
                            <i class="bi bi-credit-card me-1"></i> Pay Fees
                        </a>
                        <span><span class="badge bg-success me-1">Paid</span></span>
                        <span><span class="badge bg-warning text-dark me-1">Pending Approval</span></span>
                        <span><span class="badge bg-danger me-1">Unpaid</span></span>
                    </div>
                </div>
                <div class="dash-card-body">
                    <div class="row g-2">
                        <?php if (!empty($student_12_month_schedule)): ?>
                            <?php foreach ($student_12_month_schedule as $msch): 
                                $st = strtolower($msch['status']);
                                $bColor = '#dc3545';
                                $bgCard = '#fff8f8';
                                $badgeCls = 'bg-danger';
                                $stLabel = 'UNPAID';
                                if ($st === 'paid') {
                                    $bColor = '#198754';
                                    $bgCard = '#f0fbf4';
                                    $badgeCls = 'bg-success';
                                    $stLabel = 'PAID';
                                } elseif ($st === 'submitted') {
                                    $bColor = '#fd7e14';
                                    $bgCard = '#fff9f4';
                                    $badgeCls = 'bg-warning text-dark';
                                    $stLabel = 'SUBMITTED';
                                } elseif ($st === 'rejected') {
                                    $bColor = '#dc3545';
                                    $bgCard = '#fff5f5';
                                    $badgeCls = 'bg-danger';
                                    $stLabel = 'REJECTED';
                                }
                            ?>
                                <div class="col-6 col-md-4 col-lg-3">
                                    <div class="p-2 rounded-3 border" style="border-color: <?= $bColor ?> !important; background: <?= $bgCard ?>;">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <strong class="text-dark fw-bold" style="font-size:0.85rem;"><?= date('F Y', strtotime($msch['cycle_start_date'])) ?></strong>
                                            <span class="badge <?= $badgeCls ?>" style="font-size:0.7rem;"><?= $stLabel ?></span>
                                        </div>
                                        <small class="text-muted d-block" style="font-size:0.75rem;">
                                            <?= formatUIDate($msch['cycle_start_date']) ?> – <?= formatUIDate($msch['cycle_end_date']) ?>
                                        </small>
                                        <div class="fw-bold text-primary mt-1" style="font-size:0.85rem;">
                                            ₹<?= number_format($msch['fee_amount'], 2) ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12 text-muted text-center py-3">Schedule will be generated once room allocation is assigned.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="dash-card grid-span-2 announcement-card">
                <h4><i class="bi bi-bell-fill"></i> Hostel Announcements</h4>

                <?php
                // ✅ Fetch notifications for Students or for All users (FIXED: Added check for NULL or empty audience)
                $notifications_sql = "
                    SELECT id, title, message, file_path, file_name, created_at
                    FROM notifications
                    WHERE audience IN ('All', 'Students') OR audience IS NULL OR audience = ''
                    ORDER BY created_at DESC
                    LIMIT 10
                ";
                $notifications_result = $conn->query($notifications_sql);

                if ($notifications_result && $notifications_result->num_rows > 0):
                    while ($notice = $notifications_result->fetch_assoc()):
                        $notice_date = date('d M Y, h:i A', strtotime($notice['created_at']));
                        $file_download_html = '';

                        if (!empty($notice['file_path']) && file_exists($notice['file_path'])) {
                            $file_download_html = '
                                <div class="mt-2">
                                    <a href="'.htmlspecialchars($notice['file_path']).'" 
                                        class="btn btn-sm btn-outline-primary" 
                                        download>
                                        <i class="bi bi-file-earmark-arrow-down"></i> Download Attachment
                                    </a>
                                </div>';
                        }
                ?>
                    <div class="alert alert-info mb-3" role="alert">
                        <small class="float-end text-muted"><?= $notice_date ?></small>
                        <strong><?= htmlspecialchars($notice['title']) ?></strong><br>
                        <?= nl2br(htmlspecialchars($notice['message'])) ?>
                        <?= $file_download_html ?>
                    </div>
                <?php 
                    endwhile; 
                else: 
                ?>
                    <div class="alert alert-secondary" role="alert">
                        No announcements available at the moment.
                    </div>
                <?php endif; ?>
            </div>
            
        </div> </div>
</div>

<div class="modal fade" id="photoViewModal" tabindex="-1" aria-labelledby="photoViewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="photoViewModalLabel">Student Photo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <?php 
                if (!empty($display_photo_path)): 
                ?>
                    <img src="<?= htmlspecialchars($display_photo_path) ?>" class="img-fluid rounded shadow-sm" alt="Student Photo - Large View">
                <?php else: ?>
                    <p>Photo not available.</p>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<?php 
// Ensure your footer.php includes the Bootstrap JavaScript Bundle (e.g., bootstrap.bundle.min.js) 
// for the modal to work.
include 'includes/footer.php'; 
?>