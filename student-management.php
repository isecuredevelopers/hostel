<?php
session_start();

// --- START: SECURITY & ROLE CHECK FIX ---

// 1. Session Existence Check (Using the established Admin Keys)
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

// 2. Define Allowed Roles for THIS Specific Page
$allowed_roles = ['admin', 'superadmin', 'warden']; 
$user_role = strtolower($_SESSION['ADMIN_ROLE']);

// 3. Role Authorization Check
if (!in_array($user_role, $allowed_roles)) {
    switch ($user_role) {
        case 'staff':
            header("Location: staff-dashboard.php");
            break;
        default:
            header("Location: admin-dashboard.php"); 
            break;
    }
    exit();
}
// --- END: SECURITY & ROLE CHECK FIX ---

$page_title = "Student Management | Dnyanashree Girls Hostel";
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

/* Welcome card / page header */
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
.card-new { background: #0d6efd; }
.card-allocate { background: #198754; }
.card-deallocate { background: #dc3545; }
.card-fees { background: #ffc107; color:#000; }
.card-roomchange { background: #20c997; }
.card-checkin { background: #6c757d; }
.card-profile { background: #6f42c1; }
.card-userid { background: #0dcaf0; color: #000; } 
.card-academy-alloc { background: #e83e8c; } 
.card-academy-fees { background: #fd7e14; }

/* 🔹 New Exit Cards */
.card-exit { background: #ff4d4d; }
.card-exit-report { background: #17a2b8; }

/* Ensure anchor covers card */
a.stretched-link {
    position: absolute;
    top: 0; left: 0; width: 100%; height: 100%;
    z-index: 9999;
    display: block;
    pointer-events: auto;
    text-decoration: none;
}

/* Keep content above anchor overlay */
.card-stats > * {
    position: relative;
    z-index: 1;
}

/* Responsive tweaks */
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

/* Utility: keep text wrapping nicely */
.card-stats h5, .welcome-card p {
    word-break: break-word;
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <div class="welcome-card">
                <h2>Student Management</h2>
                <p>Admin can manage student admissions, room allocations, fees, and profiles here.</p>
            </div>

            <div class="dashboard-cards">

                <div class="card-stats card-new">
                    <div class="icon"><i class="bi bi-person-plus"></i></div>
                    <h5>New Admission</h5>
                    <a href="addmition-form.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-allocate">
                    <div class="icon"><i class="bi bi-door-open"></i></div>
                    <h5>Allocate Room & Bed</h5>
                    <a href="allocate-room.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-deallocate">
                    <div class="icon"><i class="bi bi-door-closed"></i></div>
                    <h5>Deallocate Room & Bed</h5>
                    <a href="deallocate-room.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-fees">
                    <div class="icon"><i class="bi bi-cash-stack"></i></div>
                    <h5>Fees Application</h5>
                    <a href="fees-application.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-academy-alloc">
                    <div class="icon"><i class="bi bi-mortarboard"></i></div>
                    <h5>Academy Addmitions</h5>
                    <a href="academy-addmition.php" class="stretched-link"></a> 
                </div>

                <div class="card-stats card-academy-fees">
                    <div class="icon"><i class="bi bi-journal-check"></i></div>
                    <h5>Academy Daily Report</h5>
                    <a href="academy-daily-report.php" class="stretched-link"></a> 
                </div>

                <div class="card-stats card-checkin">
                    <div class="icon"><i class="bi bi-box-arrow-in-right"></i></div>
                    <h5>Student Check in & Check Out</h5>
                    <a href="checkin-checkout.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-roomchange">
                    <div class="icon"><i class="bi bi-file-earmark-bar-graph"></i></div>
                    <h5>Check In & Check Out Report</h5>
                    <a href="checkin-checkout-report.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-profile">
                    <div class="icon"><i class="bi bi-person-badge"></i></div>
                    <h5>Profile Update</h5>
                    <a href="profile-update.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-userid">
                    <div class="icon"><i class="bi bi-person-vcard"></i></div>
                    <h5>Create Student User ID</h5>
                    <a href="create-student-userid.php" class="stretched-link"></a>
                </div>

                <!-- 🔹 NEW EXIT CARDS ADDED -->
                <div class="card-stats card-exit">
                    <div class="icon"><i class="bi bi-person-dash"></i></div>
                    <h5>Exit Students</h5>
                    <a href="exit-students.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-exit-report">
                    <div class="icon"><i class="bi bi-file-earmark-text"></i></div>
                    <h5>Exit Student Report</h5>
                    <a href="exit-student-report.php" class="stretched-link"></a>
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
            if (a && a.href) {
                window.location.href = a.href;
            }
        });

        card.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                var a = card.querySelector('a.stretched-link[href]');
                if (a && a.href) {
                    window.location.href = a.href;
                }
            }
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
