<?php
ob_start();
session_start();
include 'includes/config.php';

// Access Control
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') ||
            (isset($_SESSION['ADMIN_ROLE']) && in_array(strtolower($_SESSION['ADMIN_ROLE']), ['admin', 'superadmin', 'warden']));
if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

$current_staff_id = $_SESSION['user_id'] ?? 'Unknown Staff';
$success_message = '';
$error_message = '';

include_once 'includes/functions.php';

// --- AJAX ACTION: GET APPROVED GROUP VISITORS ---
if (isset($_GET['action']) && $_GET['action'] === 'get_approved_group') {
    header('Content-Type: application/json');
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid visitor ID']);
        exit();
    }
    
    $chk = $conn->query("SELECT id, parent_visitor_id, person_to_meet, time_in FROM visitors WHERE id = {$id} LIMIT 1");
    $main = $chk ? $chk->fetch_assoc() : null;
    if (!$main) {
        echo json_encode(['success' => false, 'message' => 'Visitor record not found']);
        exit();
    }

    $parent_id = !empty($main['parent_visitor_id']) ? (int)$main['parent_visitor_id'] : (int)$main['id'];
    
    $stmt = $conn->prepare("SELECT id, visitor_name, mobile, address, relation, purpose, time_in, time_out, status FROM visitors WHERE id = ? OR parent_visitor_id = ? ORDER BY id ASC");
    $stmt->bind_param("ii", $parent_id, $parent_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $visitors_list = [];
    $num = 1;
    while ($r = $res->fetch_assoc()) {
        $visitors_list[] = [
            'num' => $num++,
            'id' => (int)$r['id'],
            'name' => $r['visitor_name'],
            'mobile' => $r['mobile'],
            'relation' => $r['relation'] ?: 'Visitor',
            'purpose' => $r['purpose'],
            'address' => $r['address'],
            'time_in' => formatUIDateTime($r['time_in']),
            'status' => $r['status'] ?: 'approved'
        ];
    }
    $stmt->close();

    echo json_encode([
        'success' => true,
        'parent_id' => $parent_id,
        'student' => $main['person_to_meet'],
        'visit_date' => formatUIDate($main['time_in']),
        'raw_date' => date('Y-m-d', strtotime($main['time_in'])),
        'visitors' => $visitors_list
    ]);
    exit();
}

// --- AJAX ACTION: ADD EXTRA VISITOR ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_extra_visitor') {
    header('Content-Type: application/json');
    $parent_id = intval($_POST['parent_visitor_id'] ?? 0);
    $name = trim($_POST['visitor_name'] ?? '');
    $mobile = trim($_POST['visitor_mobile'] ?? '');
    $relation = trim($_POST['visitor_relation'] ?? '');
    $visit_date = parseUIDateToDB($_POST['visit_date'] ?? date('Y-m-d'));
    $visit_time = trim($_POST['visit_time'] ?? date('H:i:s'));
    $purpose = trim($_POST['purpose'] ?? 'Student Visit');
    $address = trim($_POST['visitor_address'] ?? '');

    if ($parent_id <= 0 || empty($name) || empty($mobile) || empty($relation)) {
        echo json_encode(['success' => false, 'message' => 'Please fill in all required fields (Name, Mobile, Relation).']);
        exit();
    }

    $p_res = $conn->query("SELECT id, parent_visitor_id, person_to_meet, address, time_in FROM visitors WHERE id = {$parent_id} LIMIT 1");
    $p_row = $p_res ? $p_res->fetch_assoc() : null;
    if (!$p_row) {
        echo json_encode(['success' => false, 'message' => 'Original visitor record not found.']);
        exit();
    }
    $actual_parent_id = !empty($p_row['parent_visitor_id']) ? (int)$p_row['parent_visitor_id'] : (int)$p_row['id'];
    $person_to_meet = $p_row['person_to_meet'];
    if (empty($address)) $address = $p_row['address'];

    $full_time_in = $visit_date . ' ' . (strlen($visit_time) === 5 ? $visit_time . ':00' : $visit_time);
    $current_staff_id = $_SESSION['user_id'] ?? 'Admin';

    $stmt = $conn->prepare("INSERT INTO visitors (parent_visitor_id, visitor_name, mobile, address, relation, status, purpose, person_to_meet, time_in, entry_by) VALUES (?, ?, ?, ?, ?, 'approved', ?, ?, ?, ?)");
    $stmt->bind_param("issssssss", $actual_parent_id, $name, $mobile, $address, $relation, $purpose, $person_to_meet, $full_time_in, $current_staff_id);

    if ($stmt->execute()) {
        $new_id = $conn->insert_id;
        $stmt->close();
        echo json_encode([
            'success' => true,
            'message' => 'Additional visitor successfully added to approved visit!',
            'new_visitor' => [
                'id' => $new_id,
                'name' => $name,
                'mobile' => $mobile,
                'relation' => $relation,
                'purpose' => $purpose,
                'time_in' => formatUIDateTime($full_time_in)
            ]
        ]);
        exit();
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        exit();
    }
}

/* ---------- FETCH STUDENTS & STAFF ---------- */
$students = $staff = $student_list = $staff_list = [];

$students_result = $conn->query("SELECT user_id, full_name, room_no FROM students ORDER BY full_name ASC");
if ($students_result) {
    while ($s = $students_result->fetch_assoc()) {
        $student_list[] = [
            'id' => $s['user_id'],
            'name' => "{$s['full_name']} (Room: {$s['room_no']})"
        ];
    }
}

$staff_result = $conn->query("SELECT staff_code, name, designation FROM hostel_staff ORDER BY name ASC");
if ($staff_result) {
    while ($s = $staff_result->fetch_assoc()) {
        $staff_list[] = [
            'id' => $s['staff_code'],
            'name' => "{$s['name']} ({$s['designation']})"
        ];
    }
}

/* ---------- RECORD EXIT TIME ---------- */
if (isset($_GET['action'], $_GET['id']) && $_GET['action'] === 'exit' && is_numeric($_GET['id'])) {
    $visitor_id = intval($_GET['id']);
    $check_stmt = $conn->prepare("SELECT id, time_out FROM visitors WHERE id = ?");
    $check_stmt->bind_param("i", $visitor_id);
    $check_stmt->execute();
    $check_row = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();

    if ($check_row && !$check_row['time_out']) {
        $update_stmt = $conn->prepare("UPDATE visitors SET time_out = NOW(), exit_by = ? WHERE id = ?");
        $update_stmt->bind_param("si", $current_staff_id, $visitor_id);
        $success_message = $update_stmt->execute() ? "Visitor exit time recorded." : "Error: " . $update_stmt->error;
        $update_stmt->close();
    } else {
        $error_message = $check_row ? "Exit already recorded." : "Invalid visitor ID.";
    }
}

/* ---------- NEW VISITOR ENTRY ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['log_entry'])) {
    $visitor_name = trim($_POST['visitor_name']);
    $visitor_mobile = trim($_POST['visitor_mobile']);
    $visitor_address = trim($_POST['visitor_address']);
    $purpose = trim($_POST['purpose']);
    $person_to_meet = trim($_POST['person_to_meet']);
    $visitor_relation = trim($_POST['visitor_relation'] ?? '');
    $person_type = $_POST['person_type'] ?? 'student';
    $id_proof_path = NULL;

    // File Upload
    if (isset($_FILES['id_proof_file']) && $_FILES['id_proof_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/id_proofs/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        $file_name = uniqid() . '_' . preg_replace("/[^a-zA-Z0-9\._-]/", "", basename($_FILES['id_proof_file']['name']));
        $destination = $upload_dir . $file_name;
        if (move_uploaded_file($_FILES['id_proof_file']['tmp_name'], $destination)) {
            $id_proof_path = $destination;
        } else {
            $error_message = "Failed to upload ID proof. Check folder permissions.";
        }
    }

    if (empty($error_message)) {
        if (empty($visitor_name) || empty($visitor_mobile) || empty($visitor_address) || empty($purpose) || empty($person_to_meet)) {
            $error_message = "Please fill in all required fields.";
        } elseif ($person_type === 'student' && empty($visitor_relation)) {
            $error_message = "Relation to student is required.";
        } else {
            $insert_stmt = $conn->prepare("
                INSERT INTO visitors (visitor_name, mobile, address, relation, purpose, person_to_meet, id_proof_path, time_in, entry_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)
            ");
            $insert_stmt->bind_param("ssssssss", $visitor_name, $visitor_mobile, $visitor_address, $visitor_relation, $purpose, $person_to_meet, $id_proof_path, $current_staff_id);
            if ($insert_stmt->execute()) {
                $success_message = "Visitor successfully registered.";
            } else {
                $error_message = "Database error: " . $insert_stmt->error;
            }
        }
    }
}

/* ---------- FETCH VISITOR LIST (Today) ---------- */
$result = $conn->query("
    SELECT id, visitor_name, mobile, address, relation, purpose, person_to_meet, id_proof_path, time_in, time_out
    FROM visitors WHERE DATE(time_in) = CURDATE()
    ORDER BY time_out IS NULL DESC, time_in DESC
");
$visitors = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$page_title = "Visitors Register | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
/* ✅ Responsive Enhancements */
@media (max-width: 992px) {
    .table-responsive { font-size: 0.9rem; }
    .form-label { font-size: 0.95rem; }
    h4.fw-bold { font-size: 1.25rem; }
}
@media (max-width: 768px) {
    .main-content { margin-left: 0 !important; padding: 10px; }
    .card-header { font-size: 1rem; text-align: center; }
    .btn { width: 100%; margin-bottom: 8px; }
    .table th, .table td { white-space: nowrap; }
}
@media (max-width: 576px) {
    .form-label { font-size: 0.85rem; }
    .table { font-size: 0.8rem; }
}
</style>

<main class="main-content" style="background:#f8f9fa; min-height:100vh;">
    <div class="container-fluid py-4">

        <h4 class="fw-bold text-primary mb-4">
            <i class="bi bi-person-badge-fill me-2"></i>Visitors Register
        </h4>

        <?php if ($success_message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= $success_message ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?= $error_message ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- ✅ Visitor Entry Form -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-success text-white fw-bold">Log New Visitor Entry</div>
            <div class="card-body">
                <form method="POST" action="" enctype="multipart/form-data">
                    <h6 class="text-muted border-bottom pb-2 mb-3">Visitor Information</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4 col-sm-6">
                            <label class="form-label">Name</label>
                            <input type="text" class="form-control" name="visitor_name" required>
                        </div>
                        <div class="col-md-4 col-sm-6">
                            <label class="form-label">Mobile</label>
                            <input type="tel" class="form-control" name="visitor_mobile" pattern="[0-9]{10}" required>
                        </div>
                        <div class="col-md-4 col-sm-12">
                            <label class="form-label">Address</label>
                            <input type="text" class="form-control" name="visitor_address" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">ID Proof (Optional)</label>
                            <input type="file" class="form-control" name="id_proof_file" accept=".jpg,.jpeg,.png,.pdf">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Purpose of Visit</label>
                            <input type="text" class="form-control" name="purpose" required>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label d-block">Meeting Type</label>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="person_type" value="student" checked onchange="updatePersonToMeetDropdown()">
                                <label class="form-check-label">Student</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="person_type" value="staff" onchange="updatePersonToMeetDropdown()">
                                <label class="form-check-label">Staff</label>
                            </div>
                        </div>
                        <div class="col-md-4" id="relation-field-group">
                            <label class="form-label">Relation to Student</label>
                            <input type="text" class="form-control" name="visitor_relation" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Person to Meet</label>
                            <select class="form-select" id="person_to_meet_select" name="person_to_meet" required>
                                <option value="">--- Select ---</option>
                            </select>
                        </div>
                    </div>

                    <div class="mt-4">
                        <button type="submit" name="log_entry" class="btn btn-success">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Submit Entry
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ✅ Visitor Log Table -->
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white fw-bold">Today's Visitors (<?= formatUIDate(date('Y-m-d')) ?>)</div>
            <div class="card-body table-responsive">
                <?php if (empty($visitors)): ?>
                    <p class="text-center text-muted py-5">
                        <i class="bi bi-info-circle me-1"></i>No visitors recorded today.
                    </p>
                <?php else: ?>
                    <table class="table table-striped table-hover align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Mobile</th>
                                <th>Address</th>
                                <th>Meeting</th>
                                <th>Relation</th>
                                <th>Purpose</th>
                                <th>ID Proof</th>
                                <th>Time In / Out</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody class="text-center">
                            <?php foreach ($visitors as $i => $v): ?>
                                <tr class="<?= $v['time_out'] ? '' : 'table-warning' ?>">
                                    <td><?= $i+1 ?></td>
                                    <td><strong><?= htmlspecialchars($v['visitor_name']) ?></strong></td>
                                    <td><?= htmlspecialchars($v['mobile']) ?></td>
                                    <td><?= htmlspecialchars($v['address']) ?></td>
                                    <td><?= htmlspecialchars($v['person_to_meet']) ?></td>
                                    <td><?= htmlspecialchars($v['relation'] ?: '—') ?></td>
                                    <td><?= htmlspecialchars($v['purpose']) ?></td>
                                    <td>
                                        <?php if ($v['id_proof_path']): ?>
                                            <a href="<?= htmlspecialchars($v['id_proof_path']) ?>" target="_blank" class="btn btn-sm btn-info text-white">View</a>
                                        <?php else: ?>N/A<?php endif; ?>
                                    </td>
                                    <td>
                                        <small>IN: <?= formatUIDateTime($v['time_in']) ?></small><br>
                                        <small class="text-danger">OUT: <?= $v['time_out'] ? formatUIDateTime($v['time_out']) : '<span class="badge bg-danger">Pending</span>' ?></small>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1 justify-content-center flex-wrap">
                                            <button type="button" class="btn btn-sm btn-success btn-approved-visitors"
                                                data-id="<?= $v['id'] ?>"
                                                title="View Approved Visit & Add Another Visitor">
                                                <i class="bi bi-person-plus-fill me-1"></i>+ Add Another Visitor
                                            </button>
                                            <?php if (!$v['time_out']): ?>
                                                <a href="?action=exit&id=<?= $v['id'] ?>" onclick="return confirm('Record exit for <?= addslashes($v['visitor_name']) ?>?');" class="btn btn-sm btn-danger">
                                                    <i class="bi bi-box-arrow-in-left"></i> Exit
                                                </a>
                                            <?php else: ?>
                                                <span class="badge bg-success align-self-center">Done</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<!-- ==================================================== -->
<!-- APPROVED VISITORS DETAILS MODAL                      -->
<!-- ==================================================== -->
<div class="modal fade" id="approvedVisitorsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-check-fill me-2"></i>Approved Visit Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded-3 mb-3 border">
                    <div class="row">
                        <div class="col-sm-6">
                            <span class="text-muted small">Student:</span>
                            <h6 class="fw-bold mb-0 text-primary" id="av_student_name">-</h6>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted small">Visit Date (DD/MM/YYYY):</span>
                            <h6 class="fw-bold mb-0 text-dark" id="av_visit_date">-</h6>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold mb-0 text-dark">Visitors:</h6>
                    <button type="button" class="btn btn-primary btn-sm fw-bold shadow-sm" id="btnToggleAddVisitorForm">
                        <i class="bi bi-plus-circle me-1"></i>+ Add Another Visitor
                    </button>
                </div>
                <ol class="list-group list-group-numbered mb-3 shadow-sm" id="av_visitors_list">
                    <!-- Populated dynamically -->
                </ol>

                <!-- Form to Add Extra Visitor -->
                <div id="addExtraVisitorFormBox" class="mt-3 p-3 border rounded-3 bg-light" style="display:none;">
                    <h6 class="fw-bold text-success mb-3"><i class="bi bi-person-plus-fill me-1"></i>Add Additional Visitor Details</h6>
                    <form id="addExtraVisitorForm">
                        <input type="hidden" name="action" value="add_extra_visitor">
                        <input type="hidden" name="parent_visitor_id" id="av_parent_id">
                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Visitor Name <span class="text-danger">*</span></label>
                                <input type="text" name="visitor_name" class="form-control form-control-sm" required placeholder="e.g. Sneha Patil">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Mobile Number <span class="text-danger">*</span></label>
                                <input type="tel" name="visitor_mobile" pattern="[0-9]{10}" class="form-control form-control-sm" required placeholder="10-digit mobile">
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Relationship with Student <span class="text-danger">*</span></label>
                                <input type="text" name="visitor_relation" class="form-control form-control-sm" required placeholder="e.g. Mother / Sister / Relative">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Visit Date (DD/MM/YYYY) <span class="text-danger">*</span></label>
                                <input type="text" name="visit_date" id="av_input_date" class="form-control form-control-sm flatpickr-date" placeholder="DD/MM/YYYY" required autocomplete="off">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Visit Time <span class="text-danger">*</span></label>
                                <input type="time" name="visit_time" id="av_input_time" class="form-control form-control-sm" required>
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Purpose of Visit <span class="text-danger">*</span></label>
                                <input type="text" name="purpose" class="form-control form-control-sm" required placeholder="e.g. Meeting">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Visitor Address</label>
                                <input type="text" name="visitor_address" class="form-control form-control-sm" placeholder="City / Address">
                            </div>
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary btn-sm me-2" id="btnCancelAddVisitor">Cancel</button>
                            <button type="submit" class="btn btn-success btn-sm fw-semibold" id="btnSubmitExtraVisitor">
                                <i class="bi bi-check-circle me-1"></i>Save Additional Visitor
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
const studentList = <?= json_encode($student_list) ?>;
const staffList = <?= json_encode($staff_list) ?>;
const personToMeetSelect = document.getElementById('person_to_meet_select');
const relationFieldGroup = document.getElementById('relation-field-group');

function updatePersonToMeetDropdown() {
    const selectedType = document.querySelector('input[name="person_type"]:checked').value;
    const list = selectedType === 'student' ? studentList : staffList;
    relationFieldGroup.style.display = selectedType === 'student' ? 'block' : 'none';
    personToMeetSelect.innerHTML = '<option value="">--- Select ---</option>';
    list.forEach(p => {
        const opt = document.createElement('option');
        opt.value = p.name; opt.textContent = p.name;
        personToMeetSelect.appendChild(opt);
    });
}
document.addEventListener('DOMContentLoaded', updatePersonToMeetDropdown);

// --- Approved Visitors Dynamic Operations ---
$(document).ready(function(){
    const approvedModalEl = document.getElementById('approvedVisitorsModal');
    const approvedVisitorsModal = approvedModalEl ? new bootstrap.Modal(approvedModalEl) : null;

    function loadApprovedVisitors(visitorId) {
        $('#av_visitors_list').html('<li class="list-group-item text-center text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Loading visitors...</li>');
        $('#addExtraVisitorFormBox').hide();
        $('#addExtraVisitorForm')[0].reset();

        $.getJSON('visitors-register.php', { action: 'get_approved_group', id: visitorId }, function(res){
            if (res.success) {
                $('#av_student_name').text(res.student);
                $('#av_visit_date').text(res.visit_date);
                $('#av_parent_id').val(res.parent_id);
                const elDate = document.getElementById('av_input_date');
                if (elDate && elDate._flatpickr) elDate._flatpickr.setDate(res.visit_date, false);
                else $('#av_input_date').val(res.visit_date);
                const nowTime = new Date().toTimeString().slice(0,5);
                $('#av_input_time').val(nowTime);

                let html = '';
                if (res.visitors && res.visitors.length > 0) {
                    res.visitors.forEach(function(v){
                        html += `<li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <strong class="text-dark">${v.name}</strong> 
                                <span class="badge bg-light text-dark border ms-2">${v.relation}</span>
                                <div class="small text-muted"><i class="bi bi-telephone me-1"></i>${v.mobile} | <i class="bi bi-clock me-1"></i>${v.time_in}</div>
                            </div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle text-uppercase">${v.status}</span>
                        </li>`;
                    });
                } else {
                    html = '<li class="list-group-item text-muted">No visitors found in this group.</li>';
                }
                $('#av_visitors_list').html(html);
            } else {
                $('#av_visitors_list').html('<li class="list-group-item text-danger">' + (res.message || 'Error loading visitors') + '</li>');
            }
        }).fail(function(){
            $('#av_visitors_list').html('<li class="list-group-item text-danger">Network error loading visitors.</li>');
        });
    }

    $(document).on('click', '.btn-approved-visitors', function(){
        const visitorId = $(this).data('id');
        loadApprovedVisitors(visitorId);
        if (approvedVisitorsModal) approvedVisitorsModal.show();
    });

    $('#btnToggleAddVisitorForm').on('click', function(){
        $('#addExtraVisitorFormBox').slideToggle();
    });

    $('#btnCancelAddVisitor').on('click', function(){
        $('#addExtraVisitorFormBox').slideUp();
    });

    $('#addExtraVisitorForm').on('submit', function(e){
        e.preventDefault();
        const btn = $('#btnSubmitExtraVisitor');
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');

        $.ajax({
            url: 'visitors-register.php',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json'
        }).done(function(res){
            btn.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i>Save Additional Visitor');
            if (res.success) {
                alert('✅ ' + res.message);
                const parentId = $('#av_parent_id').val();
                loadApprovedVisitors(parentId);
            } else {
                alert('❌ ' + res.message);
            }
        }).fail(function(){
            btn.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i>Save Additional Visitor');
            alert('❌ Network error adding visitor.');
        });
    });
});
</script>

<?php include 'includes/footer.php'; ob_end_flush(); ?>
