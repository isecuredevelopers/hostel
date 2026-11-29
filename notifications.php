<?php
session_start();

// ✅ Access Control: Same logic as other admin pages
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') || 
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'admin') ||
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'warden') ||
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'superadmin');

if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Notifications | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
/* ========================================================
   DASHBOARD PAGE STYLE (Matching Leave Management Design)
======================================================== */
.dashboard-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px;
    margin-top: 24px;
    align-items: stretch;
}

.card-stats {
    position: relative;
    border-radius: 12px;
    padding: 22px 16px;
    color: #fff;
    text-align: center;
    font-weight: 600;
    cursor: pointer;
    overflow: hidden;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
    min-height: 160px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    box-shadow: 0 6px 18px rgba(0,0,0,0.08);
}

.welcome-card {
    background: rgba(0,0,0,0.03);
    padding: 18px;
    border-radius: 10px;
    margin-top: 8px;
    margin-bottom: 12px;
}
.welcome-card h2 {
    margin: 0 0 6px;
    font-size: 1.25rem;
}
.welcome-card p {
    margin: 0;
    font-size: 0.95rem;
    color: rgba(0,0,0,0.65);
}

.card-stats .icon {
    font-size: 2.25rem;
    margin-bottom: 12px;
    transition: transform 0.25s;
}
.card-stats:hover {
    transform: translateY(-6px);
    box-shadow: 0 10px 24px rgba(0,0,0,0.12);
}
.card-stats:hover .icon {
    transform: scale(1.12);
}

.card-stats h5 {
    margin: 0;
    font-size: 1rem;
    line-height: 1.2;
}

/* 🎨 Card Colors */
.card-all { background: #0d6efd; }        /* Blue */
.card-students { background: #20c997; }   /* Teal */
.card-staff { background: #ffc107; color:#000; }  /* Yellow */
.card-send { background: #6f42c1; }       /* Purple */

a.stretched-link {
    position: absolute;
    top: 0; left: 0; width: 100%; height: 100%;
    z-index: 9999;
    display: block;
    pointer-events: auto;
    text-decoration: none;
}

.card-stats > * { position: relative; z-index: 1; }

@media (max-width: 768px) {
    .dashboard-cards {
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 14px;
        margin-top: 18px;
    }
    .card-stats {
        padding: 18px 12px;
        min-height: 140px;
    }
    .card-stats .icon { font-size: 2rem; margin-bottom: 10px; }
    .welcome-card h2 { font-size: 1.1rem; }
}
@media (max-width: 480px) {
    .dashboard-cards { grid-template-columns: repeat(1, 1fr); gap: 12px; }
    .card-stats { padding: 14px 12px; min-height: 120px; border-radius: 10px; }
    .card-stats .icon { font-size: 1.6rem; margin-bottom: 8px; }
    .card-stats h5 { font-size: 0.95rem; }
    .welcome-card { padding: 12px; }
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <!-- ✅ Page Header -->
            <div class="welcome-card">
                <h2>Notifications Center</h2>
                <p>Manage all notifications sent to students and staff, or create new announcements.</p>
            </div>

            <!-- ✅ Dashboard Cards -->
            <div class="dashboard-cards">
                <div class="card-stats card-send">
                    <div class="icon"><i class="bi bi-send-check-fill"></i></div>
                    <h5>Send New Notification</h5>
                    <a href="notifications-send.php" class="stretched-link" aria-label="Send new notification"></a>
                </div>

                <div class="card-stats card-all">
                    <div class="icon"><i class="bi bi-bell-fill"></i></div>
                    <h5>All Notifications</h5>
                    <a href="notifications-all.php" class="stretched-link" aria-label="View all notifications"></a>
                </div>

                <div class="card-stats card-students">
                    <div class="icon"><i class="bi bi-person-badge"></i></div>
                    <h5>Student Notifications</h5>
                    <a href="notifications-students.php" class="stretched-link" aria-label="Manage student notifications"></a>
                </div>

                <div class="card-stats card-staff">
                    <div class="icon"><i class="bi bi-people-fill"></i></div>
                    <h5>Staff Notifications</h5>
                    <a href="notifications-staff.php" class="stretched-link" aria-label="Manage staff notifications"></a>
                </div>

                <div class="card-stats" style="background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);">
                    <div class="icon"><i class="bi bi-envelope-at-fill"></i></div>
                    <h5>Email & SMS Gateways</h5>
                    <a href="notification-settings.php" class="stretched-link" aria-label="Configure Email and SMS"></a>
                </div>

                <div class="card-stats" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);">
                    <div class="icon"><i class="bi bi-file-earmark-code-fill"></i></div>
                    <h5>Message Templates</h5>
                    <a href="notification-templates.php" class="stretched-link" aria-label="Manage Message Templates"></a>
                </div>

                <div class="card-stats" style="background: linear-gradient(135deg, #059669 0%, #047857 100%);">
                    <div class="icon"><i class="bi bi-journal-check"></i></div>
                    <h5>Audit & Dispatch Logs</h5>
                    <a href="notification-logs.php" class="stretched-link" aria-label="View Communication Logs"></a>
                </div>

            </div>

        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<script>
// ========================================================
// JS for Accessibility & Click Handling (Same as others)
// ========================================================
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.card-stats').forEach(function(card) {
        if (!card.hasAttribute('role')) card.setAttribute('role', 'link');
        if (!card.hasAttribute('tabindex')) card.setAttribute('tabindex', '0');

        const link = card.querySelector('a.stretched-link[href]');
        card.addEventListener('click', function(e) {
            if (e.target.closest('a.stretched-link')) return; 
            if (link && link.href) window.location.href = link.href;
        });
        card.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (link && link.href) window.location.href = link.href;
            }
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
