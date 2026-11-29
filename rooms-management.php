<?php
session_start();

// --- Role-Based Access Control ---
if (!isset($_SESSION['user_role'])) {
    header("Location: staff-login.php");
    exit();
}

$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!in_array(strtolower($_SESSION['user_role']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Rooms Management | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>
<style>
/* ✅ Dashboard Cards Grid - same as User Management */
.dashboard-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px;
    margin-top: 20px;
    align-items: stretch;
}

/* ✅ Card Style */
.card-stats {
    position: relative;
    border-radius: 12px;
    padding: 22px 15px;
    color: #fff;
    text-align: center;
    font-weight: 600;
    cursor: pointer;
    overflow: hidden;
    transition: all 0.25s ease;
    min-height: 170px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    box-shadow: 0 6px 18px rgba(0,0,0,0.08);
    box-sizing: border-box;
}

.card-stats .icon {
    font-size: 2.2rem;
    margin-bottom: 12px;
    transition: transform 0.2s;
}

.card-stats:hover .icon {
    transform: scale(1.12);
}

/* ✅ Card Colors */
.card-dashboard { background: #0d6efd; }
.card-master { background: #20c997; }
.card-report { background: #ffc107; color:#000; }

/* ✅ Hover animation */
.card-stats:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 22px rgba(0,0,0,0.12);
}

/* ✅ Welcome card */
.welcome-card {
    background: #ffffff;
    padding: 18px;
    border-radius: 10px;
    margin-bottom: 18px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.04);
}
.welcome-card h2 { margin: 0 0 6px 0; font-size: 1.6rem; }
.welcome-card p { margin: 0; color: #556; }

/* ✅ Full clickable card */
a.card-stats {
    display: flex;
    flex-direction: column;
    justify-content: center;
    text-decoration: none;
    color: inherit;
}

/* ✅ Responsive */
@media (max-width: 992px) {
    .dashboard-cards { gap: 16px; }
    .card-stats { padding: 20px; min-height: 150px; }
    .card-stats .icon { font-size: 2rem; }
    .welcome-card h2 { font-size: 1.5rem; }
}

@media (max-width: 768px) {
    .dashboard-cards { gap: 14px; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); }
    .card-stats { padding: 16px; min-height: 140px; border-radius: 10px; }
    .card-stats .icon { font-size: 1.9rem; margin-bottom: 8px; }
    .card-stats h5 { font-size: 1rem; margin: 6px 0 0; }
    .welcome-card h2 { font-size: 1.35rem; }
    .welcome-card p { font-size: .95rem; }
}

@media (max-width: 480px) {
    .dashboard-cards { grid-template-columns: 1fr; gap: 12px; }
    .card-stats { padding: 12px; min-height: 120px; }
    .card-stats .icon { font-size: 1.6rem; margin-bottom: 6px; }
    .card-stats h5 { font-size: .95rem; }
    .welcome-card { padding: 12px; text-align: left; }
    .main-content { padding-left: 12px; padding-right: 12px; }
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-2 px-md-4 main-content">

            <div class="welcome-card">
                <h2>Manage Rooms & Beds</h2>
                <p>Admin, Superadmin, and Warden can view dashboards, manage rooms & beds, and generate reports here.</p>
            </div>

            <!-- ✅ Room Management Cards -->
            <div class="dashboard-cards">
                <a href="rooms.php" class="card-stats card-dashboard" aria-label="Rooms and Beds Dashboard">
                    <div class="icon"><i class="bi bi-grid"></i></div>
                    <h5>Rooms & Beds Dashboard</h5>
                </a>

                <a href="rooms-master.php" class="card-stats card-master" aria-label="Rooms and Beds Master">
                    <div class="icon"><i class="bi bi-building"></i></div>
                    <h5>Rooms & Beds Master</h5>
                </a>

                <a href="room-bed-student-report.php" class="card-stats card-report" aria-label="Room & Bed Wise Student Report">
                    <div class="icon"><i class="bi bi-people-fill"></i></div>
                    <h5>Room & Bed Wise Student Report</h5>
                </a>
            </div>

        </main>
    </div>
</div>

<!-- ✅ Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<?php include 'includes/footer.php'; ?>
