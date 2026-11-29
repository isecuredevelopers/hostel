<?php
session_start();

// --- START: SECURITY & ROLE CHECK ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$allowed_roles = ['admin', 'superadmin', 'accountant']; 
$user_role = strtolower($_SESSION['ADMIN_ROLE']);

if (!in_array($user_role, $allowed_roles)) {
    header("Location: admin-dashboard.php"); 
    exit();
}
// --- END: SECURITY & ROLE CHECK ---

$page_title = "Accounts Management | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
/* Dashboard Cards Grid */
.dashboard-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px;
    margin-top: 24px;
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

/* Card Hover */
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
}

/* Card Colors */
.card-fees { background: #0d6efd; }
.card-expense { background: #dc3545; }
.card-income { background: #198754; }
.card-ledger { background: #6f42c1; }
.card-report { background: #20c997; }
.card-balance { background: #ffc107; color: #000; }
.card-receipt { background: #6c757d; }
.card-summary { background: #0dcaf0; color:#000; }

/* Stretch link */
a.stretched-link {
    position: absolute;
    top: 0; left: 0; width: 100%; height: 100%;
    z-index: 9999;
    display: block;
    text-decoration: none;
}

/* Responsive */
@media (max-width: 768px) {
    .dashboard-cards { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); }
    .card-stats { padding: 18px 12px; min-height: 140px; }
    .card-stats .icon { font-size: 2rem; }
}
@media (max-width: 480px) {
    .dashboard-cards { grid-template-columns: 1fr; }
    .card-stats { padding: 14px 12px; min-height: 120px; }
    .card-stats .icon { font-size: 1.8rem; }
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <div class="welcome-card">
                <h2>Accounts Management</h2>
                <p>Manage all hostel financial transactions, receipts, fees, and ledger reports here.</p>
            </div>

            <div class="dashboard-cards">

                <div class="card-stats card-fees">
                    <div class="icon"><i class="bi bi-cash-coin"></i></div>
                    <h5>Student Fees Records</h5>
                    <a href="student-fees.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-expense">
                    <div class="icon"><i class="bi bi-journal-minus"></i></div>
                    <h5>Hostel Expense Entry</h5>
                    <a href="expense-entry.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-income">
                    <div class="icon"><i class="bi bi-journal-plus"></i></div>
                    <h5>Income Entry (Other than Fees)</h5>
                    <a href="income-entry.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-ledger">
                    <div class="icon"><i class="bi bi-book"></i></div>
                    <h5>Ledger & Day Book</h5>
                    <a href="ledger-daybook.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-balance">
                    <div class="icon"><i class="bi bi-bank"></i></div>
                    <h5>Balance Sheet</h5>
                    <a href="balance-sheet.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-report">
                    <div class="icon"><i class="bi bi-file-earmark-bar-graph"></i></div>
                    <h5>Monthly / Yearly Reports</h5>
                    <a href="accounts-reports.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-receipt">
                    <div class="icon"><i class="bi bi-receipt"></i></div>
                    <h5>Payment Receipts</h5>
                    <a href="payment-receipts.php" class="stretched-link"></a>
                </div>

                <div class="card-stats card-summary">
                    <div class="icon"><i class="bi bi-bar-chart-line"></i></div>
                    <h5>Accounts Summary Dashboard</h5>
                    <a href="accounts-summary.php" class="stretched-link"></a>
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
