<?php
session_start();
// include 'includes/config.php'; // Included later
// 🛑 FIX 1: Access Control - Checking for specific ADMIN_ID and ADMIN_ROLE
$allowed_roles = ['admin', 'superadmin'];
if (!isset($_SESSION['ADMIN_ID']) || !in_array(strtolower($_SESSION['ADMIN_ROLE'] ?? ''), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}
$page_title = "Manage User Rights | Dnyanashree Girls Hostel";
include 'includes/header.php'; 
$msg = "";
include 'includes/config.php'; 
?>
<style>
/* make table cells wrap long emails/names and keep rows readable */
.table td, .table th {
    word-break: break-word;
    vertical-align: middle;
}

/* reduce spacing and font size on very small screens */
@media (max-width: 575.98px) {
    .card .card-body { padding: 0.75rem; }
    .table { font-size: 0.9rem; }
    .manage-role-form .form-select, .manage-role-form .btn {
        width: 100% !important;
    }
    .manage-role-form { gap: 0.5rem; }
}

/* ensure form is inline on small+ screens and stacked on xs */
.manage-role-form {
    display: flex;
    gap: 0.5rem;
    align-items: center;
    flex-wrap: nowrap;
}
@media (max-width: 575.98px) {
    .manage-role-form { flex-direction: column; align-items: stretch; }
}

/* slightly tighter table cell padding on small screens */
@media (max-width: 767.98px) {
    .table td, .table th { padding: .45rem .5rem; }
}
</style>

<?php
// Function to check a user's current role (Needed for update logic)
function get_user_role($conn, $email) {
    // Uses Prepared Statement
    $stmt = $conn->prepare("SELECT role FROM users WHERE email=?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stmt->close();
        return $row['role'];
    }
    $stmt->close();
    return null;
}

// Update Rights
if(isset($_POST['update_rights'])){
    // Input validation and sanitization
    $email = trim($_POST['email']);
    $new_role = trim($_POST['role']);

    // Roles that CANNOT be changed FROM (Super Admin and Student are protected)
    $protected_source_roles = ['superadmin', 'student'];

    // Role that CANNOT be changed TO (Super Admin cannot be assigned)
    $protected_target_role = 'superadmin';

    // 1. Check the CURRENT role of the user being targeted
    $current_role = get_user_role($conn, $email);
    
    $error_message = "";

    // A. Check if the user is attempting to change a protected user's role
    if (in_array($current_role, $protected_source_roles)) {
        $error_message = "⚠️ **Permission Denied:** Cannot change the role of a **Super Admin** or **Student** user.";
    }

    // B. Check if the user is attempting to set the role to 'superadmin'
    if ($new_role === $protected_target_role) {
        // If there was no prior error, set the new error message.
        if (empty($error_message)) {
            $error_message = "⚠️ **Permission Denied:** You cannot assign the **Super Admin** role to any user.";
        }
    }


    if (!empty($error_message)) {
        $msg = "<div class='alert alert-warning text-center'>".$error_message."</div>";
    } else {
        // Proceed with update for Admin, Warden, Staff
        $stmt = $conn->prepare("UPDATE users SET role=? WHERE email=?");
        // Note: $new_role is used here - Prepared statement prevents SQL injection
        $stmt->bind_param("ss", $new_role, $email); 
        if($stmt->execute()){
            // After role change, clear session if the current admin changed their own role 
            // (a more advanced check would be needed, but this is fine for now)
            $msg = "<div class='alert alert-success text-center'>✅ User rights updated successfully!</div>";
        } else {
            $msg = "<div class='alert alert-danger text-center'>❌ Failed to update rights. Error: " . $stmt->error . "</div>";
        }
        $stmt->close();
    }
}

// Fetch users
$result = $conn->query("SELECT name,email,role FROM users ORDER BY name ASC");
?>

<div class="main-content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-header">Manage User Rights</div>
            <div class="card-body">
                <?php echo $msg; ?>
                <div class="table-responsive">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email (User ID)</th>
                            <th>Current Role</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if($result && $result->num_rows>0): ?>
                        <?php while($row=$result->fetch_assoc()): ?>
                        <?php
                            // 2. Check the current role to decide if the form should be displayed/enabled
                            // Only Admin, Warden, Staff can be edited
                            $is_role_editable = !in_array($row['role'], ['superadmin']); // Allow changing a student's role to warden/staff/admin, but not from superadmin.
                            // However, based on your original logic:
                            $is_role_editable = !in_array($row['role'], ['superadmin', 'student']);
                            
                            // Let's stick to your original requirement: Can't change superadmin or student role FROM.
                            $is_role_editable = !in_array($row['role'], ['superadmin', 'student']);
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <td>
                                <?php 
                                    $role_text = ucfirst($row['role']);
                                    $badge_class = 'bg-primary';
                                    if ($row['role'] == 'superadmin') $badge_class = 'bg-danger';
                                    else if ($row['role'] == 'admin') $badge_class = 'bg-success';
                                    else if ($row['role'] == 'warden') $badge_class = 'bg-info text-dark';
                                    else if ($row['role'] == 'student') $badge_class = 'bg-secondary';
                                    
                                    echo "<span class='badge {$badge_class}'>{$role_text}</span>";
                                ?>
                            </td>
                            <td>
                                <?php if ($is_role_editable): ?>
                                    <form method="POST" class="manage-role-form">
                                        <input type="hidden" name="email" value="<?php echo htmlspecialchars($row['email']); ?>">
                                        <select name="role" class="form-select form-select-sm" required style="min-width:160px;">
                                            <option value="">-- Change Role --</option>
                                            <option value="admin" <?php echo ($row['role'] == 'admin') ? 'selected' : ''; ?>>Admin</option>
                                            <option value="warden" <?php echo ($row['role'] == 'warden') ? 'selected' : ''; ?>>Warden</option>
                                            <option value="staff" <?php echo ($row['role'] == 'staff') ? 'selected' : ''; ?>>Staff</option>
                                            <option value="student" <?php echo ($row['role'] == 'student') ? 'selected' : ''; ?>>Student</option>
                                            </select>
                                        <button type="submit" name="update_rights" class="btn btn-sm btn-primary">Update</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge bg-danger">Role Protected</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="4" class="text-center">No users found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
// Close mysqli result set
if (isset($result) && is_object($result)) {
    $result->close();
}
// Include the footer file
include 'includes/footer.php'; 
?>