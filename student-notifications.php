<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

// Access check
if (!isset($_SESSION['STUDENT_ID']) || ($_SESSION['STUDENT_ROLE'] ?? null) !== 'student') {
    session_unset();
    session_destroy();
    header("Location: student-login.php");
    exit();
}

$student_user_id = (int)$_SESSION['STUDENT_ID'];
$page_title = "Notification Center | Dnyanashree Girls Hostel";

// Fetch student profile ID
$stu_q = $conn->prepare("SELECT id, full_name FROM students WHERE user_id = ? LIMIT 1");
$stu_q->bind_param("i", $student_user_id);
$stu_q->execute();
$student = $stu_q->get_result()->fetch_assoc();
$stu_q->close();

if (!$student) {
    die("Student profile not found.");
}
$student_id = (int)$student['id'];

// Run fee due scanner
checkAndGenerateFeeDueNotifications($conn, $student_id);

// Handle mark all read POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    markAllStudentNotificationsRead($conn, $student_id);
    header("Location: student-notifications.php");
    exit();
}

// Fetch all notifications
$notifs = [];
$q = $conn->prepare("
    SELECT id, type, title, message, link_url, related_id, month_key, is_read, created_at
    FROM student_notifications
    WHERE student_id = ?
    ORDER BY id DESC
");
$q->bind_param("i", $student_id);
$q->execute();
$res = $q->get_result();
while ($r = $res->fetch_assoc()) {
    $notifs[] = $r;
}
$q->close();

include 'includes/header-2.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-primary mb-1"><i class="bi bi-bell-fill me-2"></i>Student Notification Center</h3>
            <p class="text-muted mb-0">Stay informed about payment approvals, fee due reminders, and admin updates.</p>
        </div>
        <div class="d-flex gap-2">
            <?php if (!empty($notifs)): ?>
                <form method="POST" class="m-0">
                    <button type="submit" name="mark_all_read" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                        <i class="bi bi-check2-all me-1"></i> Mark All as Read
                    </button>
                </form>
            <?php endif; ?>
            <a href="student-fee-payment.php" class="btn btn-primary btn-sm rounded-pill px-3">
                <i class="bi bi-credit-card me-1"></i> Pay Hostel Fees
            </a>
            <a href="students-dashboard.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                <i class="bi bi-house me-1"></i> Dashboard
            </a>
        </div>
    </div>

    <?php if (empty($notifs)): ?>
        <div class="card border-0 shadow-sm rounded-4 p-5 text-center">
            <i class="bi bi-bell-slash text-muted display-4 mb-3"></i>
            <h5 class="fw-bold text-dark">No Notifications Yet</h5>
            <p class="text-muted mb-0">When your payments are approved or fee due reminders are triggered, they will appear here.</p>
        </div>
    <?php else: ?>
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="list-group list-group-flush">
                <?php foreach ($notifs as $n): 
                    $is_unread = (int)$n['is_read'] === 0;
                    $bg_class = $is_unread ? 'bg-primary-subtle bg-opacity-25' : 'bg-white';
                    $icon = 'bi-bell-fill text-primary';
                    $badge_class = 'bg-primary';
                    $badge_text = 'Update';

                    if ($n['type'] === 'payment_approved') {
                        $icon = 'bi-check-circle-fill text-success';
                        $badge_class = 'bg-success';
                        $badge_text = 'Approved';
                    } elseif ($n['type'] === 'payment_rejected') {
                        $icon = 'bi-x-circle-fill text-danger';
                        $badge_class = 'bg-danger';
                        $badge_text = 'Rejected';
                    } elseif ($n['type'] === 'fee_due_7days') {
                        $icon = 'bi-exclamation-triangle-fill text-warning';
                        $badge_class = 'bg-warning text-dark';
                        $badge_text = 'Fee Due';
                    } elseif ($n['type'] === 'payment_submitted') {
                        $icon = 'bi-send-fill text-info';
                        $badge_class = 'bg-info';
                        $badge_text = 'Submitted';
                    }
                ?>
                    <div class="list-group-item p-4 border-bottom <?= $bg_class ?> position-relative notif-item" id="notif-<?= $n['id'] ?>">
                        <div class="d-flex align-items-start gap-3">
                            <div class="fs-3"><i class="bi <?= $icon ?>"></i></div>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-2">
                                    <h6 class="fw-bold mb-0 text-dark">
                                        <?= htmlspecialchars($n['title']) ?>
                                        <span class="badge <?= $badge_class ?> rounded-pill ms-2" style="font-size: 0.72rem;"><?= $badge_text ?></span>
                                        <?php if ($is_unread): ?>
                                            <span class="badge bg-danger rounded-pill ms-1" style="font-size: 0.65rem;">NEW</span>
                                        <?php endif; ?>
                                    </h6>
                                    <small class="text-muted"><i class="bi bi-clock me-1"></i><?= formatUIDate($n['created_at']) ?></small>
                                </div>
                                <p class="text-secondary mb-2" style="font-size: 0.95rem;"><?= htmlspecialchars($n['message']) ?></p>
                                
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($n['link_url'])): ?>
                                        <a href="<?= htmlspecialchars($n['link_url']) ?>" class="btn btn-sm btn-primary rounded-pill px-3 py-1">
                                            <?php if ($n['type'] === 'payment_approved'): ?>
                                                <i class="bi bi-receipt me-1"></i> View Official Receipt
                                            <?php elseif ($n['type'] === 'payment_rejected'): ?>
                                                <i class="bi bi-arrow-repeat me-1"></i> Resubmit Payment
                                            <?php elseif ($n['type'] === 'fee_due_7days'): ?>
                                                <i class="bi bi-credit-card me-1"></i> Pay Now
                                            <?php else: ?>
                                                <i class="bi bi-arrow-right me-1"></i> View Details
                                            <?php endif; ?>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($is_unread): ?>
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 text-muted btn-mark-read" data-id="<?= $n['id'] ?>">
                                            <i class="bi bi-check me-1"></i> Mark as Read
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.btn-mark-read').forEach(btn => {
        btn.addEventListener('click', function() {
            const notifId = this.dataset.id;
            const item = document.getElementById('notif-' + notifId);
            const fd = new FormData();
            fd.append('action', 'mark_read');
            fd.append('id', notifId);

            fetch('student-notifications-ajax.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        if (item) {
                            item.classList.remove('bg-primary-subtle', 'bg-opacity-25');
                            item.classList.add('bg-white');
                            const newBadge = item.querySelector('.badge.bg-danger');
                            if (newBadge) newBadge.remove();
                            btn.remove();
                        }
                        if (window.refreshStudentNotifications) {
                            window.refreshStudentNotifications();
                        }
                    }
                });
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
