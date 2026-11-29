<?php
session_start();
if(!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'staff', 'superadmin', 'warden'])) {
    header("Location: staff-login.php");
    exit();
}
$page_title = "Complaints Management | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
/* Dashboard Cards Grid */
.dashboard-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px;
    margin-top: 24px;
    align-items: stretch;
}

/* Card Style */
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
.card-register { background: #0d6efd; }
.card-pending { background: #ffc107; color:#000; }
.card-report { background: #198754; }

/* Ensure anchor covers card and is on top for touch */
a.stretched-link {
    position: absolute;
    top: 0; left: 0; width: 100%; height: 100%;
    z-index: 9999;
    display: block;
    pointer-events: auto;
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
    .dashboard-cards {
        grid-template-columns: repeat(1, 1fr);
        gap: 12px;
    }
    .card-stats {
        padding: 14px 12px;
        min-height: 120px;
        border-radius: 10px;
    }
    .card-stats .icon { font-size: 1.6rem; margin-bottom: 8px; }
    .card-stats h5 { font-size: 0.95rem; }
    .welcome-card { padding: 12px; }
}

.card-stats h5, .welcome-card p {
    word-break: break-word;
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <div class="welcome-card">
                <h2>Complaints Management</h2>
                <p>Admin can register, track pending complaints, and view complaint reports here.</p>
            </div>

            <div class="dashboard-cards">
                <div class="card-stats card-register">
                    <div class="icon"><i class="bi bi-pencil-square"></i></div>
                    <h5>Register Complaints</h5>
                    <a href="new-complaints.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-pending">
                    <div class="icon"><i class="bi bi-hourglass-split"></i></div>
                    <h5>Pending Complaints</h5>
                    <a href="pending-complaints.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-report">
                    <div class="icon"><i class="bi bi-file-earmark-bar-graph"></i></div>
                    <h5>Complaints Report</h5>
                    <a href="complaints-report.php" class="stretched-link"></a>
                </div>
            </div>

        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.card-stats').forEach(function(card) {
        if (!card.hasAttribute('role')) card.setAttribute('role', 'link');
        if (!card.hasAttribute('tabindex')) card.setAttribute('tabindex', '0');

        card.addEventListener('click', function(e) {
            if (e.target.closest('a.stretched-link')) return;
            var a = card.querySelector('a.stretched-link[href]');
            if (a && a.href) window.location.href = a.href;
        });

        card.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                var a = card.querySelector('a.stretched-link[href]');
                if (a && a.href) window.location.href = a.href;
            }
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
