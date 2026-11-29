<?php
session_start();
include 'includes/config.php';

// Replace access control to allow admin, superadmin, warden and set current admin vars
$allowed_roles = ['admin', 'superadmin', 'warden'];
$current_admin_role = strtolower($_SESSION['ADMIN_ROLE'] ?? '');
$current_admin_email = $_SESSION['ADMIN_EMAIL'] ?? '';
if (!isset($_SESSION['ADMIN_ID']) || !in_array($current_admin_role, $allowed_roles, true)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Delete User | Dnyanashree Girls Hostel";
$msg = "";

// If ADMIN_EMAIL isn't set, we can sometimes fetch the email from the database using ADMIN_ID here, 
// but for simplicity, let's assume ADMIN_EMAIL is set or use a placeholder check.

if(isset($_POST['delete_user'])){
    $email_to_delete = trim($_POST['email'] ?? '');

    if ($email_to_delete === '') {
        $msg = "<div class='alert alert-warning text-center'>⚠️ Invalid email.</div>";
    } elseif (!empty($current_admin_email) && $email_to_delete === $current_admin_email) {

        // Prevent self-deletion
        $msg = "<div class='alert alert-warning text-center'>⚠️ You cannot delete your own account while logged in.</div>";

    } else {
        // Lookup the target user's role first (prepared statement)
        $stmt = $conn->prepare("SELECT role FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email_to_delete);
        $stmt->execute();
        $res = $stmt->get_result();
        $can_delete = true;
        $target_role = '';

        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $target_role = strtolower($row['role'] ?? '');
        } else {
            $msg = "<div class='alert alert-warning text-center'>⚠️ User not found.</div>";
            $can_delete = false;
        }
        $stmt->close();

        // Prevent deleting a superadmin unless current user is a superadmin
        if ($can_delete && $target_role === 'superadmin' && $current_admin_role !== 'superadmin') {
            $msg = "<div class='alert alert-danger text-center'>❌ You are not allowed to delete a superadmin account.</div>";
            $can_delete = false;
        }

        if ($can_delete) {
            $stmt_del = $conn->prepare("DELETE FROM users WHERE email = ?");
            $stmt_del->bind_param("s", $email_to_delete);

            if($stmt_del->execute()){
                $stmt_del->close();
                // PRG pattern: redirect after successful deletion
                header("Location: " . $_SERVER['PHP_SELF'] . "?msg=deleted");
                exit();
            } else {
                $msg = "<div class='alert alert-danger text-center'>❌ Failed to delete user.</div>";
            }
            $stmt_del->close();
        }
    }
}

// Check for success message after PRG redirect
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $msg = "<div class='alert alert-success text-center'>✅ User deleted successfully!</div>";
}

// Fetch users
$result = $conn->query("SELECT name,email,role FROM users ORDER BY name ASC");

include 'includes/header.php';
?>

<style>
/* Container */
.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 15px;
}

/* Page basics */
body {
    background: #e3f2fd;
    margin:0;
    font-family:'Segoe UI', sans-serif;
    display:flex;
    flex-direction:column;
    min-height:100vh;
}

.main-content {
    flex:1;
    padding:20px 15px;
}

/* Card */
.card {
    border-radius: 1rem;
    box-shadow:0 8px 25px rgba(0,0,0,0.1);
    background:#fff;
    transition:0.3s;
    overflow:hidden;
}
.card:hover { transform:translateY(-3px); box-shadow:0 12px 35px rgba(0,0,0,0.15); }

.card-header {
    border-radius:1rem 1rem 0 0;
    background: linear-gradient(90deg,#dc3545,#e63946); /* Red gradient for Delete */
    color:#fff;
    font-weight:600;
    text-align:center;
    font-size:1.2rem;
    padding:12px 15px;
}

.card-body {
    padding: 16px;
}

/* Table */
.table {
    width:100%;
    border-collapse:collapse;
    border-radius:0.8rem;
    overflow:hidden;
    margin-bottom:0;
}
.table th, .table td {
    padding:10px 12px;
    vertical-align:middle;
}
.table th {
    background:#f1f5f9;
    font-weight:600;
    text-align:left;
}

/* Buttons */
.btn-sm {
    padding: .35rem .5rem;
    font-size: .85rem;
}
.btn-danger {
    transition:0.15s;
}
.btn-danger:hover {
    transform:translateY(-2px);
}

/* Alerts & footer */
.alert {
    border-radius:0.6rem;
    font-size:1rem;
    margin-bottom:15px;
}

/* Footer */
footer {
    width:100%;
    background:#0d6efd;
    color:#fff;
    text-align:center;
    padding:12px 0;
    flex-shrink:0;
}

/* Responsive Table Scroll */
.table-responsive {
    overflow-x:auto;
}

/* Small screen: convert table to stacked cards */
@media (max-width: 767.98px) {
    .card-header { font-size:1rem; padding:10px; }
    .table thead { display: none; }
    .table, .table tbody, .table tr, .table td {
        display: block;
        width: 100%;
    }
    .table tr {
        margin-bottom: 12px;
        border-bottom: 1px solid #e9ecef;
        padding: 10px 0;
    }
    .table td {
        padding: 8px 12px;
        text-align: right;
        position: relative;
    }
    .table td::before {
        content: attr(data-label);
        position: absolute;
        left: 12px;
        width: 50%;
        text-align: left;
        font-weight:600;
        color:#495057;
    }
    .btn, .btn-sm {
        width:100%;
        box-sizing:border-box;
    }
}

/* Medium screens adjustments */
@media (min-width: 768px) and (max-width: 991.98px) {
    .container { padding: 0 12px; }
    .card-body { padding: 14px; }
}
</style>

<div class="main-content">
    <div class="container">
        <div class="card">
            <div class="card-header">
                Delete Users
            </div>
            <div class="card-body">
                <?php echo $msg; ?>
                <div class="table-responsive">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email (User ID)</th>
                            <th>Role</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if($result && $result->num_rows>0): ?>
                        <?php while($row=$result->fetch_assoc()): ?>

                        <?php 
                            $target_email = $row['email'];
                            $target_role = strtolower($row['role']);

                            // UI-LEVEL PROTECTION
                            $disable_btn = false;
                            $title_msg = "";
                            
                            if ($target_email === $current_admin_email) {
                                $disable_btn = true;
                                $title_msg = "You cannot delete your own account";
                            }

                            if ($target_role === "superadmin" && $current_admin_role !== "superadmin") {
                                $disable_btn = true;
                                $title_msg = "Only a superadmin can delete another superadmin";
                            }
                        ?>

                        <tr>
                            <td data-label="Name"><?php echo htmlspecialchars($row['name']); ?></td>
                            <td data-label="Email (User ID)"><?php echo htmlspecialchars($row['email']); ?></td>
                            <td data-label="Role"><?php echo ucfirst(htmlspecialchars($row['role'])); ?></td>
                            <td data-label="Action">

                                <form method="POST" onsubmit="return confirm('WARNING: Are you sure you want to delete the user <?php echo htmlspecialchars($row['email']); ?>? This action cannot be undone.');">

                                    <input type="hidden" name="email" value="<?php echo htmlspecialchars($row['email']); ?>">

                                    <button type="submit" 
                                            name="delete_user" 
                                            class="btn btn-sm btn-danger"
                                            <?php if($disable_btn) echo 'disabled title="'.$title_msg.'"'; ?>>
                                        Delete
                                    </button>

                                </form>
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

<script>
document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.table').forEach(function(table){
        var headers = Array.from(table.querySelectorAll('thead th')).map(function(th){ return th.innerText.trim(); });
        table.querySelectorAll('tbody tr').forEach(function(row){
            Array.from(row.querySelectorAll('td')).forEach(function(td, idx){
                if(!td.hasAttribute('data-label') && headers[idx]) {
                    td.setAttribute('data-label', headers[idx]);
                }
            });
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
