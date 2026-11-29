<?php
session_start();

// --- SECURE ACCESS CHECK ---
// Allow only authorized staff (admin, superadmin, warden)
$allowed_roles = ['admin', 'superadmin'];

if (!isset($_SESSION['ADMIN_ROLE']) || !in_array($_SESSION['ADMIN_ROLE'], $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Staff Management (HRMS) | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
/* --- Dashboard Layout & Design (Retained from Original Page) --- */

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

/* Icon + Hover Animation */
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

/* --- Color Themes for HRMS Functions (Using your original color scheme ideas) --- */
.card-master { background: #0d6efd; }       /* Blue - Core Data */
.card-onboarding { background: #198754; }    /* Green - Add Staff */
.card-docs { background: #6f42c1; }          /* Purple - Documents */
.card-attendance { background: #ffc107; color: #000; } /* Yellow - Time */
.card-leave { background: #0dcaf0; color: #000; }     /* Cyan - Leave */
.card-roster { background: #fd7e14; }        /* Orange - Duty */
.card-payroll { background: #20c997; }       /* Teal - Salary */
.card-helpdesk { background: #dc3545; }      /* Red - Complaints */
.card-approvals { background: #6610f2; }     /* Indigo - Workflow */

/* Full link overlay */
a.stretched-link {
    position: absolute;
    top: 0; left: 0; width: 100%; height: 100%;
    z-index: 9999;
    display: block;
    text-decoration: none;
}

/* Responsive adjustments */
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
    .card-stats h5 { font-size: 0.95rem; }
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <div class="welcome-card">
                <h2>Hostel Staff Management System (HRMS)</h2>
                <p>Manage staff profiles, attendance, payroll, and workflow requests systematically.</p>
            </div>
            
            <hr> 

            <h3>📂 HR & Data Management</h3>
            <div class="dashboard-cards">

                <div class="card-stats card-master">
                    <div class="icon"><i class="bi bi-person-lines-fill"></i></div>
                    <h5>View/Edit Staff Profile</h5>
                    <a href="staff-list-profiles.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-onboarding">
                    <div class="icon"><i class="bi bi-person-plus-fill"></i></div>
                    <h5>Add New Staff (Onboarding)</h5>
                    <a href="staff-add-onboarding.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-docs">
                    <div class="icon"><i class="bi bi-file-earmark-lock-fill"></i></div>
                    <h5>Documents & Records</h5>
                    <a href="staff-documents.php" class="stretched-link"></a>
                </div>

            </div>
            
            <hr> 
            
            <h3>⏳ Time & Attendance Management</h3>
            <div class="dashboard-cards">

                <div class="card-stats card-attendance">
                    <div class="icon"><i class="bi bi-calendar-check"></i></div>
                    <h5>Daily Attendance Log</h5>
                    <a href="staff-attendance-log.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-leave">
                    <div class="icon"><i class="bi bi-person-x-fill"></i></div>
                    <h5>Leave Management (Apply/Approve)</h5>
                    <a href="staff-leave-requests.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-roster">
                    <div class="icon"><i class="bi bi-clock-history"></i></div>
                    <h5>Shift/Duty Roster</h5>
                    <a href="staff-duty-roster.php" class="stretched-link"></a>
                </div>

            </div>

            <hr> 
            
            <h3>💰 Payroll & Workflow</h3>
            <div class="dashboard-cards">

                <div class="card-stats card-payroll">
                    <div class="icon"><i class="bi bi-cash-coin"></i></div>
                    <h5>Salary Processing (Payroll)</h5>
                    <a href="staff-salary-process.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-helpdesk">
                    <div class="icon"><i class="bi bi-question-circle-fill"></i></div>
                    <h5>Staff Complaints/Helpdesk</h5>
                    <a href="staff-helpdesk-tickets.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-approvals">
                    <div class="icon"><i class="bi bi-check-circle-fill"></i></div>
                    <h5>My Approvals <small>(Warden/Admin)</small></h5>
                    <a href="staff-my-approvals.php" class="stretched-link"></a>
                </div>

            </div>
            
        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.card-stats').forEach(function(card) {
        // Ensure card is accessible and keyboard focusable
        if (!card.hasAttribute('role')) card.setAttribute('role', 'link');
        if (!card.hasAttribute('tabindex')) card.setAttribute('tabindex', '0');

        card.addEventListener('click', function(e) {
            // Check if the click target is NOT the stretched link (to avoid double clicks)
            if (e.target.closest('a.stretched-link')) return;
            var a = card.querySelector('a.stretched-link[href]');
            if (a && a.href) window.location.href = a.href;
        });

        card.addEventListener('keydown', function(e) {
            // Handle keyboard activation (Enter or Space key)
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