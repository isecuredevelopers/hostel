<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ✅ Security Check
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

// ✅ Fetch all exited students
$query = "SELECT er.*, u.name AS exited_by_name
          FROM exit_students_report er
          LEFT JOIN users u ON u.id = er.exited_by
          ORDER BY er.id DESC";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Exit Student Report</title>

<!-- Bootstrap & DataTables -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css" rel="stylesheet">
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
img.student-photo {
    max-width: 100%;
    border-radius: 8px;
    border: 2px solid #ddd;
}
</style>
</head>

<body>
<?php include 'includes/header.php'; ?>

<div class="content-wrapper">
  <div class="container-fluid">
    <div class="card shadow-sm">
      <div class="card-header bg-info text-white d-flex flex-wrap justify-content-between align-items-center">
        <h5 class="mb-2 mb-md-0"><i class="bi bi-file-earmark-text"></i> Exit Student Report</h5>
        <a href="exit-students.php" class="btn btn-light btn-sm"><i class="bi bi-door-open"></i> Exit Students</a>
      </div>
      <div class="card-body">
        <div class="table-responsive">
          <table id="exitTable" class="table table-bordered table-striped align-middle">
            <thead class="table-dark">
              <tr>
                <th>ID</th>
                <th>Full Name</th>
                <th>College</th>
                <th>Room</th>
                <th>Bed</th>
                <th>Reason</th>
                <th>Exit Date</th>
                <th>Exited By</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php while ($row = mysqli_fetch_assoc($result)) { ?>
              <tr>
                <td><?= $row['id'] ?></td>
                <td><?= htmlspecialchars($row['full_name']) ?></td>
                <td><?= htmlspecialchars($row['college']) ?></td>
                <td><?= htmlspecialchars($row['room_no']) ?></td>
                <td><?= htmlspecialchars($row['bed_no']) ?></td>
                <td><?= htmlspecialchars($row['reason']) ?></td>
                <td><?= formatUIDate($row['exit_date']) ?></td>
                <td><?= htmlspecialchars($row['exited_by_name'] ?? 'System') ?></td>
                <td>
                  <button class="btn btn-sm btn-info viewBtn" 
                          data-student='<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT) ?>'>
                    <i class="bi bi-eye"></i> View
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

<!-- View Modal -->
<div class="modal fade" id="viewModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header bg-info text-white">
        <h5 class="modal-title"><i class="bi bi-person-vcard"></i> Exit Student Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="studentDetails"></div>
      </div>
    </div>
  </div>
</div>

<!-- JS Libraries -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>

<script>
$(document).ready(function(){
  // ✅ DataTable with export & responsive
  $('#exitTable').DataTable({
    dom: '<"d-flex flex-wrap justify-content-between align-items-center mb-2"Bf>rtip',
    buttons: [
      { extend: 'copy', className: 'btn btn-sm btn-outline-secondary' },
      { extend: 'csv', className: 'btn btn-sm btn-outline-secondary' },
      { extend: 'excel', className: 'btn btn-sm btn-outline-secondary' },
      { extend: 'pdf', className: 'btn btn-sm btn-outline-secondary' },
      { extend: 'print', className: 'btn btn-sm btn-outline-secondary' }
    ],
    responsive: true,
    pageLength: 10,
    order: [[0, 'desc']]
  });

  // ✅ View Modal
  $(document).on('click', '.viewBtn', function(){
    const student = $(this).data('student');
    let html = `
      <div class="row mb-3">
        <div class="col-md-3 col-sm-4 text-center mb-3 mb-md-0">
          <img src="${student.photo || 'uploads/default.png'}" class="student-photo img-fluid" 
               onerror="this.src='uploads/default.png'">
        </div>
        <div class="col-md-9 col-sm-8">
          <h5 class="fw-bold">${student.full_name}</h5>
          <p class="mb-1"><b>Application No:</b> ${student.application_no || '-'}</p>
          <p class="mb-1"><b>College:</b> ${student.college || '-'} (${student.field || '-'})</p>
          <p class="mb-1"><b>Room:</b> ${student.room_no || '-'} / <b>Bed:</b> ${student.bed_no || '-'}</p>
          <p class="mb-1"><b>Exit Reason:</b> ${student.reason || '-'}</p>
          <p class="mb-1"><b>Exit Date:</b> ${student.exit_date} ${student.exit_time}</p>
          <p class="mb-1"><b>Remarks:</b> ${student.remarks || '-'}</p>
          <p class="mb-0"><b>Exited By:</b> ${student.exited_by_name || 'System'}</p>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-sm table-bordered">
          <tr><th>Contact</th><td>${student.contact}</td><th>Email</th><td>${student.email}</td></tr>
          <tr><th>Father Name</th><td>${student.father_name}</td><th>Mother Name</th><td>${student.mother_name}</td></tr>
          <tr><th>Guardian</th><td>${student.guardian_name}</td><th>Guardian Contact</th><td>${student.guardian_contact}</td></tr>
          <tr><th>Blood Group</th><td>${student.blood_group}</td><th>Gender</th><td>${student.gender}</td></tr>
          <tr><th>Admission Date</th><td>${student.admission_date}</td><th>Religion</th><td>${student.religion}</td></tr>
          <tr><th>Cast</th><td>${student.cast}</td><th>Years</th><td>${student.years}</td></tr>
          <tr><th>Address</th><td colspan="3">${student.address}</td></tr>
        </table>
      </div>
    `;
    $('#studentDetails').html(html);
    $('#viewModal').modal('show');
  });
});
</script>

</body>
</html>
