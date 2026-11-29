<?php
session_start();
include 'includes/config.php';

// 🛑 FIX 1: Access Control (Admin, Superadmin, Warden) - Checking for ADMIN_ID and ADMIN_ROLE
// This ensures that only allowed admin roles can access the page.
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ID']) || !in_array(strtolower($_SESSION['ADMIN_ROLE'] ?? ''), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}
// ---------------------------------------------------------------------------------

$page_title = "Create User | Dnyanashree Girls Hostel";
$msg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $role = strtolower(trim($_POST['role']));

    if ($name && $email && $password && $role) {
        // Check if user exists
        $check = $conn->prepare("SELECT id FROM users WHERE email=?");
        $check->bind_param("s", $email);
        $check->execute();
        $res = $check->get_result();
        $check->close(); // ✅ CLOSURE: Statement closed

        if ($res->num_rows > 0) {
            $msg = "<div class='alert alert-danger text-center'>❌ User already exists with this email!</div>";
        } else {
            // Hash password and insert
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?,?,?,?)");
            
            // Check if the statement preparation succeeded
            if ($stmt) {
                $stmt->bind_param("ssss", $name, $email, $hashed, $role);
                if ($stmt->execute()) {
                    // Optional: Clear form data after success by redirecting
                    // header("Location: create-user.php?success=1"); 
                    // exit();
                    $msg = "<div class='alert alert-success text-center'>✅ User created successfully!</div>";
                } else {
                    $msg = "<div class='alert alert-danger text-center'>❌ Error creating user: " . $stmt->error . "</div>";
                }
                $stmt->close(); // ✅ CLOSURE: Statement closed
            } else {
                 $msg = "<div class='alert alert-danger text-center'>❌ Database error preparing insert query.</div>";
            }
        }
    } else {
        $msg = "<div class='alert alert-warning text-center'>⚠️ Please fill all fields.</div>";
    }
}

// Check for success message after optional redirect
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $msg = "<div class='alert alert-success text-center'>✅ User created successfully!</div>";
}

include 'includes/header.php';
?>

<style>
/* Responsive layout and spacing */
body {
    background: linear-gradient(135deg, #f3f4f6, #e9f0fa);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    margin: 0;
    font-family: 'Poppins', sans-serif;
}

/* default (mobile-first) spacing */
.page-wrapper {
    flex: 1;
    padding-top: 24px; 
    padding-bottom: 24px;
    display: flex;
    align-items: flex-start;
}

/* container row sizing */
.row.full-height {
    min-height: 60vh;
}

/* Card styling */
.card {
    border: none;
    border-radius: 0.8rem;
    box-shadow: 0 6px 24px rgba(0,0,0,0.06);
    background: #fff;
    transition: transform 0.22s ease, box-shadow 0.22s ease;
    overflow: hidden;
}
.card:hover {
    transform: translateY(-4px);
}

/* card header and controls */
.card-header {
    border-radius: 0.8rem 0.8rem 0 0 !important;
    padding: 0.75rem 1rem;
}

/* inputs/buttons */
.form-control, .form-select {
    border-radius: 0.5rem;
    padding: 0.6rem 0.75rem;
    font-size: 0.95rem;
}

.btn-primary {
    border-radius: 0.6rem;
    background: #007bff;
    border: none;
    padding: 0.6rem 0.9rem;
}

.btn-primary:hover {
    background: #0056b3;
}

/* input-group button: keep compact on small screens */
.input-group .btn {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
    padding: 0.4rem 0.6rem;
}

/* media queries for larger screens */
@media (min-width: 576px) {
    .page-wrapper { padding-top: 40px; padding-bottom: 32px; }
    .row.full-height { min-height: 65vh; }
    .card { border-radius: 1rem; }
    .card-header { padding: 1rem 1.25rem; }
}

@media (min-width: 768px) {
    .page-wrapper { padding-top: 80px; }
    .row.full-height { min-height: 70vh; }
    .card-body { padding: 1.25rem 1.5rem; }
    .form-control, .form-select { font-size: 1rem; padding: 0.75rem; }
}

@media (min-width: 1200px) {
    .page-wrapper { padding-top: 100px; padding-bottom: 40px; }
    .card { box-shadow: 0 8px 30px rgba(0,0,0,0.08); }
}

/* utility to limit width on very large screens */
.responsive-card-wrapper {
    width: 100%;
    max-width: 720px;
    margin: 0 auto;
    padding: 0 12px;
}
</style>

<div class="page-wrapper">
<div class="container">
    <div class="row justify-content-center align-items-center full-height">
        <div class="col-12 col-sm-10 col-md-8 col-lg-6">
            <div class="responsive-card-wrapper">
                <div class="card">
                    <div class="card-header bg-primary text-white text-center py-3">
                        <h4 class="mb-0"><i class="bi bi-person-plus"></i> Create New User</h4>
                    </div>
                    <div class="card-body p-3 p-md-4">
                        <?php echo $msg; ?>

                        <form method="POST" action="">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Full Name</label>
                                <input type="text" name="name" class="form-control" placeholder="Enter user's name" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Email Address</label>
                                <input type="email" name="email" class="form-control" placeholder="Enter user email" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Password</label>
                                <div class="input-group">
                                    <input type="password" name="password" id="password" class="form-control" placeholder="Enter password" required>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="togglePassword()" aria-label="Toggle password visibility">
                                        <i class="bi bi-eye" id="toggleIcon"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-semibold">User Role</label>
                                <select name="role" class="form-select" required>
                                    <option value="">-- Select Role --</option>
                                    <option value="admin">Admin</option>
                                    <option value="superadmin">Super Admin</option>
                                    <option value="warden">Warden</option>
                                    <option value="staff">Staff</option>
                                    <option value="student">Student</option>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 py-2">
                                <i class="bi bi-check-circle"></i> Create User
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<script>
function togglePassword() {
    const input = document.getElementById('password');
    const icon = document.getElementById('toggleIcon');
    if (input.type === "password") {
        input.type = "text";
        icon.classList.replace("bi-eye", "bi-eye-slash");
    } else {
        input.type = "password";
        icon.classList.replace("bi-eye-slash", "bi-eye");
    }
}
</script>

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
<?php include 'includes/footer.php'; ?>