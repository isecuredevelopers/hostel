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

$page_title = "Users List | Dnyanashree Girls Hostel";
include 'includes/header.php';
include 'includes/config.php';

// Add responsive styles
?>

// Add responsive styles
?>
<style>
/* filepath: c:\xampp\htdocs\hostel_project\users-list.php
   Responsive tweaks: enable horizontal scrolling and stacked layout on small screens */
.table-responsive { overflow-x: auto; -webkit-overflow-scrolling: touch; }

/* general spacing tweaks */
.main-content .container { max-width: 1100px; padding: 1rem; margin: 0 auto; }
.card { width: 100%; box-sizing: border-box; }

/* adjust table font and spacing */
.table { width: 100%; border-collapse: collapse; font-size: 0.95rem; }

/* Small screens: allow table to be scrolled and provide a stacked "cards" presentation */
@media (max-width: 768px) {
  .card { padding: 0.5rem; }
  .card-header { font-size: 1rem; padding: 0.5rem; }
  .table-responsive { margin: 0; }

  /* hide the header and stack rows */
  table.table thead { display: none; }
  table.table, table.table tbody, table.table tr, table.table td { display: block; width: 100%; }
  table.table tr { margin-bottom: 0.75rem; border-bottom: 1px solid #e9ecef; padding-bottom: 0.5rem; }
  table.table td { padding: 0.35rem 0; white-space: normal; text-align: left; }

  /* show column label in front of value */
  table.table td::before {
    content: attr(data-label);
    display: inline-block;
    font-weight: 600;
    width: 40%;
    min-width: 90px;
    margin-right: 0.5rem;
  }
}

/* Very small screens: reduce font-size */
@media (max-width: 420px) {
  .table { font-size: 0.88rem; }
  table.table td::before { width: 38%; min-width: 80px; }
}
</style>
<?php
// Fetch users
$result = $conn->query("SELECT name,email,role,created_at FROM users ORDER BY name ASC");
?>

<div class="main-content">
    <div class="container">
        <div class="card">
            <div class="card-header">Users List</div>
            <div class="card-body">
                <div class="table-responsive">
                <table class="table table-striped table-bordered">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email (User ID)</th>
                            <th>Role</th>
                            <th>Created At</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if($result && $result->num_rows>0): ?>
                        <?php while($row=$result->fetch_assoc()): ?>
                        <tr>
                            <td data-label="Name"><?php echo $row['name']; ?></td>
                            <td data-label="Email"><?php echo $row['email']; ?></td>
                            <td data-label="Role"><?php echo ucfirst($row['role']); ?></td>
                            <td data-label="Created At"><?php echo date('d-m-Y h:i A', strtotime($row['created_at'])); ?></td>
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

<?php include 'includes/footer.php'; ?>