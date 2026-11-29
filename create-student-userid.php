<?php
session_start();
include 'includes/config.php';

// --- 1. SECURITY CHECK (FIXED: Checking for specific Admin Session Keys) ---
// Only admin can access. Checks for ADMIN_ID and converts ADMIN_ROLE to lowercase for robust check.
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ID']) || !in_array(strtolower($_SESSION['ADMIN_ROLE'] ?? ''), $allowed_roles, true)) {
    header("Location: staff-login.php");
    exit();
}
// -------------------------------------------------------------------------

$page_title = "Create Student User IDs";
$msg = "";

// --- 2. Handle creation of users with manually set password (FIXED: Logic to handle checkbox and password inputs) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_userid'])) {
    
    // Get the IDs that were EXPLICITLY CHECKED
    $selected_ids = $_POST['selected_students'] ?? []; 
    // Get the passwords entered (indexed by student ID)
    $passwords_input = $_POST['students'] ?? [];

    if (empty($selected_ids)) {
        $msg = "<div class='alert alert-warning text-center'>⚠️ Please select at least one student to create a user ID.</div>";
    } else {
        $created = 0;
        $linked = 0;
        $skipped = 0;

        // Iterate ONLY over the checked student IDs
        foreach ($selected_ids as $sid_str) {
            $sid = intval($sid_str);
            
            // Check if a password was provided for this specific ID
            $password = trim($passwords_input[$sid] ?? ''); 

            if (empty($password)) {
                $skipped++;
                continue; // Skip if selected but password is empty
            }

            // Fetch student info
            $stmt = $conn->prepare("SELECT id, full_name, email FROM students WHERE id=?");
            $stmt->bind_param("i", $sid);
            $stmt->execute();
            $stu = $stmt->get_result()->fetch_assoc();
            $stmt->close(); // Close the first statement

            if ($stu && !empty($stu['email']) && !empty($stu['full_name'])) {
                $name = trim($stu['full_name']);
                $email = trim($stu['email']);

                // Check if user exists (use name and email as keys)
                $check = $conn->prepare("SELECT id FROM users WHERE name=? AND email=?");
                $check->bind_param("ss", $name, $email);
                $check->execute();
                $res = $check->get_result();
                $check->close(); // Close the check statement

                if ($res->num_rows > 0) {
                    // Already exists → link (Update students.user_id)
                    $existing = $res->fetch_assoc();
                    $uid = $existing['id'];
                    $update = $conn->prepare("UPDATE students SET user_id=? WHERE id=?");
                    $update->bind_param("ii", $uid, $sid);
                    $update->execute();
                    $update->close();
                    $linked++;
                } else {
                    // Create new user with admin-provided password
                    $hashed = password_hash($password, PASSWORD_DEFAULT);

                    $insert = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'student')");
                    $insert->bind_param("sss", $name, $email, $hashed);
                    if ($insert->execute()) {
                        $uid = $conn->insert_id;
                        $update = $conn->prepare("UPDATE students SET user_id=? WHERE id=?");
                        $update->bind_param("ii", $uid, $sid);
                        $update->execute();
                        $update->close();
                        $created++;
                    } else {
                        // Error creating user
                        $skipped++;
                    }
                    $insert->close();
                }
            } else {
                $skipped++;
            }
        } // end foreach

        $msg = "<div class='alert alert-success text-center'>
                     ✅ **$created** new user(s) created<br>
                     🔗 **$linked** linked (already existed)<br>
                     ⛔ **$skipped** skipped (missing info or password)
                </div>";
    }
}

// Fetch all students with current user status
$students = $conn->query("
    SELECT s.*, 
           u.id AS user_created
    FROM students s
    LEFT JOIN users u
      ON u.email = s.email  -- Simpler link check using just email (assuming email is unique)
    ORDER BY s.id DESC
");

include 'includes/header.php';
?>

<style>
body { background: #f8fafc; font-family: 'Poppins', sans-serif; display: flex; flex-direction: column; min-height: 100vh; }
.main-content { flex: 1; padding: 50px 20px 40px; display: flex; justify-content: center;}
.card { width: 100%; max-width: 1200px; background: #fff; border: none; border-radius: 1rem; box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
.card-header { background: #007bff; color: white; text-align: center; padding: 1rem; border-radius: 1rem 1rem 0 0; }
.table thead { background: #007bff; color: white; }
.table th, .table td { text-align: center; vertical-align: middle; }
.table-hover tbody tr:hover { background: #eef4ff; }

/* Password input box */
input.password-input {
    width: 120px;
    padding: 0.35rem 0.5rem;
    border-radius: 0.35rem;
    border: 1px solid #ced4da;
    background-color: #f1f1f1; /* Light gray for disabled state */
}

input.password-input:enabled {
    background-color: #fff;
    border-color: #007bff;
}

/* Responsive table for mobile */
@media (max-width: 768px) {
    .table thead { display: none; }
    .table, .table tbody, .table tr, .table td { display: block; width: 100%; }
    .table tr { background: #fff; border-radius: 10px; margin-bottom: 1rem; box-shadow: 0 2px 6px rgba(0,0,0,0.08); padding: 0.8rem; }
    .table td { text-align: left !important; border: none; padding: 0.4rem 0.5rem; }
    .table td::before { content: attr(data-label); font-weight: 600; color: #007bff; display: block; margin-bottom: 4px; }
    input.password-input { width: 100%; margin-top: 0.3rem; }
}
</style>

<div class="main-content">
    <div class="card">
        <div class="card-header">
            <h4><i class="bi bi-person-badge"></i> Create Student User IDs</h4>
        </div>
        <div class="card-body p-3 p-md-4">
            <?php echo $msg; ?>
            <form method="POST" action="">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Select</th>
                                <th>Full Name</th>
                                <th>Email</th>
                                <th>Contact</th>
                                <th>Room</th>
                                <th>Bed</th>
                                <th>Password</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($students->num_rows > 0): ?>
                                <?php while ($s = $students->fetch_assoc()): ?>
                                    <tr>
                                        <td data-label="Select">
                                            <?php if (!$s['user_created']): ?>
                                                <input type="checkbox" name="selected_students[]" value="<?= $s['id']; ?>" class="student-checkbox">
                                            <?php else: ?>
                                                <i class="bi bi-check-circle text-success"></i>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Name"><?= htmlspecialchars($s['full_name']); ?></td>
                                        <td data-label="Email"><?= htmlspecialchars($s['email']); ?></td>
                                        <td data-label="Contact"><?= htmlspecialchars($s['contact']); ?></td>
                                        <td data-label="Room"><?= htmlspecialchars($s['room_no']); ?></td>
                                        <td data-label="Bed"><?= htmlspecialchars($s['bed_no']); ?></td>
                                        <td data-label="Password">
                                            <?php if (!$s['user_created']): ?>
                                                <input type="password" class="password-input" 
                                                       name="students[<?= $s['id']; ?>]" 
                                                       placeholder="Set password" 
                                                       id="pass-<?= $s['id']; ?>" 
                                                       disabled>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Status">
                                            <?php if ($s['user_created']): ?>
                                                <span class="badge bg-success">User Created</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Pending</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="8" class="text-center text-muted py-3">No students found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="text-center mt-3">
                    <button type="submit" name="create_userid" class="btn btn-primary px-4 py-2">
                        <i class="bi bi-person-check"></i> Create Selected User IDs
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">

<script>
// --- UX Improvement: Enable/Disable password field when checkbox is toggled ---
document.addEventListener('DOMContentLoaded', function() {
    const table = document.querySelector('table');
    
    table.addEventListener('change', function(event) {
        if (event.target.classList.contains('student-checkbox')) {
            // Get the student ID from the checkbox value
            const studentId = event.target.value;
            // Get the corresponding password field using its ID
            const passwordField = document.getElementById('pass-' + studentId);
            
            if (passwordField) {
                // Enable/disable the password field based on whether the checkbox is checked
                passwordField.disabled = !event.target.checked;
                
                if (!event.target.checked) {
                    passwordField.value = ''; // Clear password if unchecked
                }
            }
        }
    });
});
</script>

<?php include 'includes/footer.php'; ?>