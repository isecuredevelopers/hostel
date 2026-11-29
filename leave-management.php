<?php
session_start();

// ✅ Session and role check
$is_admin = (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') || 
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'admin') ||
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'warden') ||
            (isset($_SESSION['ADMIN_ROLE']) && strtolower($_SESSION['ADMIN_ROLE']) === 'superadmin');

if (!$is_admin) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Leave Management | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
/* ========================================================
   DASHBOARD CARD DESIGN (Responsive + Professional)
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

/* Card Colors */
.card-students { background: #0dcaf0; }    /* Light Blue */
.card-report { background: #6f42c1; }      /* Purple */

/* Ensure anchor covers card */
a.stretched-link {
    position: absolute;
    top: 0; left: 0; width: 100%; height: 100%;
    z-index: 9999;
    display: block;
    text-decoration: none;
}

.card-stats > * {
    position: relative;
    z-index: 1;
}

@media (max-width: 768px) {
    .dashboard-cards {
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 14px;
    }
    .card-stats {
        padding: 18px 12px;
        min-height: 140px;
    }
    .card-stats .icon { font-size: 2rem; margin-bottom: 10px; }
}

@media (max-width: 480px) {
    .dashboard-cards {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    .card-stats {
        padding: 14px 12px;
        min-height: 120px;
        border-radius: 10px;
    }
    .card-stats .icon { font-size: 1.6rem; margin-bottom: 8px; }
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content"> 

            <div class="welcome-card">
                <h2>Leave Management</h2>
                <p>Admins can manage student leaves and view leave reports here.</p>
            </div>

            <div class="dashboard-cards">
                <!-- 🧑‍🎓 Student Leave Card -->
                <div class="card-stats card-students">
                    <div class="icon"><i class="bi bi-person-badge"></i></div>
                    <h5>Student Leaves</h5>
                    <a href="student-approve-leave.php" class="stretched-link" aria-label="Manage Student Leaves"></a>
                </div>

                <!-- 📊 Leave Report Card -->
                <div class="card-stats card-report">
                    <div class="icon"><i class="bi bi-bar-chart-line-fill"></i></div>
                    <h5>Leave Reports</h5>
                    <a href="leaves-report.php" class="stretched-link" aria-label="View Leave Reports"></a>
                </div>
            </div>

        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<script>
// ✅ Accessibility: Click + Keyboard navigation for cards
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.card-stats').forEach(function(card) {
        const link = card.querySelector('a.stretched-link[href]');
        if (!card.hasAttribute('role')) card.setAttribute('role', 'link');
        if (!card.hasAttribute('tabindex')) card.setAttribute('tabindex', '0');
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
