<?php
session_start();
include 'includes/config.php'; 

// --- 1. Security Check (Fixed to use correct Session Keys) ---
// If STUDENT_ID is not set OR STUDENT_ROLE is not 'student', redirect.
if (!isset($_SESSION['STUDENT_ID']) || ($_SESSION['STUDENT_ROLE'] ?? null) !== 'student') {
    
    // Defensive coding: Destroy session if access is unauthorized
    session_unset();
    session_destroy();
    header("Location: student-login.php");
    exit();
}

// 💡 Data Initialization and Setup (Fixed to use correct Session ID)
$page_title = "My Mess Menu | Dnyanashree Girls Hostel";
$student_user_id = (int)$_SESSION['STUDENT_ID']; // Corrected Variable Usage
$allocated_mess_name = ''; 
$menu_data = [];
$error_message = '';

// --- 2. Get students.id (Profile ID) ---
$student_profile_id = 0;
// Fetch the student's primary ID (from students table) using the user_id (from users/session)
$profile_sql = "SELECT id FROM students WHERE user_id = ?"; 
$stmt_profile = $conn->prepare($profile_sql);

if ($stmt_profile && $stmt_profile->bind_param("i", $student_user_id) && $stmt_profile->execute()) {
    $profile_result = $stmt_profile->get_result();
    if ($profile_data = $profile_result->fetch_assoc()) {
        $student_profile_id = $profile_data['id'];
    }
    $stmt_profile->close();
} 

// ----------------------------------------------------------------------
// --- 3. Find Allocated Mess Name ---
// ----------------------------------------------------------------------
if ($student_profile_id > 0) {
    $mess_alloc_sql = "
        SELECT ml.mess_name 
        FROM mess_allocations ma
        JOIN mess_list ml ON ml.id = ma.mess_id
        WHERE ma.student_id = ? AND ma.status = 'active'
        ORDER BY ma.id DESC LIMIT 1
    ";
    $stmt_mess = $conn->prepare($mess_alloc_sql);

    if ($stmt_mess && $stmt_mess->bind_param("i", $student_profile_id) && $stmt_mess->execute()) {
        $mess_result = $stmt_mess->get_result();
        if ($mess_info = $mess_result->fetch_assoc()) {
            $allocated_mess_name = htmlspecialchars($mess_info['mess_name']); 
        }
        $stmt_mess->close();
    }
} else {
    $error_message = "Your student profile could not be loaded. Please contact administration.";
}

// ----------------------------------------------------------------------
// --- 4. Fetch Weekly Mess Menu using the Allocated Mess Name ---
// ----------------------------------------------------------------------
if (!empty($allocated_mess_name)) {
    // Ordering by FIELD to ensure correct Mon-Sun sequence (assuming day_name field matches)
    $menu_sql = "
        SELECT 
            day_name, 
            breakfast, 
            lunch, 
            dinner 
        FROM mess_menu 
        WHERE mess_name = ? 
        ORDER BY FIELD(day_name, 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday')
    ";
    $stmt_menu = $conn->prepare($menu_sql);

    if ($stmt_menu && $stmt_menu->bind_param("s", $allocated_mess_name) && $stmt_menu->execute()) {
        $menu_result = $stmt_menu->get_result();
        $menu_data = $menu_result->fetch_all(MYSQLI_ASSOC);
        $stmt_menu->close();
    }
    
    if (empty($menu_data)) {
        $error_message = "No weekly menu found for the assigned Mess: **" . $allocated_mess_name . "**. Menu yet to be updated by admin.";
    }

} elseif ($student_profile_id > 0) {
    $error_message = "You are currently **Not Allotted** to any Mess service. Please contact administration.";
}


include 'includes/header-2.php'; 
?>

<style>
/* --- Global Layout Fix for Footer --- */
html, body {
    height: 100%;
    margin: 0;
    display: flex;
    flex-direction: column;
}

.main-content { 
    padding: 30px; 
    background-color: #f8f9fa;
    flex-grow: 1; /* This makes the content area take up all available space */
} 

/* --- Mess Menu Specific Styles --- */
.menu-card {
    border-radius: 15px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.05);
}
.menu-table-responsive {
    overflow-x: auto;
}
.menu-table {
    min-width: 900px; 
}
.menu-table th {
    background-color: #495057;
    color: white;
    font-weight: 600;
    text-align: center;
    vertical-align: middle;
    padding: 15px 8px;
}
.menu-table td {
    vertical-align: top; /* Important for multi-line menu items */
    font-size: 0.9rem;
    padding: 12px 8px;
    line-height: 1.4;
}
.day-column {
    font-weight: 700;
    background-color: #e9ecef;
    color: #0d6efd;
    text-align: center;
}
.meal-item {
    white-space: pre-wrap;
}
</style>

<div class="main-content">
    <div class="container-fluid">
        <h2 class="mb-4 text-primary"><i class="bi bi-basket3-fill me-2"></i> Weekly Mess Menu</h2>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4>Assigned Mess: <span class="badge bg-success"><?= empty($allocated_mess_name) ? 'N/A' : $allocated_mess_name ?></span></h4>
            <span class="text-muted">Effective from: Current Week</span>
        </div>

        <?php if ($error_message): ?>
            <div class="alert alert-warning" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= nl2br(htmlspecialchars($error_message)) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($menu_data)): ?>
            <div class="card menu-card">
                <div class="card-body p-0">
                    <div class="menu-table-responsive">
                        <table class="table table-bordered table-striped mb-0 menu-table">
                            <thead>
                                <tr>
                                    <th style="width: 15%;">Day</th>
                                    <th style="width: 25%;">Breakfast (07:30 - 09:00)</th>
                                    <th style="width: 30%;">Lunch (12:30 - 14:00)</th>
                                    <th style="width: 30%;">Dinner (20:00 - 21:30)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($menu_data as $day_menu): ?>
                                    <tr>
                                        <td class="day-column"><?= htmlspecialchars($day_menu['day_name']) ?></td>
                                        <td class="meal-item"><?= htmlspecialchars($day_menu['breakfast']) ?></td>
                                        <td class="meal-item"><?= htmlspecialchars($day_menu['lunch']) ?></td>
                                        <td class="meal-item"><?= htmlspecialchars($day_menu['dinner']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <small class="text-muted mt-3 d-block text-end">*Menu items are subject to slight changes based on market availability.</small>
        <?php endif; ?>

    </div>
</div>

<?php 
// Footer is included here, and the CSS ensures it stays at the bottom.
include 'includes/footer.php'; 
?>