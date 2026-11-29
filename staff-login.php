<?php
session_start();

// Ensure all unnecessary session data is cleared upon visiting login page.
if (isset($_SESSION['ADMIN_ID']) || isset($_SESSION['STUDENT_ID'])) {
    session_unset();
    session_destroy();
    session_start(); // Start a fresh session
    session_regenerate_id(true); 
}

include 'includes/config.php';

$msg = "";

// ✅ Handle Login
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // 1. Input Sanitization
    $userid = trim($_POST['userid']); // This is the user's email
    $password = trim($_POST['password']);
    $role = strtolower(trim($_POST['role'])); // lowercase for DB enum match

    // 🛑 REMOVED: Student role check and redirect logic (was here)
    
    // 2. Prepared Statement for Security
    // Query only for non-student roles (admin, warden, staff, superadmin)
    $sql = "SELECT id, name, email, password, role FROM users WHERE email=? AND role=?";
    $stmt = $conn->prepare($sql);
    
    // Check for prepare error
    if (!$stmt) {
        $msg = "❌ Database Error: Failed to prepare statement."; 
    } else {
        $stmt->bind_param("ss", $userid, $role);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close(); 

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // 3. Secure Password Verification
            if (password_verify($password, $user['password'])) {
                
                // 4. Session Security: Prevent Session Hijacking
                session_regenerate_id(true);

                // 5. SESSION CONSISTENCY FIXES:
                // Set the essential keys that protected pages expect.
                $_SESSION['user_id'] = $user['id'];           
                $_SESSION['user_role'] = $user['role'];       
                
                // Set dedicated Admin/Staff variables
                $_SESSION['ADMIN_ID'] = $user['id'];
                $_SESSION['ADMIN_ROLE'] = $user['role']; 
                $_SESSION['ADMIN_NAME'] = $user['name']; 
                
                // Clear any leftover student session data just in case
                unset($_SESSION['STUDENT_ID']);
                unset($_SESSION['STUDENT_ROLE']);
                unset($_SESSION['STUDENT_NAME']);

                // 6. Role-based redirect
                switch ($user['role']) {
                    case 'admin':
                    case 'superadmin':
                        header("Location: admin-dashboard.php");
                        exit();
                    case 'warden':
                        header("Location: admin-dashboard.php");
                        exit();
                    case 'staff':
                        header("Location: admin-dashboard.php");
                        exit();
                    default:
                        // Fallback for an authenticated but unexpected role
                        session_unset();
                        session_destroy();
                        header("Location: staff-login.php?msg=" . urlencode("Unauthorized role access!"));
                        exit();
                }
            } else {
                $msg = "❌ Invalid Password!";
            }
        } else {
            $msg = "❌ Invalid User ID or Role!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Staff Login | Dnyanashree Girls Hostel & Academics</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
/* === CSS Styles === */
body{font-family:'Poppins',sans-serif;height:100vh;display:flex;align-items:center;justify-content:center;background:linear-gradient(-45deg,#c24c7a,#f7b267,#f0a6ca,#8ec5fc);background-size:400% 400%;animation:gradientBG 12s ease infinite;}
@keyframes gradientBG{0%{background-position:0% 50%;}50%{background-position:100% 50%;}100%{background-position:0% 50%;}}
.login-container{display:flex;width:90%;max-width:1000px;min-height:70vh;border-radius:20px;overflow:hidden;box-shadow:0 12px 50px rgba(0,0,0,0.25);background: rgba(255,255,255,0.05);backdrop-filter: blur(15px);}
.login-left{flex:1;background: linear-gradient(135deg,#c24c7a 0%,#f7b267 100%);display:flex;flex-direction:column;justify-content:center;align-items:center;color:white;padding:40px 30px;text-align:center;}
.login-left img.logo{width:200px;height:200px;border-radius:50%;background:white;padding:10px;margin-bottom:20px;box-shadow:0 6px 25px rgba(0,0,0,0.3);}
.login-left h1{font-size:26px;font-weight:700;margin-bottom:15px;text-shadow:0 2px 6px rgba(0,0,0,0.3);}
.login-left p{font-size:15px;max-width:350px;opacity:0.9;}
.login-right{flex:1;display:flex;justify-content:center;align-items:center;padding:40px 30px;background: rgba(255,255,255,0.1);backdrop-filter: blur(20px);}
.login-card{width:100%;max-width:400px;background: rgba(255,255,255,0.95);border-radius:16px;padding:35px 25px;box-shadow:0 8px 30px rgba(0,0,0,0.15);}
.login-card h3{text-align:center;margin-bottom:25px;font-weight:600;color:#333;}
.form-control,.form-select{border-radius:10px;transition:0.3s;}
.form-control:focus,.form-select:focus{border-color:#c24c7a;box-shadow:0 0 10px rgba(194,76,122,0.3);outline:none;}
.btn-login{width:100%;background:linear-gradient(90deg,#ff758c,#ff7eb3);border:none;color:white;font-weight:600;padding:12px;border-radius:10px;}
.btn-login:hover{transform: translateY(-3px);box-shadow:0 6px 20px rgba(255,118,168,0.5);}
.forgot-link{text-align:right;font-size:14px;margin-top:5px;}
.forgot-link a{color:#c24c7a;text-decoration:none;}
.forgot-link a:hover{text-decoration:underline;}
.toggle-password{position:absolute;top:50%;right:12px;transform:translateY(-50%);cursor:pointer;color:#888;}
.toggle-password:hover{color:#c24c7a;}
.alert{font-size:14px;padding:6px 10px;text-align:center;}
@media(max-width:768px){.login-container{flex-direction:column;}.login-left,.login-right{flex:unset;width:100%;}.login-left{padding:30px 20px;}.login-right{padding:30px 20px;margin-top:-20px;}}
</style>
</head>
<body>

<div class="login-container">
    <div class="login-left">
        <img src="assets/img/logo.png" alt="Hostel Logo" class="logo">
        <h1>Dnyanashree Girls Hostel & Academics</h1>
        <p>Welcome to the official staff login portal. Manage students, rooms, fees, and complaints efficiently.</p>
    </div>

    <div class="login-right">
        <div class="login-card">
            <h3>Staff Login</h3>
            <?php 
            $display_msg = isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : $msg;
            if($display_msg!=""): ?>
            <div class="alert alert-danger text-center py-2"><?php echo $display_msg; ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3 position-relative">
                    <label for="userid" class="form-label">User ID (Email)</label>
                    <input type="text" class="form-control" id="userid" name="userid" required>
                </div>
                <div class="mb-3 position-relative">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" required>
                    <i class="bi bi-eye-slash toggle-password" id="togglePassword"></i>
                    <div class="forgot-link"><a href="reset-pass.php">Forgot Password?</a></div>
                </div>
                <div class="mb-3 position-relative">
                    <label for="role" class="form-label">Role</label>
                    <select class="form-select" id="role" name="role" required>
                        <option value="">-- Select Role --</option>
                        <option value="admin">Admin</option>
                        <option value="warden">Warden</option>
                        <option value="staff">Staff</option>
                        <option value="superadmin">Super Admin</option>
                        </select>
                </div>
                <button type="submit" class="btn btn-login">Login</button>
            </form>
            </div>
    </div>
</div>

<script>
// Toggle password visibility functionality
const togglePassword = document.querySelector('#togglePassword');
const passwordField = document.querySelector('#password');
togglePassword.addEventListener('click', ()=>{
    const type = passwordField.getAttribute('type')==='password'?'text':'password';
    passwordField.setAttribute('type',type);
    togglePassword.classList.toggle('bi-eye');
    togglePassword.classList.toggle('bi-eye-slash');
});
</script>

</body>
</html>