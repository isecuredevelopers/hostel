<?php
ob_start();
session_start();
include 'includes/config.php';

// Access Control - Ensure only authorized roles can access this page
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') || 
            (isset($_SESSION['ADMIN_ROLE']) && in_array(strtolower($_SESSION['ADMIN_ROLE']), ['admin','superadmin','warden']));

if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

// ✅ Fetch Notifications for Staff
$sql = "
    SELECT id, title, message, audience, target_user_id, file_path, file_name, created_at, posted_by
    FROM notifications 
    WHERE audience = 'All' 
       OR audience = 'Staff' 
       OR (audience = 'Individual' AND target_user_id LIKE 'STF-%')
    ORDER BY created_at DESC
";

$result = $conn->query($sql);
$notifications = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$page_title = "Staff Notifications | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<main class="main-content" style="min-height:100vh; background:#f8f9fa;">
    <div class="container-fluid py-4">
        <div class="mb-4">
            <h4 class="fw-bold text-primary mb-0">
                <i class="bi bi-bell-fill me-2"></i>Important Notifications for Staff
            </h4>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <?php if (empty($notifications)): ?>
                    <p class="text-center text-muted py-5">
                        <i class="bi bi-info-circle me-1"></i> No notifications are currently available for staff.
                    </p>
                <?php else: ?>
                    <!-- ✅ Responsive Table -->
                    <div class="table-responsive">
                        <table id="notifyTable" class="table table-striped table-bordered align-middle w-100">
                            <thead class="table-primary">
                                <tr>
                                    <th>#</th>
                                    <th>Title</th>
                                    <th>Message</th>
                                    <th>Audience</th>
                                    <th>Document</th>
                                    <th>Posted On</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($notifications as $i => $n): ?>
                                    <tr>
                                        <td><?= $i + 1 ?></td>
                                        <td><strong><?= htmlspecialchars($n['title']); ?></strong></td>
                                        <td style="white-space: normal; word-break: break-word; max-width: 300px;">
                                            <?= nl2br(htmlspecialchars($n['message'])); ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-info text-dark">
                                                <?= htmlspecialchars($n['audience']); ?>
                                                <?php if ($n['target_user_id']): ?>
                                                    <span class="fw-bold">(<?= htmlspecialchars($n['target_user_id']); ?>)</span>
                                                <?php endif; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($n['file_path']): ?>
                                                <a href="<?= htmlspecialchars($n['file_path']); ?>" 
                                                   download="<?= htmlspecialchars($n['file_name'] ?? 'attachment'); ?>" 
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-download me-1"></i><?= htmlspecialchars($n['file_name'] ?: 'Download File'); ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted">No File</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php 
                                                $timestamp = strtotime($n['created_at']);
                                                echo $timestamp ? date('d M Y, h:i A', $timestamp) : 'N/A';
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<!-- ✅ DataTables + jQuery -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>

<script>
$(document).ready(function() {
    $('#notifyTable').DataTable({
        responsive: true,
        pageLength: 10,
        columnDefs: [
            { orderable: false, targets: [0, 4] }
        ],
        language: {
            search: "Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ notifications",
            infoEmpty: "No records found",
        }
    });
});
</script>

<!-- ✅ Mobile Adjustments -->
<style>
@media (max-width: 768px) {
    main.main-content {
        margin-left: 0 !important;
        padding: 0 10px;
    }
    table.dataTable td {
        white-space: normal !important;
    }
    .dataTables_wrapper .dataTables_filter {
        float: none;
        text-align: center;
        margin-bottom: 10px;
    }
    .dataTables_wrapper .dataTables_length {
        float: none;
        text-align: center;
    }
}
</style>

<?php include 'includes/footer.php'; ob_end_flush(); ?>
