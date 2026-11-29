<?php
session_start();
include 'includes/config.php';

$page_title = "All Notifications | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- Fetch Notifications ---
$sql = "SELECT id, title, message, audience, file_path, file_name, created_at 
        FROM notifications ORDER BY created_at DESC";
$res = $conn->query($sql);
$rows = [];

if ($res === false) {
    error_log('Database Error: ' . $conn->error);
} else {
    $rows = $res->fetch_all(MYSQLI_ASSOC);
    $res->free();
}
?>

<!-- ✅ MAIN CONTENT -->
<main class="main-content" style="min-height:100vh; background:#f8f9fa;">
    <div class="container-fluid py-4">

        <!-- Page Heading -->
        <h4 class="fw-bold text-primary mb-3">
            <i class="bi bi-bell-fill me-2"></i>All Notifications
        </h4>

        <!-- Notification Table -->
        <div class="card shadow-sm border-0">
            <div class="card-body">

                <?php if (empty($rows)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-info-circle me-2"></i>No notifications have been posted yet.
                    </div>
                <?php else: ?>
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
                                <?php foreach($rows as $i => $r): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td><strong><?= htmlspecialchars($r['title']) ?></strong></td>
                                    <td><?= nl2br(htmlspecialchars($r['message'])) ?></td>
                                    <td>
                                        <span class="badge bg-info text-dark"><?= htmlspecialchars($r['audience']) ?></span>
                                    </td>
                                    <td>
                                        <?php if (!empty($r['file_path'])): ?>
                                            <a href="<?= htmlspecialchars($r['file_path']) ?>" 
                                               download 
                                               class="btn btn-sm btn-outline-primary d-inline-flex align-items-center">
                                                <i class="bi bi-download me-1"></i>
                                                <?= htmlspecialchars($r['file_name'] ?: 'Download File') ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">No File</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php 
                                            $ts = strtotime($r['created_at']);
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

<!-- ✅ JS + CSS -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css">

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>

<script>
$(document).ready(function(){
    $('#notifyTable').DataTable({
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

    // Remove sidebar margin on small screens
    if (window.innerWidth <= 768) {
        $(".main-content").css("margin-left", "0");
    }
});
</script>

<style>
@media (max-width: 768px) {
    .dataTables_wrapper .dataTables_filter {
        float: none !important;
        text-align: left !important;
    }
    .dataTables_wrapper .dataTables_length {
        float: none !important;
        margin-bottom: 10px;
    }
    .btn {
        font-size: 14px !important;
        padding: 6px 10px !important;
    }
    table.dataTable td {
        word-wrap: break-word;
        white-space: normal;
    }
}
</style>

<?php include 'includes/footer.php'; ?>
