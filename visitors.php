<?php
session_start();
include 'includes/config.php';

// ✅ Access Control
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') || 
            (isset($_SESSION['ADMIN_ROLE']) && in_array(strtolower($_SESSION['ADMIN_ROLE']), ['admin','superadmin','warden']));
if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Visitors Management | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
/* ========================================================
   VISITORS MANAGEMENT PAGE - RESPONSIVE DASHBOARD STYLE
======================================================== */
main.main-content {
    margin-left: var(--sidebar-current-width, 260px);
    width: calc(100% - var(--sidebar-current-width, 260px));
    min-height: 100vh;
    background: #f8f9fa;
    transition: all 0.3s ease;
}

/* Welcome section */
.welcome-card {
    background: rgba(0,0,0,0.03);
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 20px;
}
.welcome-card h2 {
    font-size: 1.35rem;
    font-weight: 600;
    margin-bottom: 6px;
}
.welcome-card p {
    font-size: 0.95rem;
    color: rgba(0,0,0,0.65);
    margin: 0;
}

/* Dashboard Cards Grid */
.dashboard-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 20px;
}

/* Card Styles */
.card-stats {
    position: relative;
    border-radius: 14px;
    padding: 22px 16px;
    color: #fff;
    text-align: center;
    font-weight: 600;
    cursor: pointer;
    overflow: hidden;
    min-height: 160px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    box-shadow: 0 6px 18px rgba(0,0,0,0.08);
    transition: transform 0.25s ease, box-shadow 0.25s ease;
}
.card-stats:hover {
    transform: translateY(-6px);
    box-shadow: 0 10px 24px rgba(0,0,0,0.15);
}
.card-stats .icon {
    font-size: 2.3rem;
    margin-bottom: 12px;
    transition: transform 0.25s ease;
}
.card-stats:hover .icon {
    transform: scale(1.1);
}
.card-stats h5 {
    margin: 0;
    font-size: 1.05rem;
}

/* Color Themes */
.card-register { background: #198754; }   /* Green */
.card-report { background: #0dcaf0; color: #000; } /* Cyan */

/* Stretched Link (for entire card click) */
a.stretched-link {
    position: absolute;
    inset: 0;
    z-index: 5;
    text-decoration: none;
}

/* Responsive Fixes */
@media (max-width: 991px) {
    .welcome-card { padding: 16px; }
    .dashboard-cards { gap: 16px; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); }
    .card-stats { min-height: 140px; }
    .card-stats .icon { font-size: 2rem; margin-bottom: 10px; }
}

@media (max-width: 768px) {
    main.main-content { margin-left: 0 !important; width: 100% !important; padding: 0 10px; }
}

@media (max-width: 575px) {
    .dashboard-cards { grid-template-columns: 1fr; gap: 12px; }
    .card-stats { padding: 14px; min-height: 120px; border-radius: 10px; }
    .card-stats .icon { font-size: 1.6rem; margin-bottom: 8px; }
    .card-stats h5 { font-size: 0.95rem; }
    .welcome-card h2 { font-size: 1.1rem; }
}
</style>

<main class="main-content">
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12 col-md-12 px-md-4">

                <!-- 🟢 Header Section -->
                <div class="welcome-card">
                    <h2><i class="bi bi-person-badge me-2 text-success"></i>Visitors Management</h2>
                    <p>Access the visitor log or generate reports for all guest entries and exits.</p>
                </div>

                <!-- 🟢 Dashboard Cards -->
                <div class="dashboard-cards">

                    <div class="card-stats card-register">
                        <div class="icon"><i class="bi bi-person-lines-fill"></i></div>
                        <h5>Visitors Register</h5>
                        <a href="visitors-register.php" class="stretched-link" aria-label="View visitors register"></a>
                    </div>

                    <div class="card-stats card-report">
                        <div class="icon"><i class="bi bi-people-fill"></i></div>
                        <h5>Approved Visitors</h5>
                        <small class="text-dark fw-normal mt-1">View approved visits & add additional visitors</small>
                        <a href="visitors-report.php" class="stretched-link" aria-label="Approved visitors management"></a>
                    </div>

                </div>
            </div>
        </div>
    </div>
</main>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<script>
// ========================================================
// Accessibility & Click Handling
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
