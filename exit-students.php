<?php
session_start();
include 'includes/config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ✅ Security check
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

// ✅ Handle Exit Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['exit_student'])) {
    $student_id = intval($_POST['student_id']);
    $reason = mysqli_real_escape_string($conn, $_POST['reason']);
    $remarks = mysqli_real_escape_string($conn, $_POST['remarks']);
    $exit_date = date('Y-m-d');
    $exit_time = date('H:i:s');
    $exited_by = $_SESSION['ADMIN_ID'];
    $exited_by_name = $_SESSION['ADMIN_NAME'] ?? 'System';

    $student = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM students WHERE id=$student_id"));
    if ($student) {
        $sql = "INSERT INTO exit_students_report (
            student_id, user_id, application_no, full_name, photo, dob, gender, religion, cast, contact, email, address,
            guardian_name, guardian_contact, admission_date, blood_group, college, field, years,
            room_no, bed_no, father_name, father_occupation, father_mobile, mother_name, mother_occupation, mother_mobile, emergency_mobile,
            reason, exit_date, exit_time, remarks, exited_by, exited_by_name
        ) VALUES (
            '{$student['id']}', '{$student['user_id']}', '{$student['application_no']}', '{$student['full_name']}', '{$student['photo']}',
            '{$student['dob']}', '{$student['gender']}', '{$student['religion']}', '{$student['cast']}', '{$student['contact']}',
            '{$student['email']}', '{$student['address']}', '{$student['guardian_name']}', '{$student['guardian_contact']}',
            '{$student['admission_date']}', '{$student['blood_group']}', '{$student['college']}', '{$student['field']}',
            '{$student['years']}', '{$student['room_no']}', '{$student['bed_no']}',
            '{$student['father_name']}', '{$student['father_occupation']}', '{$student['father_mobile']}',
            '{$student['mother_name']}', '{$student['mother_occupation']}', '{$student['mother_mobile']}',
            '{$student['emergency_mobile']}',
            '$reason', '$exit_date', '$exit_time', '$remarks', '$exited_by', '$exited_by_name'
        )";
        $conn->begin_transaction();
        try {
            mysqli_query($conn, $sql);

            // Fetch active room allotment to free the room
            $allot_res = mysqli_query($conn, "SELECT room_id FROM room_allotments WHERE student_id=$student_id AND status='allocated' LIMIT 1");
            $allot_row = $allot_res ? mysqli_fetch_assoc($allot_res) : null;
            $allot_room_id = $allot_row ? (int)$allot_row['room_id'] : 0;

            // Update room allotment status to vacated (preserving historical record)
            mysqli_query($conn, "UPDATE room_allotments SET status='vacated', vacate_date=NOW() WHERE student_id=$student_id AND status='allocated'");
            
            // Release room to available if previously marked full
            if ($allot_room_id > 0) {
                mysqli_query($conn, "UPDATE rooms SET status='available' WHERE id=$allot_room_id");
            }

            mysqli_query($conn, "DELETE FROM mess_allocations WHERE student_id=$student_id");
            mysqli_query($conn, "UPDATE students SET room_no=NULL, bed_no=NULL WHERE id=$student_id");
            if (!empty($student['user_id'])) {
                mysqli_query($conn, "DELETE FROM users WHERE id={$student['user_id']}");
            }
            mysqli_query($conn, "INSERT INTO checkin_checkout (student_id, room_no, bed_no, action_type, reason, action_date, action_time, remarks, created_at)
                VALUES ($student_id, '{$student['room_no']}', '{$student['bed_no']}', 'checkout', '$reason', '$exit_date', '$exit_time', '$remarks', NOW())");

            $conn->commit();
            echo json_encode(['status' => 'success']);
        } catch (Throwable $ex) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => $ex->getMessage()]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Student not found.']);
    }
    exit();
}

// ✅ Fetch active students
$query = "
SELECT s.id, s.full_name, s.contact, s.email, s.room_no, s.bed_no, s.college, s.field
FROM students s
JOIN room_allotments ra ON ra.student_id = s.id
WHERE ra.status = 'allocated'
ORDER BY s.id DESC";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Exit Students</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
body {
    background-color: #f8f9fa;
    display: flex;
    flex-direction: column;
    min-height: 100vh;
}
.content-wrapper {
    flex: 1;
    margin-left: var(--sidebar-current-width, 260px);
    width: calc(100% - var(--sidebar-current-width, 260px));
    padding: 20px;
}
@media (max-width: 768px) {
    .content-wrapper {
        margin-left: 0 !important;
        width: 100% !important;
        padding: 15px;
    }
}
.card {
    border-radius: 10px;
}
.table th, .table td {
    vertical-align: middle;
    text-align: center;
    font-size: 0.9rem;
    white-space: nowrap;
}
@media (max-width: 768px) {
    .table th, .table td {
        font-size: 0.8rem;
        white-space: normal;
    }
}
footer {
    background: #212529;
    color: #fff;
    text-align: center;
    padding: 10px 0;
    position: fixed;
    bottom: 0;
    left: 0;
    width: 100%;
    font-size: 0.9rem;
}
.dataTables_wrapper .dataTables_filter input {
    width: 150px;
}
</style>
</head>
<body>

<?php include 'includes/header.php'; ?>

<div class="content-wrapper">
  <div class="container-fluid">
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-danger text-white d-flex flex-wrap justify-content-between align-items-center">
        <h5 class="mb-2 mb-md-0"><i class="bi bi-door-open"></i> Exit Students</h5>
        <a href="dashboard.php" class="btn btn-light btn-sm"><i class="bi bi-house-door"></i> Home</a>
      </div>
      <div class="card-body">
        <div class="table-responsive">
          <table id="studentsTable" class="table table-bordered table-striped align-middle">
            <thead class="table-dark">
              <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Contact</th>
                <th>Email</th>
                <th>Room</th>
                <th>Bed</th>
                <th>College</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php while ($row = mysqli_fetch_assoc($result)) { ?>
              <tr>
                <td><?= $row['id'] ?></td>
                <td><?= htmlspecialchars($row['full_name']) ?></td>
                <td><?= $row['contact'] ?></td>
                <td><?= $row['email'] ?></td>
                <td><?= $row['room_no'] ?></td>
                <td><?= $row['bed_no'] ?></td>
                <td><?= $row['college'] ?></td>
                <td>
                  <button class="btn btn-sm btn-danger exitBtn" data-id="<?= $row['id'] ?>" data-name="<?= htmlspecialchars($row['full_name']) ?>">
                    <i class="bi bi-box-arrow-right"></i> Exit
                  </button>
                </td>
              </tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>

<!-- Exit Modal -->
<div class="modal fade" id="exitModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title"><i class="bi bi-box-arrow-right"></i> Exit Student</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="exitForm">
        <div class="modal-body">
          <input type="hidden" name="student_id" id="student_id">
          <div class="mb-3">
            <label class="form-label">Student Name</label>
            <input type="text" class="form-control" id="student_name" readonly>
          </div>
          <div class="mb-3">
            <label class="form-label">Reason for Exit</label>
            <input type="text" class="form-control" name="reason" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Remarks</label>
            <textarea class="form-control" name="remarks" rows="3"></textarea>
          </div>
        </div>
        <div class="modal-footer d-flex justify-content-between">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="exit_student" class="btn btn-danger">Confirm Exit</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
$(document).ready(function(){
  $('#studentsTable').DataTable({
      responsive: true,
      pageLength: 10,
      order: [[0, 'desc']]
  });

  $(document).on('click', '.exitBtn', function(){
      $('#student_id').val($(this).data('id'));
      $('#student_name').val($(this).data('name'));
      $('#exitModal').modal('show');
  });

  $('#exitForm').submit(function(e){
      e.preventDefault();
      $.ajax({
          type: 'POST',
          url: '',
          data: $(this).serialize() + '&exit_student=1',
          dataType: 'json',
          success: function(res){
              if(res.status === 'success'){
                  alert('✅ Student exited successfully.');
                  location.reload();
              } else {
                  alert('❌ Error: ' + (res.message || 'Unknown error.'));
              }
          }
      });
  });
});
</script>
</body>
</html>
