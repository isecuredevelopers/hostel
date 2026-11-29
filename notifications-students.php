<?php
ob_start();
session_start();
include 'includes/config.php';

// ✅ Access Control
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') || 
            (isset($_SESSION['ADMIN_ROLE']) && in_array(strtolower($_SESSION['ADMIN_ROLE']), ['admin','superadmin','warden']));

if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

// ✅ Fetch Notifications for Students
$sql = "
    SELECT id, title, message, audience, target_user_id, file_path, file_name, created_at, posted_by
    FROM notifications 
    WHERE audience = 'All' 
       OR audience = 'Students' 
       OR (audience = 'Individual' AND target_user_id LIKE 'STU-%')
    ORDER BY created_at DESC
";
$result = $conn->query($sql);
$notifications = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$page_title = "Student Notifications | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<!-- ✅ MAIN CONTENT -->
<main class="main-content" style="min-height:100vh; background:#f8f9fa;">
    <div class="container-fluid py-4">

        <!-- Header -->
        <div class="mb-4">
            <h4 class="fw-bold text-primary mb-0">
                <i class="bi bi-bell-fill me-2"></i>Important Notifications for Students
            </h4>
        </div>

        <!-- Notifications Card -->
        <div class="card shadow-sm border-0">
            <div class="card-body">

                <?php if (empty($notifications)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-info-circle me-2"></i>No notifications are currently available for students.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table id="notifTable" class="table table-striped table-bordered align-middle w-100">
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
                                        <td style="max-width:300px; white-space:normal;"><?= nl2br(htmlspecialchars($n['message'])); ?></td>
                                        <td>
                                            <span class="badge bg-info text-dark">
                                                <?= htmlspecialchars($n['audience']); ?>
                                                <?php if ($n['target_user_id']): ?>
                                                    <small>(<?= htmlspecialchars($n['target_user_id']); ?>)</small>
                                                <?php endif; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($n['file_path']): ?>
                                                <a href="<?= htmlspecialchars($n['file_path']); ?>" 
                                                   download="<?= htmlspecialchars($n['file_name'] ?? 'attachment'); ?>" 
                                                   class="btn btn-sm btn-outline-primary d-inline-flex align-items-center">
                                                    <i class="bi bi-download me-1"></i>
                                                    <?= htmlspecialchars($n['file_name'] ?: 'Download File'); ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted">No File</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php 
                                                $ts = strtotime($n['created_at']);
                                                echo $ts ? date('d M Y, h:i A', $ts) : 'N/A';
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

<!-- ✅ CSS + JS for Responsive Table -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>

<script>
$(document).ready(function(){
    $('#notifTable').DataTable({
        responsive: true,
        pageLength: 10,
        autoWidth: false,
        columnDefs: [
            { orderable: false, targets: [0, 4] },
            { className: 'text-center', targets: [0, 3, 4, 5] }
        ],
        language: {
            search: "_INPUT_",
            searchPlaceholder: "Search notifications..."
        }
    });

    // Sidebar auto-adjust on small screens
    if (window.innerWidth <= 768) {
        $(".main-content").css("margin-left", "0");
    }
});
</script>

<style>
@media (max-width: 768px) {
    .main-content {
        margin-left: 0 !important;
        padding: 10px !important;
    }

    h4 {
        font-size: 1.1rem !important;
    }

    .btn {
        font-size: 13px !important;
        padding: 5px 8px !important;
    }

    table.dataTable td {
        white-space: normal !important;
        word-wrap: break-word !important;
    }

    .dataTables_wrapper .dataTables_filter {
        float: none !important;
        text-align: left !important;
        margin-top: 10px;
    }

    .dataTables_wrapper .dataTables_length {
        float: none !important;
        margin-bottom: 10px;
    }

    .badge {
        font-size: 12px !important;
    }
}
</style>

<?php include 'includes/footer.php'; ob_end_flush(); ?>
