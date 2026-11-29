<?php
ob_start();
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

// Access Control
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') || 
            (isset($_SESSION['ADMIN_ROLE']) && in_array(strtolower($_SESSION['ADMIN_ROLE']), ['admin','superadmin','warden']));
if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

// Default filters
$raw_start  = $_GET['start_date'] ?? '';
$raw_end    = $_GET['end_date'] ?? '';
$start_date = parseUIDateToDB($raw_start) ?: date('Y-m-d', strtotime('-30 days'));
$end_date   = parseUIDateToDB($raw_end) ?: date('Y-m-d');
$person_filter = trim($_GET['person_filter'] ?? '');

$page_title = "Visitors Comprehensive Report | Dnyanashree Girls Hostel";

// --- Fetch Students and Staff ---
$student_list_dropdown = [];
$staff_list_dropdown = [];

$students_result = $conn->query("SELECT user_id, full_name, room_no FROM students ORDER BY full_name ASC");
if ($students_result) {
    while ($s = $students_result->fetch_assoc()) {
        $student_list_dropdown[$s['full_name']." (Room: ".$s['room_no'].")"] = $s['full_name']." (Room: ".$s['room_no'].")";
    }
}

$staff_result = $conn->query("SELECT staff_code, name, designation FROM hostel_staff ORDER BY name ASC");
if ($staff_result) {
    while ($s = $staff_result->fetch_assoc()) {
        $staff_list_dropdown[$s['name']." (".$s['designation'].")"] = $s['name']." (".$s['designation'].")";
    }
}

$combined_list = array_merge($student_list_dropdown, $staff_list_dropdown);
ksort($combined_list);

// --- Query ---
$sql_where = " WHERE DATE(time_in) BETWEEN ? AND ? ";
$sql_params = [$start_date, $end_date];
$sql_types = "ss";

if ($person_filter) {
    $sql_where .= " AND person_to_meet = ? ";
    $sql_params[] = $person_filter;
    $sql_types .= "s";
}

$sql = "SELECT id, visitor_name, mobile, address, relation, purpose, person_to_meet, id_proof_path, time_in, time_out, entry_by, exit_by
        FROM visitors $sql_where ORDER BY time_in DESC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param($sql_types, ...$sql_params);
    $stmt->execute();
    $visitors = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $error_message = "Database Error: ".$conn->error;
    $visitors = [];
}

include 'includes/header.php';
?>

<style>
/* ✅ Responsive Enhancements */
@media (max-width: 1200px) {
  .card-body, .table { font-size: 0.95rem; }
}
@media (max-width: 992px) {
  .btn, select, input { font-size: 0.9rem !important; }
}
@media (max-width: 768px) {
  .main-content { margin-left: 0 !important; width: 100% !important; padding: 15px; }
}
@media (max-width: 768px) {
  .filter-form .col-md-3, .filter-form .col-md-4, .filter-form .col-md-2 { flex: 100%; max-width: 100%; }
  .filter-form .btn { width: 100%; margin-top: 8px; }
  .table-responsive { overflow-x: auto; }
  .table { min-width: 800px; font-size: 0.85rem; }
}
@media (max-width: 576px) {
  h4.fw-bold { font-size: 1.1rem; text-align: center; }
  .card-header { font-size: 1rem; text-align: center; }
  .badge { font-size: 0.7rem; }
}
</style>

<main class="main-content" style="min-height:100vh; background:#f8f9fa;">
  <div class="container-fluid py-4">
    
    <h4 class="fw-bold text-primary mb-4 text-center text-md-start">
      <i class="bi bi-file-earmark-text-fill me-2"></i>Visitors Comprehensive Report
    </h4>

    <?php if (isset($error_message)): ?>
      <div class="alert alert-danger"><?= $error_message ?></div>
    <?php endif; ?>

    <!-- Filter Card -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-secondary text-white fw-bold">Filter & Actions</div>
      <div class="card-body">

        <!-- Filter Form -->
        <form method="GET" class="row g-3 align-items-end mb-4 filter-form">
          <div class="col-md-3">
            <label for="start_date" class="form-label">Start Date (DD/MM/YYYY)</label>
            <input type="text" class="form-control flatpickr-date" id="start_date" name="start_date" value="<?= formatUIDate($start_date) ?>" placeholder="DD/MM/YYYY" required autocomplete="off">
          </div>
          <div class="col-md-3">
            <label for="end_date" class="form-label">End Date (DD/MM/YYYY)</label>
            <input type="text" class="form-control flatpickr-date" id="end_date" name="end_date" value="<?= formatUIDate($end_date) ?>" placeholder="DD/MM/YYYY" required autocomplete="off">
          </div>
          <div class="col-md-4">
            <label for="person_filter" class="form-label">Person Met</label>
            <select class="form-select" id="person_filter" name="person_filter">
              <option value="">-- All Students/Staff --</option>
              <?php foreach ($combined_list as $name): ?>
                <option value="<?= htmlspecialchars($name) ?>" <?= $person_filter == $name ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <button type="submit" class="btn btn-primary w-100">
              <i class="bi bi-filter-square me-1"></i>Apply
            </button>
          </div>
        </form>

        <!-- Action Buttons -->
        <div class="d-flex flex-wrap gap-2 border-top pt-3">
          <button class="btn btn-info text-white flex-fill flex-sm-grow-0" onclick="printReport()">
            <i class="bi bi-printer me-1"></i> Print
          </button>
          <button class="btn btn-danger flex-fill flex-sm-grow-0" onclick="exportReport('pdf')">
            <i class="bi bi-file-earmark-pdf me-1"></i> PDF
          </button>
          <button class="btn btn-success flex-fill flex-sm-grow-0" onclick="exportReport('excel')">
            <i class="bi bi-file-earmark-excel me-1"></i> Excel
          </button>
        </div>
      </div>
    </div>

    <!-- Visitors Table -->
    <div class="card shadow-sm">
      <div class="card-header bg-primary text-white fw-bold">
        Report Results <span class="badge bg-light text-dark ms-2"><?= count($visitors) ?> Records</span>
      </div>
      <div class="card-body table-responsive">
        <?php if (empty($visitors)): ?>
          <p class="text-center text-muted py-5"><i class="bi bi-info-circle"></i> No records found.</p>
        <?php else: ?>
          <table class="table table-striped align-middle table-hover" id="visitors-report-table">
            <thead class="table-dark text-center">
              <tr>
                <th>#</th>
                <th>Visitor</th>
                <th>Mobile</th>
                <th>Address</th>
                <th>Meeting</th>
                <th>Relation</th>
                <th>Purpose</th>
                <th>Time In</th>
                <th>Time Out</th>
                <th>Entry By</th>
                <th>Exit By</th>
                <th>ID Proof</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody class="text-center">
              <?php foreach ($visitors as $i => $v): ?>
                <tr class="<?= !$v['time_out'] ? 'table-warning' : '' ?>">
                  <td><?= $i+1 ?></td>
                  <td><strong><?= htmlspecialchars($v['visitor_name']) ?></strong></td>
                  <td><?= htmlspecialchars($v['mobile'] ?? 'N/A') ?></td>
                  <td><?= htmlspecialchars($v['address'] ?? 'N/A') ?></td>
                  <td><?= htmlspecialchars($v['person_to_meet']) ?></td>
                  <td><?= htmlspecialchars($v['relation'] ?? 'N/A') ?></td>
                  <td><?= htmlspecialchars($v['purpose']) ?></td>
                  <td><?= formatUIDateTime($v['time_in']) ?></td>
                  <td>
                    <?php if (!$v['time_out']): ?>
                      <span class="badge bg-danger">Pending</span>
                    <?php else: ?>
                      <?= formatUIDateTime($v['time_out']) ?>
                    <?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars($v['entry_by'] ?? 'N/A') ?></td>
                  <td><?= htmlspecialchars($v['exit_by'] ?? 'N/A') ?></td>
                  <td>
                    <?php if ($v['id_proof_path']): ?>
                      <a href="<?= htmlspecialchars($v['id_proof_path']) ?>" target="_blank" class="btn btn-sm btn-info text-white">
                        View
                      </a>
                    <?php else: ?>N/A<?php endif; ?>
                  </td>
                  <td>
                    <button type="button" class="btn btn-sm btn-success py-1 px-2 btn-approved-visitors"
                      data-id="<?= $v['id'] ?>"
                      title="Open Approved Visit & Add Another Visitor">
                      <i class="bi bi-person-plus-fill me-1"></i>+ Add Another Visitor
                    </button>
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
                                <input type="text" name="visitor_name" class="form-control form-control-sm" required placeholder="e.g. Amit Patil">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Mobile Number <span class="text-danger">*</span></label>
                                <input type="tel" name="visitor_mobile" pattern="[0-9]{10}" class="form-control form-control-sm" required placeholder="10-digit mobile">
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Relationship with Student <span class="text-danger">*</span></label>
                                <input type="text" name="visitor_relation" class="form-control form-control-sm" required placeholder="e.g. Brother / Sister / Relative">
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

<script>
function printReport() {
  const printWin = window.open('', '', 'height=600,width=900');
  const tableHTML = document.getElementById('visitors-report-table').outerHTML;
  printWin.document.write('<html><head><title>Visitors Report</title>');
  printWin.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">');
  printWin.document.write('<style>table{width:100%;border-collapse:collapse;font-size:11px;}th,td{border:1px solid #ddd;padding:6px;}</style>');
  printWin.document.write('</head><body>');
  printWin.document.write('<h5 class="text-center">Visitors Report (<?= htmlspecialchars($start_date) ?> to <?= htmlspecialchars($end_date) ?>)</h5>');
  printWin.document.write(tableHTML);
  printWin.document.write('</body></html>');
  printWin.document.close(); printWin.print();
}

function exportReport(format) {
  const table = document.getElementById('visitors-report-table');
  if (!table) return;

  if (format === 'excel') {
    let csv = [];
    const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
    csv.push(headers.join(','));
    table.querySelectorAll('tbody tr').forEach(row => {
      const cells = Array.from(row.querySelectorAll('td')).map(td => `"${td.textContent.trim().replace(/"/g, '""')}"`);
      csv.push(cells.join(','));
    });
    const blob = new Blob([csv.join('\n')], { type: 'text/csv' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `Visitors_Report_<?= $start_date ?>_to_<?= $end_date ?>.csv`;
    a.click();
  } else if (format === 'pdf') {
    if (confirm("Use 'Print' > 'Save as PDF' in your browser.")) printReport();
  }
}
</script>

<?php include 'includes/footer.php'; ob_end_flush(); ?>
