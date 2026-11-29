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
<style>
:root {
    /* Navbar height is dynamic now, but keep as a guide */
    --navbar-height-desktop: 70px; 
    --navbar-height-mobile: auto;
    --accent-color: #00f5ff;
    --text-light: #fff;
    --bg-color: #f0f3f7;
    --shadow: 0 4px 12px rgba(0,0,0,0.2); /* Slightly adjusted shadow */
}

body {
    font-family: 'Poppins', sans-serif;
    background: var(--bg-color);
    margin: 0;
    padding: 0;
    min-height: 100vh;
    background-image: radial-gradient(circle at 20% 20%, #e0e7ff 0%, #f0f3f7 100%);
    /* Ensure content starts below the fixed navbar */
    padding-top: var(--navbar-height-desktop); 
}

/* 🔹 Navbar */
.top-navbar {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: var(--navbar-height-desktop);
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 24px;
    background: linear-gradient(90deg, #6a11cb 0%, #2575fc 100%);
    box-shadow: var(--shadow);
    z-index: 1000;
}

.top-navbar .brand {
    display: flex;
    align-items: center;
    gap: 10px; /* Reduced gap */
    font-size: 1.2rem; /* Reduced font size for better fit on small screens */
    font-weight: 700;
    background: linear-gradient(90deg,#ff6a00,#ee0979);
    background-clip: text;
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    white-space: nowrap; /* Prevent breaking unnecessarily on desktop */
}

.top-navbar .brand img {
    width: 45px; /* Slightly reduced image size */
    height: 45px;
    border-radius: 50%;
    background: #fff;
    padding: 3px;
    box-shadow: 0 0 10px rgba(255,255,255,0.5);
    border: 2px solid #ee0979;
    transition: transform 0.3s;
}
.top-navbar .brand img:hover {
    transform: scale(1.1) rotate(5deg);
}

.top-navbar .nav-links {
    display: flex;
    align-items: center;
    gap: 15px; /* Reduced gap */
}

.top-navbar .nav-links a {
    color: #fff;
    text-decoration: none;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 0.95rem; /* Fixed smaller font size */
    padding: 6px 10px;
    border-radius: 6px;
    transition: 0.3s;
}
.top-navbar .nav-links a:hover {
    color: var(--accent-color);
    background: rgba(0,245,255,0.08);
}

/* 🔹 Responsive Navbar */
@media (max-width: 991px) {
    /* Tablet/Mobile Adjustments */
    .top-navbar .brand {
        font-size: 1.1rem;
    }
    .top-navbar .nav-links {
        gap: 10px;
    }
}

@media (max-width: 768px) {
    /* Mobile-specific stacking and layout */
    .top-navbar {
        height: var(--navbar-height-mobile); /* Allow height to auto-adjust */
        flex-direction: column;
        align-items: stretch;
        padding: 10px 15px; /* Adjust padding */
    }
    
    body {
        /* Adjust body padding for the auto-height navbar */
        padding-top: 120px; /* Give enough space for the stacked navbar (adjust as needed) */
    }

    .top-navbar .brand {
        justify-content: center; /* Center brand name */
        font-size: 1.2rem;
        margin-bottom: 5px;
        white-space: normal; /* Allow brand text to wrap if necessary */
        text-align: center;
    }

    .top-navbar .nav-links {
        justify-content: center;
        flex-wrap: wrap; /* Allow links to wrap to a new line */
        gap: 8px 15px; /* Vertical and horizontal gap */
    }

    .top-navbar .nav-links a {
        font-size: 0.9rem;
        padding: 5px 10px;
    }
}
</style>
</head>
<body>

<div class="top-navbar">
    <div class="brand">
        <img src="assets/img/logo.png" 
             onerror="this.src='https://ui-avatars.com/api/?name=Hostel&amp;background=6a11cb&amp;color=fff';" 
             alt="Hostel logo">
        DNYANASHREE HOSTEL & ACADEMICS
    </div>
    <div class="nav-links">
        <a href="students-dashboard.php"><i class="bi bi-house-door"></i> Home</a>
        <a href="student-fee-payment.php"><i class="bi bi-credit-card"></i> Pay Fees</a>
        <a href="student-invoices.php"><i class="bi bi-receipt"></i> Receipts & Dues</a>
        <a href="student-notifications.php"><i class="bi bi-bell"></i> Notifications <span class="badge bg-danger rounded-pill d-none ms-1" id="studentNotifBadge">0</span></a>
        <a href="reset-pass.php"><i class="bi bi-key"></i> Password</a>
        <a href="includes/logout-2.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </div>
</div>

<div class="main-content-area">
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/student-notifications.js"></script>
</body>
</html>