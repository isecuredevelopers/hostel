<?php
session_start();

// --- FIXED SECURITY CHECK ---
// Allow 'admin', 'superadmin', or 'warden' roles to access this page.
$allowed_roles = ['admin', 'superadmin', 'warden'];

// Check if the ADMIN_ROLE session key exists AND if its value is in the allowed list.
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array($_SESSION['ADMIN_ROLE'], $allowed_roles)) {
    // If the check fails, redirect the user to the login page.
    header("Location: staff-login.php");
    exit();
}
// ----------------------------------------------------

$page_title = "Mess Management | Dnyanashree Girls Hostel";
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
.card-enroll { background: #0d6efd; }
.card-allocate { background: #6610f2; }
.card-deallocate { background: #dc3545; }
.card-menu { background: #198754; }
.card-feedback { background: #ffc107; color:#000; }
.card-calendar { background: #20c997; }
.card-invoice { background: #fd7e14; }

/* Full link overlay */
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

/* Responsive */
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
                <h2>Mess Management</h2>
                <p>Manage mess enrollments, menu, student allocations, feedback, and invoices here.</p>
            </div>

            <div class="dashboard-cards">
                <div class="card-stats card-enroll">
                    <div class="icon"><i class="bi bi-person-lines-fill"></i></div>
                    <h5>Mess Enrollments</h5>
                    <a href="mess-enrollments.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-allocate">
                    <div class="icon"><i class="bi bi-person-plus-fill"></i></div>
                    <h5>Allocate Students</h5>
                    <a href="mess-allocate.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-deallocate">
                    <div class="icon"><i class="bi bi-person-dash-fill"></i></div>
                    <h5>Deallocate Students</h5>
                    <a href="mess-deallocate.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-menu">
                    <div class="icon"><i class="bi bi-table"></i></div>
                    <h5>Mess Menu Table</h5>
                    <a href="mess-menu.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-feedback">
                    <div class="icon"><i class="bi bi-chat-dots-fill"></i></div>
                    <h5>Students Feedback</h5>
                    <a href="mess-feedback.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-calendar">
                    <div class="icon"><i class="bi bi-calendar3-event"></i></div>
                    <h5>Students Calendar</h5>
                    <a href="mess-calendar.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-invoice">
                    <div class="icon"><i class="bi bi-receipt-cutoff"></i></div>
                    <h5>Mess Invoice</h5>
                    <a href="mess-invoice.php" class="stretched-link"></a>
                </div>
            </div>

        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.card-stats').forEach(function(card) {
        // Accessibility improvements
        if (!card.hasAttribute('role')) card.setAttribute('role', 'link');
        if (!card.hasAttribute('tabindex')) card.setAttribute('tabindex', '0');

        card.addEventListener('click', function(e) {
            // Navigate if clicked
            if (e.target.closest('a.stretched-link')) return;
            var a = card.querySelector('a.stretched-link[href]');
            if (a && a.href) window.location.href = a.href;
        });

        card.addEventListener('keydown', function(e) {
            // Navigate on Enter or Space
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