<?php
session_start();
include 'includes/config.php';

$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], $allowed_roles, true)) {
    header("Location: staff-login.php");
    exit();
}

// Handle deallocation
$message = '';
if(isset($_GET['vacate'])){
    $allot_id = intval($_GET['vacate']);
    $allot = $conn->query("SELECT room_id FROM room_allotments WHERE id=$allot_id")->fetch_assoc();
    $conn->query("UPDATE room_allotments SET status='vacated', vacate_date=NOW() WHERE id=$allot_id");
    // Update room status to available
    $conn->query("UPDATE rooms SET status='available' WHERE id=".$allot['room_id']);
    $message = "Room vacated successfully!";
}

// Fetch allocated students
$allocations = $conn->query("
    SELECT ra.id as allot_id, s.full_name, ra.bed_no, r.room_no, r.name as room_name
    FROM room_allotments ra
    JOIN students s ON s.id = ra.student_id
    JOIN rooms r ON r.id = ra.room_id
    WHERE ra.status='allocated'
    ORDER BY r.floor, r.room_no, ra.bed_no
");

include 'includes/header.php';
?>

<!-- Custom margin styling for the card -->
<style>
    /* Replace fixed left margin with a centered responsive container */
    .custom-card-container {
        max-width: 1100px;
        margin: 80px auto 24px; /* top, auto-center, bottom */
        padding: 0 16px;        /* horizontal padding for small screens */
    }

    /* Card header / title responsive sizing */
    .card-header h2 {
        font-size: 1.6rem;
        margin: 0;
    }
    @media (max-width: 768px) {
        .custom-card-container {
            margin: 28px auto; /* reduce top margin on small screens */
            padding: 0 12px;
        }
        .card-header h2 {
            font-size: 1.25rem;
        }
        .card-body .h5 {
            font-size: 1rem;
        }
        .badge {
            font-size: 0.8rem;
            padding: 0.35em 0.5em;
        }
    }

    /* Ensure long student names or room names wrap nicely */
    td, th {
        word-break: break-word;
        white-space: normal;
    }

    /* Slightly more compact table on small devices */
    @media (max-width: 576px) {
        table.table {
            font-size: 0.92rem;
        }
        .btn-sm {
            padding: 0.325rem 0.5rem;
            font-size: 0.82rem;
        }
    }

    /* Keep horizontal scroll for the table if needed */
    .table-responsive {
        overflow-x: auto;
    }
</style>

<!-- Page Layout: Header at top, content centered, footer at bottom -->
<div class="main-content d-flex flex-column min-vh-100">
    <!-- Main Content Centered -->
    <main class="flex-fill">
        <div class="container-lg custom-card-container">
            <div class="row justify-content-center">
                <div class="col-lg-10 col-md-12">
                    <div class="card shadow">
                        <div class="card-header bg-primary text-white text-center">
                            <h2>Deallocate Room & Bed</h2>
                        </div>
                        <div class="card-body">
                            <?php if($message): ?>
                                <div class="alert alert-info"><?= $message ?></div>
                            <?php endif; ?>

                            <div class="d-flex align-items-center mb-3">
                                <span class="h5 mb-0">Allocated Students</span>
                                <span class="ms-auto text-muted small">
                                    Total: <?= $allocations->num_rows ?>
                                </span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover align-middle table-sm">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Student</th>
                                            <th>Room</th>
                                            <th>Bed No</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($a = $allocations->fetch_assoc()): ?>
                                            <tr>
                                                <td>
                                                    <i class="bi bi-person-circle me-1"></i>
                                                    <?= htmlspecialchars($a['full_name']) ?>
                                                </td>
                                                <td>
                                                    <i class="bi bi-door-open me-1"></i>
                                                    Room <?= htmlspecialchars($a['room_no']) ?> - <?= htmlspecialchars($a['room_name']) ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info"><?= htmlspecialchars($a['bed_no']) ?></span>
                                                </td>
                                                <td>
                                                    <a href="?vacate=<?= $a['allot_id'] ?>"
                                                       class="btn btn-danger btn-sm"
                                                       onclick="return confirm('Vacate this room?')">
                                                        <i class="bi bi-x-circle"></i> Deallocate
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="card-footer text-end small text-muted">
                            Hostel Management System &copy; <?= date('Y') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <!-- Footer at bottom -->
    <footer class="mt-auto">
        <?php include 'includes/footer.php'; ?>
    </footer>
</div>

<!-- Bootstrap Icons CDN (if not already included) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
