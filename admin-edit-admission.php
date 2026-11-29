<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/functions.php';

// --- SECURITY & ROLE CHECK ---
$allowed_roles = ['admin', 'superadmin', 'warden'];
$user_role = strtolower($_SESSION['ADMIN_ROLE'] ?? ($_SESSION['user_role'] ?? ''));

if (empty($user_role) || !in_array($user_role, $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$admin_id = intval($_SESSION['ADMIN_ID'] ?? ($_SESSION['user_id'] ?? 1));
$admin_name = $_SESSION['ADMIN_NAME'] ?? ($_SESSION['user_name'] ?? 'Admin');

$message = "";
$message_type = "";

// Handle Student Search
$search_query = trim($_GET['q'] ?? '');
$search_results = [];

if (!empty($search_query)) {
    $s_esc = $conn->real_escape_string($search_query);
    $q_sql = "
        SELECT id, application_no, full_name, contact, room_no, bed_no, monthly_fee, admission_date 
        FROM students 
        WHERE id = '$s_esc' 
           OR application_no LIKE '%$s_esc%' 
           OR full_name LIKE '%$s_esc%' 
           OR contact LIKE '%$s_esc%'
        ORDER BY id DESC LIMIT 20
    ";
    $s_res = $conn->query($q_sql);
    if ($s_res) {
        while ($r = $s_res->fetch_assoc()) {
            $search_results[] = $r;
        }
    }
}

// Handle Student Edit Selection
$student_id = intval($_GET['student_id'] ?? ($_GET['id'] ?? 0));
$student = null;

// Handle Form Submission (Save Changes)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['save_admission_changes']) || isset($_POST['save_and_return']))) {
    $edit_student_id = intval($_POST['student_id'] ?? 0);
    if ($edit_student_id <= 0) {
        $message = "Invalid student ID.";
        $message_type = "danger";
    } else {
        $data = [
            'full_name' => trim($_POST['full_name'] ?? ''),
            'contact' => trim($_POST['contact'] ?? ''),
            'whatsapp' => trim($_POST['whatsapp'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'dob' => trim($_POST['dob'] ?? ''),
            'gender' => trim($_POST['gender'] ?? 'Female'),
            'blood_group' => trim($_POST['blood_group'] ?? ''),
            'height' => trim($_POST['height'] ?? ''),
            'weight' => trim($_POST['weight'] ?? ''),
            'religion' => trim($_POST['religion'] ?? ''),
            'cast' => trim($_POST['cast'] ?? ''),
            'aadhar' => trim($_POST['aadhar'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
            'college' => trim($_POST['college'] ?? ''),
            'field' => trim($_POST['field'] ?? ''),
            'years' => trim($_POST['years'] ?? ''),
            'father_name' => trim($_POST['father_name'] ?? ''),
            'father_mobile' => trim($_POST['father_mobile'] ?? ''),
            'father_occupation' => trim($_POST['father_occupation'] ?? ''),
            'mother_name' => trim($_POST['mother_name'] ?? ''),
            'mother_mobile' => trim($_POST['mother_mobile'] ?? ''),
            'mother_occupation' => trim($_POST['mother_occupation'] ?? ''),
            'guardian_name' => trim($_POST['guardian_name'] ?? ''),
            'guardian_contact' => trim($_POST['guardian_contact'] ?? ''),
            'emergency_mobile' => trim($_POST['emergency_mobile'] ?? ''),
            'emergency1' => trim($_POST['emergency1'] ?? ''),
            'emergency2' => trim($_POST['emergency2'] ?? ''),
            'admission_date' => trim($_POST['admission_date'] ?? ''),
            'room_id' => intval($_POST['room_id'] ?? 0),
            'bed_no' => intval($_POST['bed_no'] ?? 0),
            'monthly_fee' => floatval($_POST['monthly_fee'] ?? 0),
            'billing_anchor_day' => intval($_POST['billing_anchor_day'] ?? 0)
        ];

        $error = null;
        $updated = updateStudentAdmissionDetails($conn, $edit_student_id, $data, $admin_id, $admin_name, $error);
        if ($updated) {
            $_SESSION['flash_success'] = "Student admission details for " . htmlspecialchars($data['full_name']) . " updated successfully!";
            if (isset($_POST['save_and_return'])) {
                header("Location: students.php?updated_student_id=" . $edit_student_id);
                exit();
            } else {
                $message = "Student admission details and room/bed allocation updated successfully!";
                $message_type = "success";
                $student_id = $edit_student_id;
            }
        } else {
            $message = $error ?: "Failed to update student admission details.";
            $message_type = "danger";
            $student_id = $edit_student_id;
        }
    }
}

if ($student_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Fetch all rooms for selector
$rooms_list = [];
$rq = $conn->query("SELECT id, room_no, name, floor, capacity, monthly_fee, status FROM rooms ORDER BY floor ASC, room_no ASC");
if ($rq) {
    while ($r = $rq->fetch_assoc()) {
        $rooms_list[] = $r;
    }
}

// Current student room id if allocated
$current_room_id = 0;
if ($student && !empty($student['room_no'])) {
    $r_chk = $conn->query("SELECT id FROM rooms WHERE room_no = '" . $conn->real_escape_string($student['room_no']) . "' LIMIT 1");
    if ($r_chk && $r_row = $r_chk->fetch_assoc()) {
        $current_room_id = (int)$r_row['id'];
    }
}

// Fetch Audit Logs for this student
$audit_logs = [];
if ($student) {
    $alq = $conn->query("SELECT * FROM student_audit_logs WHERE student_id = {$student['id']} ORDER BY id DESC LIMIT 20");
    if ($alq) {
        while ($ar = $alq->fetch_assoc()) {
            $audit_logs[] = $ar;
        }
    }
}

$page_title = "Edit Admission Details — Hostel Admin";
include 'includes/header.php';
?>

<style>
.card-header-gradient {
    background: linear-gradient(90deg, #1670F9 0%, #0d6efd 100%);
    color: #fff;
}
.bed-card-btn {
    border: 2px solid;
    border-radius: 10px;
    padding: 10px 8px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s;
    user-select: none;
    min-width: 90px;
}
.bed-card-btn.available {
    background: #e8f5e9;
    border-color: #198754;
    color: #155724;
}
.bed-card-btn.available:hover {
    background: #c8e6c9;
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(25, 135, 84, 0.2);
}
.bed-card-btn.selected {
    background: #0d6efd !important;
    border-color: #0b5ed7 !important;
    color: #fff !important;
    box-shadow: 0 0 0 4px rgba(13, 110, 253, 0.35) !important;
    transform: translateY(-2px);
}
.bed-card-btn.selected .badge {
    background: #fff !important;
    color: #0d6efd !important;
}
.bed-card-btn.occupied {
    background: #ffebee;
    border-color: #dc3545;
    color: #721c24;
    cursor: not-allowed;
    opacity: 0.75;
}
.bed-card-btn.current {
    background: #cfe2ff;
    border-color: #0d6efd;
    color: #084298;
}
.bed-card-btn.current:hover {
    background: #b6d4fe;
    transform: translateY(-2px);
}
.section-title {
    font-size: 1.05rem;
    font-weight: 700;
    color: #1670F9;
    border-bottom: 2px solid #e9ecef;
    padding-bottom: 8px;
    margin-bottom: 16px;
}
</style>

<main class="main-content app-main-layout">
    <div class="container-fluid py-4">

        <!-- HEADER -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-0">
                    <i class="bi bi-pencil-square text-primary me-2"></i>Edit Student Admission & Bed Allocation
                </h3>
                <small class="text-muted">Modify student personal information, guardian details, and perform safe Room/Bed reallocation.</small>
            </div>
            <div class="d-flex gap-2">
                <a href="students.php" class="btn btn-outline-primary">
                    <i class="bi bi-arrow-left me-1"></i>Back to Students Report
                </a>
                <a href="admin-pending-admissions.php" class="btn btn-outline-secondary">
                    <i class="bi bi-clock-history me-1"></i>Pending Applications
                </a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show mb-4 shadow-sm" role="alert">
                <i class="bi <?= ($message_type === 'success') ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- SEARCH CARD -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body p-4">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-8 col-lg-9">
                        <label class="form-label fw-bold">Search Student by Name, Mobile Number, Student ID, or Application No</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" class="form-control" name="q" placeholder="Enter student name, 10-digit mobile, application no or ID..." value="<?= htmlspecialchars($search_query) ?>" required>
                        </div>
                    </div>
                    <div class="col-md-4 col-lg-3">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-search me-1"></i> Search Student
                        </button>
                    </div>
                </form>

                <!-- SEARCH RESULTS LIST -->
                <?php if (!empty($search_results)): ?>
                    <div class="mt-4 pt-3 border-top">
                        <h6 class="fw-bold text-dark mb-3">Search Results (<?= count($search_results) ?> found):</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>ID</th>
                                        <th>App No</th>
                                        <th>Student Name</th>
                                        <th>Contact</th>
                                        <th>Current Room / Bed</th>
                                        <th>Monthly Fee</th>
                                        <th>Admission Date</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($search_results as $sr): ?>
                                        <tr class="<?= ($student && $student['id'] == $sr['id']) ? 'table-primary' : '' ?>">
                                            <td>#<?= $sr['id'] ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($sr['application_no'] ?: '—') ?></span></td>
                                            <td><strong><?= htmlspecialchars($sr['full_name']) ?></strong></td>
                                            <td><?= htmlspecialchars($sr['contact']) ?></td>
                                            <td>
                                                <?php if (!empty($sr['room_no'])): ?>
                                                    <span class="badge bg-primary">Room <?= htmlspecialchars($sr['room_no']) ?> (Bed <?= (int)$sr['bed_no'] ?>)</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Unallocated</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>₹<?= number_format((float)$sr['monthly_fee'], 2) ?></td>
                                            <td><?= formatUIDate($sr['admission_date']) ?></td>
                                            <td class="text-end">
                                                <a href="admin-edit-admission.php?student_id=<?= $sr['id'] ?>&q=<?= urlencode($search_query) ?>" class="btn btn-sm btn-primary">
                                                    <i class="bi bi-pencil-square me-1"></i>Edit Admission
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php elseif (!empty($search_query) && empty($search_results)): ?>
                    <div class="alert alert-warning mt-3 mb-0">
                        <i class="bi bi-exclamation-triangle me-1"></i> No students found matching "<?= htmlspecialchars($search_query) ?>". Please verify the search term.
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- EDIT FORM -->
        <?php if ($student): ?>
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header card-header-gradient py-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="mb-0 fw-bold">
                            <i class="bi bi-person-fill-gear me-2"></i>Editing Student: <?= htmlspecialchars($student['full_name']) ?> (ID: #<?= $student['id'] ?>)
                        </h5>
                        <span class="badge bg-light text-primary fw-bold px-3 py-2">
                            App No: <?= htmlspecialchars($student['application_no'] ?: 'APP-'.$student['id']) ?>
                        </span>
                    </div>
                </div>
                <div class="card-body p-4 p-md-5">
                    <form method="POST" id="editAdmissionForm">
                        <input type="hidden" name="student_id" value="<?= $student['id'] ?>">
                        <input type="hidden" name="bed_no" id="editBedNo" value="<?= (int)$student['bed_no'] ?>">

                        <!-- SECTION 1: PERSONAL & CONTACT INFORMATION -->
                        <div class="mb-4">
                            <h6 class="section-title"><i class="bi bi-person-circle me-2"></i>1. Personal & Contact Information</h6>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Student Full Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="full_name" id="editFullName" required value="<?= htmlspecialchars($student['full_name']) ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Contact Mobile <span class="text-danger">*</span></label>
                                    <input type="tel" class="form-control" name="contact" id="editContact" maxlength="10" required value="<?= htmlspecialchars($student['contact']) ?>">
                                    <div class="form-text small">10-digit mobile number</div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">WhatsApp Number</label>
                                    <input type="tel" class="form-control" name="whatsapp" maxlength="10" value="<?= htmlspecialchars($student['whatsapp'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Email Address <span class="text-muted fw-normal">(Optional)</span></label>
                                    <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($student['email'] ?? '') ?>" placeholder="student@example.com">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Date of Birth</label>
                                    <input type="text" class="form-control datepicker" name="dob" value="<?= formatUIDate($student['dob']) ?>" placeholder="DD/MM/YYYY">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Gender</label>
                                    <select class="form-select" name="gender">
                                        <option value="Female" <?= ($student['gender'] === 'Female') ? 'selected' : '' ?>>Female</option>
                                        <option value="Male" <?= ($student['gender'] === 'Male') ? 'selected' : '' ?>>Male</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Blood Group</label>
                                    <select class="form-select" name="blood_group">
                                        <option value="">-- Select --</option>
                                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bg): ?>
                                            <option value="<?= $bg ?>" <?= (($student['blood_group'] ?? '') === $bg) ? 'selected' : '' ?>><?= $bg ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Height</label>
                                    <input type="text" class="form-control" name="height" value="<?= htmlspecialchars($student['height'] ?? '') ?>" placeholder="e.g. 5'4&quot;">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Weight (kg)</label>
                                    <input type="text" class="form-control" name="weight" value="<?= htmlspecialchars($student['weight'] ?? '') ?>" placeholder="e.g. 52 kg">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Religion</label>
                                    <input type="text" class="form-control" name="religion" value="<?= htmlspecialchars($student['religion'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Caste / Category</label>
                                    <input type="text" class="form-control" name="cast" value="<?= htmlspecialchars($student['cast'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Aadhar Card Number</label>
                                    <input type="text" class="form-control" name="aadhar" maxlength="16" value="<?= htmlspecialchars($student['aadhar'] ?? '') ?>" placeholder="12-digit UID">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Reference / Source</label>
                                    <input type="text" class="form-control" name="reference" value="<?= htmlspecialchars($student['reference'] ?? '') ?>" readonly>
                                </div>
                                <div class="col-12">
                                    <label class="form-label fw-bold">Residential Address</label>
                                    <textarea class="form-control" name="address" rows="2"><?= htmlspecialchars($student['address'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 2: ACADEMIC DETAILS -->
                        <div class="mb-4">
                            <h6 class="section-title"><i class="bi bi-mortarboard-fill me-2"></i>2. Academic & Occupation Information</h6>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">College / Institution / Company</label>
                                    <input type="text" class="form-control" name="college" value="<?= htmlspecialchars($student['college'] ?? '') ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Course / Field of Study</label>
                                    <input type="text" class="form-control" name="field" value="<?= htmlspecialchars($student['field'] ?? '') ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold">Academic Year / Semester</label>
                                    <input type="text" class="form-control" name="years" value="<?= htmlspecialchars($student['years'] ?? '') ?>">
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 3: PARENT & GUARDIAN DETAILS -->
                        <div class="mb-4">
                            <h6 class="section-title"><i class="bi bi-people-fill me-2"></i>3. Parents & Emergency Contacts</h6>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Father's Name</label>
                                    <input type="text" class="form-control" name="father_name" value="<?= htmlspecialchars($student['father_name'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Father's Mobile</label>
                                    <input type="tel" class="form-control" name="father_mobile" maxlength="10" value="<?= htmlspecialchars($student['father_mobile'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Father's Occupation</label>
                                    <input type="text" class="form-control" name="father_occupation" value="<?= htmlspecialchars($student['father_occupation'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Mother's Name</label>
                                    <input type="text" class="form-control" name="mother_name" value="<?= htmlspecialchars($student['mother_name'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Mother's Mobile</label>
                                    <input type="tel" class="form-control" name="mother_mobile" maxlength="10" value="<?= htmlspecialchars($student['mother_mobile'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Mother's Occupation</label>
                                    <input type="text" class="form-control" name="mother_occupation" value="<?= htmlspecialchars($student['mother_occupation'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Local Guardian Name</label>
                                    <input type="text" class="form-control" name="guardian_name" value="<?= htmlspecialchars($student['guardian_name'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Guardian Contact Mobile</label>
                                    <input type="tel" class="form-control" name="guardian_contact" maxlength="10" value="<?= htmlspecialchars($student['guardian_contact'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Primary Emergency Mobile</label>
                                    <input type="tel" class="form-control" name="emergency_mobile" maxlength="10" value="<?= htmlspecialchars($student['emergency_mobile'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Additional Emergency Contact 1</label>
                                    <input type="tel" class="form-control" name="emergency1" maxlength="10" value="<?= htmlspecialchars($student['emergency1'] ?? '') ?>" placeholder="Mobile number">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Additional Emergency Contact 2</label>
                                    <input type="tel" class="form-control" name="emergency2" maxlength="10" value="<?= htmlspecialchars($student['emergency2'] ?? '') ?>" placeholder="Mobile number">
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 4: ROOM & BED ALLOCATION & FINANCIALS -->
                        <div class="mb-4 p-4 bg-light rounded-3 border">
                            <h6 class="section-title text-primary"><i class="bi bi-door-open-fill me-2"></i>4. Room & Bed Allocation & Financial Plan</h6>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Select Room <span class="text-danger">*</span></label>
                                    <select class="form-select" id="editRoomSelect" name="room_id" required onchange="loadEditRoomBeds(this.value)">
                                        <option value="">-- Choose Room --</option>
                                        <?php foreach ($rooms_list as $r): ?>
                                            <option value="<?= $r['id'] ?>" <?= ($r['id'] == $current_room_id) ? 'selected' : '' ?> data-fee="<?= $r['monthly_fee'] ?>" data-roomno="<?= htmlspecialchars($r['room_no']) ?>">
                                                Room <?= htmlspecialchars($r['room_no']) ?> (<?= htmlspecialchars($r['name']) ?>) • Floor <?= $r['floor'] ?> • Capacity: <?= $r['capacity'] ?> • ₹<?= number_format($r['monthly_fee'], 2) ?>/mo
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Agreed Monthly Fee / Rent (₹) <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0" class="form-control fw-bold text-primary" name="monthly_fee" id="editMonthlyFee" value="<?= htmlspecialchars($student['monthly_fee']) ?>" required oninput="checkFeeChange(this.value)">
                                    <div id="feeChangeNotice" class="alert alert-warning py-2 px-3 small mt-2 mb-0 shadow-sm" style="display:none;">
                                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                        <strong>Fee Adjustment Notice:</strong> Modifying the monthly rent updates future unpaid billing cycle schedules. Historical paid receipts, approved submissions, and issued invoices remain strictly preserved.
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Admission Date <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control datepicker" name="admission_date" id="editAdmissionDate" value="<?= formatUIDate($student['admission_date']) ?>" placeholder="DD/MM/YYYY" required>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Billing Cycle Anchor Day (1-28)</label>
                                    <input type="number" min="1" max="28" class="form-control" name="billing_anchor_day" id="editAnchorDay" value="<?= htmlspecialchars($student['billing_anchor_day'] ?? '') ?>" placeholder="e.g. 5, 15, 24">
                                    <div class="form-text small">Day of each month on which student's billing cycle starts (1-28).</div>
                                </div>

                                <!-- VISUAL BED AVAILABILITY GRID -->
                                <div class="col-12 mt-3">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                        <label class="form-label fw-bold mb-0">Select Bed <span class="text-danger">*</span></label>
                                        <div class="small d-flex gap-2 align-items-center">
                                            <span><span class="badge bg-primary">&nbsp;</span> Current Bed</span>
                                            <span><span class="badge bg-success">&nbsp;</span> Available (Green)</span>
                                            <span><span class="badge bg-danger">&nbsp;</span> Occupied (Red)</span>
                                        </div>
                                    </div>

                                    <div id="editBedGridLoading" class="text-muted small py-2" style="display:none;">
                                        <div class="spinner-border spinner-border-sm text-primary me-1"></div> Loading beds...
                                    </div>

                                    <div class="d-flex gap-2 flex-wrap p-3 border rounded-3 bg-white" id="editBedsGridContainer" style="min-height: 80px;">
                                        <span class="text-muted small m-auto">Loading bed grid...</span>
                                    </div>
                                    <div class="mt-2" id="editSelectedBedText">
                                        Current: <strong>Bed <?= htmlspecialchars($student['bed_no'] ?: 'None') ?></strong>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 5: AUDIT LOGS -->
                        <?php if (!empty($audit_logs)): ?>
                            <div class="mb-4">
                                <h6 class="section-title text-secondary"><i class="bi bi-clock-history me-2"></i>5. Recent Modification History</h6>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered table-striped align-middle small mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Timestamp</th>
                                                <th>Field Modified</th>
                                                <th>Previous Value</th>
                                                <th>New Value</th>
                                                <th>Admin</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($audit_logs as $al): ?>
                                                <tr>
                                                    <td><?= formatUIDateTime($al['created_at']) ?></td>
                                                    <td><span class="badge bg-secondary"><?= htmlspecialchars($al['field_name']) ?></span></td>
                                                    <td class="text-danger"><?= htmlspecialchars($al['old_value'] ?? '—') ?></td>
                                                    <td class="text-success fw-bold"><?= htmlspecialchars($al['new_value'] ?? '—') ?></td>
                                                    <td><?= htmlspecialchars($al['admin_name'] ?: 'Admin') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 pt-3 border-top">
                            <a href="students.php" class="btn btn-secondary px-4">
                                <i class="bi bi-x-circle me-1"></i> Cancel
                            </a>
                            <div class="d-flex gap-2">
                                <button type="submit" name="save_admission_changes" value="1" class="btn btn-outline-primary px-4 py-2 fw-semibold">
                                    <i class="bi bi-save me-1"></i> Save & Continue Editing
                                </button>
                                <button type="submit" name="save_and_return" value="1" class="btn btn-primary px-5 py-2 fw-semibold shadow-sm">
                                    <i class="bi bi-check2-circle me-1"></i> Save & Return to Students Report
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<script>
const currentBedNo = <?= (int)($student['bed_no'] ?? 0) ?>;
const currentRoomId = <?= (int)$current_room_id ?>;
const currentStudentId = <?= (int)($student['id'] ?? 0) ?>;
const originalMonthlyFee = <?= (float)($student['monthly_fee'] ?? 0) ?>;

document.addEventListener('DOMContentLoaded', () => {
    if (currentRoomId > 0) {
        loadEditRoomBeds(currentRoomId);
    }

    // Client-side submit guard
    const form = document.getElementById('editAdmissionForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const bedNo = parseInt(document.getElementById('editBedNo').value) || 0;
            const roomId = parseInt(document.getElementById('editRoomSelect').value) || 0;
            const contact = document.getElementById('editContact').value.trim();

            if (roomId <= 0) {
                e.preventDefault();
                alert('Please select an allocated room.');
                return false;
            }
            if (bedNo <= 0) {
                e.preventDefault();
                alert('Please select an available bed from the visual grid.');
                return false;
            }
            if (contact.length < 10) {
                e.preventDefault();
                alert('Contact mobile number must be at least 10 digits.');
                return false;
            }
        });
    }
});

function checkFeeChange(val) {
    const feeNotice = document.getElementById('feeChangeNotice');
    const newFee = parseFloat(val) || 0;
    if (Math.abs(newFee - originalMonthlyFee) > 0.001) {
        feeNotice.style.display = 'block';
    } else {
        feeNotice.style.display = 'none';
    }
}

function loadEditRoomBeds(roomId) {
    const container = document.getElementById('editBedsGridContainer');
    const loader = document.getElementById('editBedGridLoading');
    const bedInput = document.getElementById('editBedNo');
    const bedText = document.getElementById('editSelectedBedText');

    if (!roomId) {
        container.innerHTML = '<span class="text-muted small m-auto">Select a room above to view available beds.</span>';
        return;
    }

    loader.style.display = 'block';

    fetch('admin-pending-admissions.php?action=get_room_beds&room_id=' + roomId + '&exclude_student_id=' + currentStudentId)
        .then(r => r.json())
        .then(res => {
            loader.style.display = 'none';
            if (!res.success) {
                container.innerHTML = `<span class="text-danger small">${res.message}</span>`;
                return;
            }

            container.innerHTML = '';
            const selectedBedVal = parseInt(bedInput.value) || 0;

            res.beds.forEach(b => {
                const btn = document.createElement('div');
                const isCurrent = (parseInt(roomId) === currentRoomId && b.bed_no === currentBedNo);
                const isSelected = (b.bed_no === selectedBedVal);
                const isAvailable = b.is_available || isCurrent;

                let cls = 'bed-card-btn ';
                if (isCurrent) cls += 'current ';
                if (isSelected) cls += 'selected ';
                else if (b.is_available) cls += 'available ';
                else cls += 'occupied ';

                btn.className = cls.trim();
                btn.id = 'editBedBtn_' + b.bed_no;

                let badgeHtml = '';
                if (isCurrent) {
                    badgeHtml = '<span class="badge bg-primary" style="font-size:0.65rem;">Current Bed</span>';
                } else if (b.is_available) {
                    badgeHtml = '<span class="badge bg-success" style="font-size:0.65rem;">Available</span>';
                } else {
                    badgeHtml = '<span class="badge bg-danger" style="font-size:0.65rem;">Occupied</span>';
                }

                const bedFee = parseFloat(b.effective_monthly_fee || 0);
                btn.innerHTML = `
                    <div style="font-size:1.1rem;"><i class="bi ${isCurrent ? 'bi-person-check-fill' : (b.is_available ? 'bi-check-circle-fill' : 'bi-lock-fill')}"></i></div>
                    <strong style="font-size:0.85rem;">${b.label || ('Bed ' + b.bed_no)}</strong>
                    <div>${badgeHtml}</div>
                    ${bedFee > 0 ? `<div class="mt-1 small fw-bold">₹${bedFee.toFixed(0)}/mo</div>` : ''}
                `;

                if (isAvailable) {
                    btn.onclick = () => selectEditBed(b.bed_no, b.label || ('Bed ' + b.bed_no), isCurrent, bedFee);
                } else {
                    btn.title = 'Bed is already occupied by another student and cannot be selected';
                    btn.onclick = () => alert('Bed ' + b.bed_no + ' is currently occupied by another student. Please select an available green bed.');
                }

                container.appendChild(btn);
            });
        })
        .catch(err => {
            loader.style.display = 'none';
            container.innerHTML = `<span class="text-danger small">Error loading beds: ${err}</span>`;
        });
}

function selectEditBed(bedNo, label, isCurrent, fee) {
    document.querySelectorAll('#editBedsGridContainer .bed-card-btn').forEach(el => el.classList.remove('selected'));
    const target = document.getElementById('editBedBtn_' + bedNo);
    if (target) target.classList.add('selected');

    document.getElementById('editBedNo').value = bedNo;
    document.getElementById('editSelectedBedText').innerHTML = `<strong class="text-success"><i class="bi bi-check2-circle me-1"></i>Selected: ${label} ${isCurrent ? '(Retaining Current Bed)' : '(New Allocation)'}</strong>`;
    if (!isCurrent && fee && parseFloat(fee) > 0) {
        const feeInput = document.getElementById('editMonthlyFee');
        if (feeInput) feeInput.value = parseFloat(fee).toFixed(2);
    }
}
</script>

<?php include 'includes/footer.php'; ?>
