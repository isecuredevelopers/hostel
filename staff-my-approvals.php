<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include 'includes/config.php';

// 🔒 Access Control
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "My Approvals | Dnyanashree Girls Hostel";
include 'includes/header.php';

// 🟢 Fetch Pending Leave Requests
$pending = $conn->query("
    SELECT 
        sl.leave_id, sl.staff_id, sl.leave_start_date, sl.leave_end_date,
        sl.leave_type, sl.reason, sl.request_date, sl.approval_status,
        hs.name AS staff_name, hs.designation
    FROM staff_leave sl
    JOIN hostel_staff hs ON hs.id = sl.staff_id
    WHERE sl.approval_status = 'Pending'
    ORDER BY sl.request_date DESC
");
?>

<div class="container-fluid px-4">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <div class="d-flex justify-content-between align-items-center my-4">
                <h2 class="fw-bold text-primary">My Approvals <i class="bi bi-check-circle-fill text-success"></i></h2>
                <button class="btn btn-outline-primary btn-sm" onclick="location.reload();">
                    <i class="bi bi-arrow-clockwise"></i> Refresh
                </button>
            </div>

            <p class="text-muted mb-4">
                Review and act on pending requests requiring your approval.
            </p>

            <div class="card shadow-sm p-4 border-0 rounded-4">
                <h5 class="fw-bold mb-3">Pending Leave Requests</h5>

                <div class="table-responsive">
                    <table id="approvalsTable" class="table table-striped table-hover align-middle w-100">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Staff Name</th>
                                <th>Designation</th>
                                <th>Leave Type</th>
                                <th>Period</th>
                                <th>Reason</th>
                                <th>Requested On</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($pending && $pending->num_rows > 0): ?>
                            <?php while ($row = $pending->fetch_assoc()): ?>
                                <tr id="row<?= $row['leave_id'] ?>">
                                    <td><?= $row['leave_id'] ?></td>
                                    <td><?= htmlspecialchars($row['staff_name']) ?></td>
                                    <td><?= htmlspecialchars($row['designation']) ?></td>
                                    <td><?= htmlspecialchars($row['leave_type']) ?></td>
                                    <td><?= date('d M', strtotime($row['leave_start_date'])) ?> → <?= date('d M Y', strtotime($row['leave_end_date'])) ?></td>
                                    <td><?= htmlspecialchars($row['reason']) ?></td>
                                    <td><?= date('d M Y', strtotime($row['request_date'])) ?></td>
                                    <td>
                                        <button class="btn btn-sm btn-success me-1" onclick="handleApproval('approve', <?= $row['leave_id'] ?>)">
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                        <button class="btn btn-sm btn-danger" onclick="handleApproval('reject', <?= $row['leave_id'] ?>)">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="8" class="text-center text-muted py-3">🎉 No pending leave requests</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card shadow-sm p-4 border-0 rounded-4 mt-5">
                <h5 class="fw-bold mb-3">Recent Approvals / Rejections</h5>
                <p class="text-muted">Coming soon: a timeline of your latest approval actions.</p>
            </div>

        </main>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    $('#approvalsTable').DataTable({
        responsive: true,
        pageLength: 10,
        order: [[6, 'desc']],
        language: {
            search: "🔍 Search:",
            lengthMenu: "Show _MENU_ entries",
            zeroRecords: "No matching records found",
            info: "Showing _START_ to _END_ of _TOTAL_",
            infoEmpty: "No records available"
        }
    });
});

// ✅ Handle Approve / Reject in same page
function handleApproval(action, leaveId) {
    if (!confirm(`Are you sure you want to ${action} this request?`)) return;

    const formData = new FormData();
    formData.append('action', action);
    formData.append('leave_id', leaveId);

    fetch('', { // same page
        method: 'POST',
        body: formData
    })
    .then(res => res.text())
    .then(data => {
        if (data.trim() === 'success') {
            document.getElementById('row' + leaveId)?.remove();
            alert(`Request ${action}d successfully!`);
        } else {
            alert('Failed: ' + data);
        }
    })
    .catch(err => alert('Error: ' + err));
}
</script>

<?php
// ✅ Handle Approve / Reject (AJAX in same file)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['leave_id'])) {
    $action = $_POST['action'];
    $leave_id = intval($_POST['leave_id']);
    $approved_by = $_SESSION['ADMIN_ID'] ?? 0;
    $status = ($action === 'approve') ? 'Approved' : 'Rejected';

    $stmt = $conn->prepare("UPDATE staff_leave SET approval_status=?, approved_by=? WHERE leave_id=?");
    $stmt->bind_param("sii", $status, $approved_by, $leave_id);
    echo $stmt->execute() ? 'success' : 'error';
    exit();
}

include 'includes/footer.php';
?>
