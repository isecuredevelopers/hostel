<?php
session_start();
include 'includes/config.php';

// --- SECURE ACCESS CHECK ---
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array($_SESSION['ADMIN_ROLE'], $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Staff Leave Management | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- FETCH STAFF DATA ---
$query = "SELECT id, staff_code, name, designation, duty_shift, assigned_block, status, remarks, complaints 
          FROM hostel_staff 
          WHERE status IN ('Active', 'On Leave', 'Inactive')
          ORDER BY id DESC";
$result = $conn->query($query);
?>
<style>
.page-header {
    background: rgba(0,0,0,0.03);
    border-radius: 10px;
    padding: 18px 20px;
    margin-bottom: 18px;
}
.page-header h2 {
    margin: 0;
    font-size: 1.35rem;
    font-weight: 600;
}
.table-responsive {
    border-radius: 10px;
    background: #fff;
    padding: 12px;
    box-shadow: 0 4px 14px rgba(0,0,0,0.06);
}
.dataTables_wrapper .dataTables_filter input {
    border-radius: 8px;
    padding: 6px 10px;
    border: 1px solid #ccc;
}
.status-active { color: #198754; font-weight: 600; }
.status-onleave { color: #ffc107; font-weight: 600; }
.status-inactive { color: #dc3545; font-weight: 600; }
.btn-sm { font-size: 0.85rem; padding: 4px 8px; }
@media (max-width: 768px) {
    .page-header h2 { font-size: 1.15rem; }
}
</style>

<div class="container-fluid p-4">
    <div class="page-header d-flex justify-content-between align-items-center">
        <h2><i class="bi bi-person-badge"></i> Staff Leave Management</h2>
        <a href="staff-management.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Back</a>
    </div>

    <div class="table-responsive">
        <table id="staffLeavesTable" class="table table-striped table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Staff Code</th>
                    <th>Name</th>
                    <th>Designation</th>
                    <th>Duty Shift</th>
                    <th>Assigned Block</th>
                    <th>Status</th>
                    <th>Remarks</th>
                    <th>Complaints</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): 
                    $i = 1;
                    while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?= $i++; ?></td>
                            <td><?= htmlspecialchars($row['staff_code']); ?></td>
                            <td><?= htmlspecialchars($row['name']); ?></td>
                            <td><?= htmlspecialchars($row['designation']); ?></td>
                            <td><?= htmlspecialchars($row['duty_shift']); ?></td>
                            <td><?= htmlspecialchars($row['assigned_block']); ?></td>
                            <td>
                                <span class="status-<?= strtolower(str_replace(' ', '', $row['status'])); ?>">
                                    <?= htmlspecialchars($row['status']); ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($row['remarks'] ?: '-'); ?></td>
                            <td><?= htmlspecialchars($row['complaints'] ?: '-'); ?></td>
                            <td>
                                <a href="staff-leave-update.php?id=<?= $row['id']; ?>" class="btn btn-sm btn-primary">
                                    <i class="bi bi-pencil-square"></i> Update
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; 
                else: ?>
                    <tr><td colspan="10" class="text-center text-muted py-3">No staff records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
$(document).ready(function() {
    $('#staffLeavesTable').DataTable({
        "pageLength": 10,
        "lengthChange": false,
        "order": [[0, "asc"]],
        "language": {
            "search": "Filter:",
            "paginate": { "previous": "Prev", "next": "Next" }
        }
    });
});
</script>

<?php include 'includes/footer.php'; ?>
