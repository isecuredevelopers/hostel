<?php
session_start();

// --- Role-Based Access Control ---
if (!isset($_SESSION['user_role'])) {
    header("Location: staff-login.php");
    exit();
}

$allowed_roles = ['admin', 'superadmin'];
if (!in_array(strtolower($_SESSION['user_role']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "User Management | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
/* Dashboard Cards Grid - responsive tweaks */
.dashboard-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px;
    margin-top: 20px;
    align-items: stretch;
}

/* Card Style */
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
    z-index: 1;
}

.card-stats:hover .icon {
    transform: scale(1.12);
}

/* Card Colors (preserve original colors) */
.card-create { background: #0d6efd; }
.card-delete { background: #dc3545; }
.card-rights { background: #20c997; }
.card-list { background: #ffc107; color: #000; }

/* Welcome card small styling so it looks good on phones */
.welcome-card {
    background: #ffffff;
    padding: 18px;
    border-radius: 10px;
    margin-bottom: 18px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.04);
}
.welcome-card h2 { margin: 0 0 6px 0; font-size: 1.6rem; }
.welcome-card p { margin: 0; color: #556; }

/* Ensure links cover the card but allow accessibility order */
/* removed the absolute stretched-link approach; make the entire card an anchor instead */
a.card-stats {
    display: flex;            /* preserve flex layout */
    flex-direction: column;
    justify-content: center;
    text-decoration: none;    /* remove underline */
    color: inherit;           /* inherit text color */
    position: relative;       /* keep positioning consistent */
}

/* Responsive breakpoints */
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

/* keep box-sizing global for the module (safe) */
.dashboard-cards, .card-stats, .welcome-card { box-sizing: border-box; }
</style>

<div class="container-fluid">
    <div class="row">
        <!-- changed here: make main full width on small devices and reduce horizontal padding -->
        <main class="col-12 col-md-10 ms-sm-auto px-2 px-md-4 main-content">

            <div class="welcome-card">
                <h2>Manage Users</h2>
                <p>Admin can create, delete, manage rights and view user list here.</p>
            </div>

            <!-- User Management Cards -->
            <div class="dashboard-cards">
                <a href="create-user.php" class="card-stats card-create" aria-label="Create User">
                    <div class="icon"><i class="bi bi-person-plus"></i></div>
                    <h5>Create User</h5>
                </a>

                <a href="delete-user.php" class="card-stats card-delete" aria-label="Delete User">
                    <div class="icon"><i class="bi bi-person-dash"></i></div>
                    <h5>Delete User</h5>
                </a>

                <a href="manage-rights.php" class="card-stats card-rights" aria-label="Manage User Rights">
                    <div class="icon"><i class="bi bi-shield-lock"></i></div>
                    <h5>Manage User Rights</h5>
                </a>

                <a href="users-list.php" class="card-stats card-list" aria-label="Users List">
                    <div class="icon"><i class="bi bi-people"></i></div>
                    <h5>Users List</h5>
                </a>
            </div>

        </main>
    </div>
</div>

<!-- Bootstrap Icons CDN -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<?php include 'includes/footer.php'; ?>
