<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?php echo isset($page_title) ? $page_title : "Dnyanashree Girls Hostel"; ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/vendor/flatpickr/flatpickr.min.css">
<style>
:root{
    --sidebar-width: 260px;
    --sidebar-collapsed: 70px;
    --navbar-height: 70px;
    --sidebar-current-width: 260px;
    --primary-gradient: linear-gradient(90deg, #6a11cb, #2575fc);
    --accent-color: #00f5ff;
    --text-light: #fff;
    --bg-color: #f0f3f7;
    --shadow: 0 8px 25px rgba(0,0,0,0.18);
    --sidebar-bg: linear-gradient(180deg, #6a11cb 0%, #2575fc 100%);
    --sidebar-hover: rgba(255,255,255,0.18);
    --sidebar-active: rgba(255,255,255,0.28);
    --sidebar-border: 1.5px solid #00f5ff;
    --navbar-height-mobile: 100px; 
}

body {
    font-family: 'Poppins', sans-serif;
    background: var(--bg-color);
    margin: 0;
    padding: 0;
    min-height: 100vh;
    background-image: radial-gradient(circle at 20% 20%, #e0e7ff 0%, #f0f3f7 100%);
    padding-top: var(--navbar-height); 
}

.top-navbar {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: var(--navbar-height);
    display: flex;
    flex-direction: row;
    justify-content: space-between;
    align-items: center;
    padding: 0 32px;
    background: linear-gradient(90deg, #6a11cb 0%, #2575fc 100%);
    box-shadow: var(--shadow);
    z-index: 1000;
    border-bottom: var(--sidebar-border);
}
.top-navbar .brand {
    display: flex;
    align-items: center;
    gap: 14px;
    font-size: 1.7rem;
    font-weight: 700;
    background: linear-gradient(90deg,#ff6a00,#ee0979);
    background-clip: text;
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    letter-spacing: 1px;
    white-space: nowrap; 
} 
.top-navbar .brand img {
    width: 60px;
    height: 60px; 
    object-fit: cover;
    border-radius: 50%;
    background: #fff;
    padding: 5px;
    box-shadow: 0 0 18px rgba(255,255,255,0.7);
    transition: transform 0.35s;
    border: 2px solid #ee0979;
}
.top-navbar .brand img:hover {
    transform: scale(1.13) rotate(7deg);
}
.top-navbar .nav-links {
    display: flex;
    align-items: center;
    gap: 24px;
    margin-left: auto;
    margin-right: 0;
}
.top-navbar .nav-links a {
    color: #fff;
    text-decoration: none;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    position: relative;
    font-size: clamp(0.95rem, 2.2vw, 1.08rem);
    padding: 6px 14px;
    border-radius: 8px;
    transition: 0.3s;
    background: none;
}
.top-navbar .nav-links a::after {
    content: '';
    position: absolute;
    bottom: -4px;
    left: 0;
    width: 0;
    height: 2px;
    background: var(--accent-color);
    transition: width 0.3s;
}
.top-navbar .nav-links a:hover::after,
.top-navbar .nav-links a.active::after { 
    width: 100%;
}
.top-navbar .nav-links a:hover {
    color: var(--accent-color);
    background: rgba(0,245,255,0.08);
}
.top-navbar .nav-links a.active {
    color: var(--accent-color);
}

.sidebar-toggle {
    display: none;
    font-size: 2rem;
    cursor: pointer;
    color: var(--accent-color);
    margin-right: 10px;
    transition: color 0.2s;
    border: none;
    background: none;
    padding: 0;
}
.sidebar-toggle:hover {
    color: #ee0979;
}

.sidebar {
    position: fixed;
    top: var(--navbar-height);
    left: 0;
    width: var(--sidebar-width);
    height: calc(100% - var(--navbar-height));
    background: var(--sidebar-bg);
    padding-top: 34px;
    box-shadow: 5px 0 25px rgba(0,0,0,0.18);
    overflow-y: auto;
    transition: all 0.32s cubic-bezier(.68,-0.55,.27,1.55);
    border-right: var(--sidebar-border);
    z-index: 1002;
}
.sidebar.collapsed {
    width: var(--sidebar-collapsed);
}
.sidebar h3 {
    text-align: center;
    font-weight: 700;
    font-size: 1.25rem;
    color: var(--text-light);
    margin-bottom: 32px;
    letter-spacing: 1px;
    text-shadow: 0 0 8px rgba(255,255,255,0.6);
    white-space: nowrap;
    overflow: hidden;
    transition: opacity 0.3s;
}
.sidebar.collapsed h3 { opacity: 0; }
.sidebar a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 15px 22px;
    margin: 9px 16px;
    border-radius: 14px;
    color: var(--text-light);
    text-decoration: none;
    position: relative;
    transition: all 0.28s cubic-bezier(.68,-0.55,.27,1.55);
    white-space: nowrap;
    font-size: 1.08rem;
    font-weight: 500;
    box-shadow: 0 2px 8px rgba(0,245,255,0.04);
}
.sidebar a i {
    font-size: 1.5rem;
    transition: transform 0.3s;
}
.sidebar a span {
    transition: opacity 0.3s;
}
.sidebar.collapsed a span { opacity: 0; }
.sidebar a:hover i {
    transform: scale(1.22) rotate(10deg);
}
.sidebar a:hover {
    background: var(--sidebar-hover);
    transform: translateX(7px) scale(1.03);
    color: var(--accent-color);
}
.sidebar a.active {
    background: var(--sidebar-active);
    font-weight: 600;
    color: var(--accent-color);
}
.sidebar a::before {
    content: '';
    position: absolute;
    left: 0;
    top: 0;
    width: 4px;
    height: 100%;
    background: var(--accent-color);
    transform: scaleY(0);
    transition: transform 0.3s;
    border-radius: 4px;
}
.sidebar a:hover::before,
.sidebar a.active::before {
    transform: scaleY(1);
}

/* ========================================================
   UNIVERSAL SHARED DASHBOARD LAYOUT SYSTEM
   Guarantees all page content starts strictly AFTER the sidebar
   at all viewports (1920px, 1366px, 1024px, 768px, 480px).
======================================================== */

.main-content {
    min-height: calc(100vh - var(--navbar-height)); 
    background: rgba(255,255,255,0.12);
    border-radius: 24px 0 0 0;
    box-shadow: 0 2px 18px rgba(106,17,203,0.08);
    padding: 38px 32px 32px 32px;
}

@media (min-width: 769px) {
    :root {
        --sidebar-current-width: 260px;
    }
    body.sidebar-collapsed {
        --sidebar-current-width: 70px;
    }
    .sidebar.collapsed {
        width: var(--sidebar-collapsed);
    }

    /* All top-level page wrappers start AFTER the fixed sidebar */
    .main-content,
    .content-area,
    .main-wrapper,
    .content-wrapper,
    .main-content-wrapper,
    .page-wrapper,
    .fees-page,
    .app-main-layout,
    body > .container-fluid,
    body > .container,
    body > div.main-top-margin,
    body > div.page-wrapper {
        margin-left: var(--sidebar-current-width) !important;
        width: calc(100% - var(--sidebar-current-width)) !important;
        max-width: calc(100% - var(--sidebar-current-width)) !important;
        box-sizing: border-box !important;
        transition: margin-left 0.28s cubic-bezier(.4, 0, .2, 1), width 0.28s cubic-bezier(.4, 0, .2, 1), max-width 0.28s cubic-bezier(.4, 0, .2, 1);
    }

    /* Prevent double-offsetting when containers are nested */
    .container-fluid .main-content,
    .container-fluid .content-area,
    .container-fluid .main-wrapper,
    .container-fluid .content-wrapper,
    .container-fluid .main-content-wrapper,
    .container-fluid .page-wrapper,
    .main-wrapper .main-content,
    .main-wrapper .container-fluid,
    .content-area .container-fluid,
    .page-wrapper .container-fluid,
    .page-wrapper .main-content,
    .content-wrapper .container-fluid {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }

    /* Neutralize conflicting Bootstrap 12-col percentage shifts (col-md-10 ms-sm-auto)
       inside the already-offset container so content expands cleanly across 100% of the visible space */
    .container-fluid > .row > main.col-md-10,
    .container-fluid > .row > .col-md-10.ms-sm-auto,
    .container-fluid > .row > main.col-12.col-md-10,
    .main-content.col-md-10,
    main.col-md-10.ms-sm-auto {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        flex: 0 0 100% !important;
    }

    /* Footer also aligns to the visible content canvas */
    .footer {
        margin-left: var(--sidebar-current-width) !important;
        width: calc(100% - var(--sidebar-current-width)) !important;
        transition: margin-left 0.28s cubic-bezier(.4, 0, .2, 1), width 0.28s cubic-bezier(.4, 0, .2, 1);
        box-sizing: border-box !important;
    }
}

@media (max-width: 992px) and (min-width: 769px) {
    .top-navbar { padding: 0 20px; }
    .top-navbar .brand { font-size: 1.4rem; }
    .top-navbar .brand img { width: 48px; height: 48px; }
    .top-navbar .nav-links { gap: 14px; }
    .main-content { padding: 24px 18px; }
}

@media (max-width: 768px) {
    :root {
        --sidebar-current-width: 0px;
    }
    body.sidebar-collapsed {
        --sidebar-current-width: 0px;
    }

    body { padding-top: var(--navbar-height-mobile); }
    .top-navbar {
        height: var(--navbar-height-mobile); 
        padding: 10px 16px;
        flex-direction: column; 
        align-items: stretch;
    }
    .top-navbar .top-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 8px;
        gap: 10px;
    }
    .top-navbar .d-flex:first-child {
        flex: 1 1 auto; 
        min-width: 0;
    }
    .top-navbar .brand {
        font-size: 1.1rem;
        gap: 8px;
        white-space: nowrap; 
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .top-navbar .brand img { width: 38px; height: 38px; }
    .top-navbar .nav-links {
        display: flex !important;
        justify-content: center;
        flex-wrap: wrap;
        gap: 5px 10px;
        margin: 0;
        width: 100%;
    }
    .top-navbar .nav-links a {
        font-size: 0.85rem;
        padding: 4px 8px;
    }
    .sidebar-toggle { display: block; }
    .sidebar {
        left: -100%; 
        width: var(--sidebar-width); 
        height: 100%; 
        top: 0; 
        padding-top: 20px; 
    }
    .sidebar.collapsed { width: var(--sidebar-width); }
    body.sidebar-open .sidebar { left: 0; }

    /* On mobile, main content spans full available width without sidebar indentation */
    .main-content,
    .content-area,
    .main-wrapper,
    .content-wrapper,
    .main-content-wrapper,
    .page-wrapper,
    .fees-page,
    .app-main-layout,
    body > .container-fluid,
    body > .container,
    body > div.main-top-margin,
    body > div.page-wrapper {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        padding-left: 12px;
        padding-right: 12px;
        box-sizing: border-box !important;
    }

    .container-fluid > .row > main.col-md-10,
    .container-fluid > .row > .col-md-10.ms-sm-auto,
    .container-fluid > .row > main.col-12.col-md-10,
    .main-content.col-md-10,
    main.col-md-10.ms-sm-auto {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        flex: 0 0 100% !important;
    }

    .footer {
        margin-left: 0 !important;
        width: 100% !important;
    }
}
</style>
</head>
<body>

<div class="top-navbar">
    <div class="top-row d-flex align-items-center">
        <button class="bi bi-list sidebar-toggle" id="sidebarToggle" aria-controls="sidebar" aria-expanded="false" aria-label="Toggle sidebar"></button>
        <div class="brand">
            <img src="assets/img/logo.png" onerror="this.src='https://ui-avatars.com/api/?name=Hostel&amp;background=6a11cb&amp;color=fff';" alt="Hostel logo">
            DNYANASHREE HOSTEL & ACADEMICS
        </div>
        <div class="d-none d-lg-block"></div>
    </div>
    <div class="nav-links">
        <a href="admin-dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='admin-dashboard.php'?'active':''; ?>"><i class="bi bi-house-door"></i> Home</a>
        <a href="reset-password.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='reset-password.php'?'active':''; ?>"><i class="bi bi-key"></i> Change Password</a>
        <a href="includes/logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </div>
</div>

<?php $role = strtolower($_SESSION['ADMIN_ROLE'] ?? ''); ?>
<div class="sidebar" id="sidebar" role="navigation" aria-hidden="true" tabindex="-1">
    <a href="admin-dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='admin-dashboard.php'?'active':''; ?>"><i class="bi bi-speedometer2"></i> <span>Dashboard</span></a>
    <a href="admin-pending-admissions.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='admin-pending-admissions.php'?'active':''; ?>"><i class="bi bi-person-check-fill"></i> <span>Admissions</span></a>
    <a href="students.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='students.php'?'active':''; ?>"><i class="bi bi-people-fill"></i> <span>Students</span></a>
    <a href="rooms.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='rooms.php'?'active':''; ?>"><i class="bi bi-house-fill"></i> <span>Rooms</span></a>
    <a href="student-fees.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='student-fees.php'?'active':''; ?>"><i class="bi bi-cash-stack"></i> <span>Fees</span></a>
    <a href="complaints-report.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='complaints-report.php'?'active':''; ?>"><i class="bi bi-exclamation-circle-fill"></i> <span>Complaints</span></a>
    <a href="visitors-report.php" class="<?php echo in_array(basename($_SERVER['PHP_SELF']), ['visitors-report.php', 'visitors-register.php', 'visitors.php'])?'active':''; ?>"><i class="bi bi-person-bounding-box"></i> <span>Approved Visitors</span></a>
    <?php if($role !== 'warden'): ?>
    <a href="accounts-summary.php" class="<?php echo basename($_SERVER['PHP_SELF'])=='accounts-summary.php'?'active':''; ?>"><i class="bi bi-wallet2"></i> <span>Accounts</span></a>
    <?php endif; ?>
</div>

<div id="sidebarBackdrop" tabindex="-1" aria-hidden="true"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/vendor/flatpickr/flatpickr.min.js"></script>
<script>
    // --- Global Uniform DD/MM/YYYY Date Picker System ---
    (function() {
        function initAppDatepickers() {
            if (typeof flatpickr === 'undefined') return;

            // Target flatpickr inputs or any field with data-provide/datepicker/flatpickr-date
            const dateInputs = document.querySelectorAll('.flatpickr-date, .datepicker, input[data-datepicker="true"]');
            dateInputs.forEach(function(input) {
                if (input._flatpickr) return;
                flatpickr(input, {
                    dateFormat: "d/m/Y",
                    allowInput: true,
                    disableMobile: true,
                    locale: { firstDayOfWeek: 1 },
                    parseDate: function(dateStr, format) {
                        if (!dateStr) return null;
                        if (typeof dateStr === 'string') {
                            const dmy = dateStr.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
                            if (dmy) {
                                return new Date(parseInt(dmy[3], 10), parseInt(dmy[2], 10) - 1, parseInt(dmy[1], 10));
                            }
                            const ymd = dateStr.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/);
                            if (ymd) {
                                return new Date(parseInt(ymd[1], 10), parseInt(ymd[2], 10) - 1, parseInt(ymd[3], 10));
                            }
                        }
                        return new Date(dateStr);
                    }
                });
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initAppDatepickers);
        } else {
            initAppDatepickers();
        }
        window.initAppDatepickers = initAppDatepickers;
    })();
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    function isSmallScreen() { return window.matchMedia('(max-width: 768px)').matches; }

    function setSidebarState(open, isOverlay = false) {
        if (open) {
            document.body.classList.add('sidebar-open');
            toggleBtn.setAttribute('aria-expanded', 'true');
            sidebar.setAttribute('aria-hidden', 'false');
            const first = sidebar.querySelector('a');
            if (first) first.focus();
        } else {
            document.body.classList.remove('sidebar-open');
            toggleBtn.setAttribute('aria-expanded', 'false');
            sidebar.setAttribute('aria-hidden', 'true');
            if (isOverlay) toggleBtn.focus();
        }
    }

    function trapFocus(e) {
        if (!document.body.classList.contains('sidebar-open')) return;
        const focusable = sidebar.querySelectorAll('a, button, [tabindex]:not([tabindex="-1"])');
        if (!focusable.length) return;
        const first = focusable[0];
        const last = focusable[focusable.length -1];
        if (e.key === 'Tab') {
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); } 
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    }

    if (toggleBtn && sidebar) {
        sidebar.setAttribute('aria-hidden', isSmallScreen() ? 'true' : 'false');
        toggleBtn.setAttribute('aria-expanded', 'false');

        toggleBtn.addEventListener('click', () => {
            if (isSmallScreen()) { setSidebarState(!document.body.classList.contains('sidebar-open'), true); }
            else { const isCollapsed = sidebar.classList.toggle('collapsed'); document.body.classList.toggle('sidebar-collapsed', isCollapsed); toggleBtn.setAttribute('aria-expanded', !isCollapsed); }
        });
        
        sidebar.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => { if (isSmallScreen()) setSidebarState(false, true); });
        });
    }

    if (backdrop) { backdrop.addEventListener('click', () => { setSidebarState(false, true); }); }

    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && document.body.classList.contains('sidebar-open')) setSidebarState(false, true); trapFocus(e); });

    let resizeTimeout;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimeout);
        resizeTimeout = setTimeout(() => {
            if (!isSmallScreen()) {
                document.body.classList.remove('sidebar-open');
                if (document.body.classList.contains('sidebar-collapsed')) { sidebar.classList.add('collapsed'); } else { sidebar.classList.remove('collapsed'); }
                sidebar.setAttribute('aria-hidden', 'false');
                toggleBtn.setAttribute('aria-expanded', 'true'); 
            } else {
                sidebar.classList.remove('collapsed'); 
                sidebar.setAttribute('aria-hidden', 'true');
                toggleBtn.setAttribute('aria-expanded', 'false');
                document.body.classList.remove('sidebar-open'); 
            }
        }, 120);
    });
</script>

