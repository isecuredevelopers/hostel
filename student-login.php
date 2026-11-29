<?php
// PHP SCRIPT START
session_start();
include 'includes/config.php';

$msg = "";

// 💡 IMPROVED ENHANCEMENT: Explicitly clear all non-student session variables 
// upon visiting the student login page to prevent role confusion/security issues.
if (isset($_SESSION['ADMIN_ID']) || isset($_SESSION['user_role'])) {
    // Unset Admin/Staff related keys
    unset($_SESSION['ADMIN_ID']);
    unset($_SESSION['ADMIN_ROLE']);
    unset($_SESSION['ADMIN_NAME']);
    unset($_SESSION['user_role']); 
    
    // Regenerate ID after clearing for stronger security
    session_regenerate_id(true); 
}


// ✅ Handle Login
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // 1. Input Sanitization 
    // Note: mysqli_real_escape_string is redundant here because we use prepared statements, 
    // but it's okay to leave if preferred for initial cleaning.
    $email = mysqli_real_escape_string($conn, trim($_POST['student_id']));
    $password = trim($_POST['password']);

    // 2. Query for student role only (Prepared statement)
    $sql = "SELECT id, name, password FROM users WHERE email=? AND role='student' LIMIT 1";
    $stmt = $conn->prepare($sql);

    // Safe error check for statement preparation
    if (!$stmt) {
        // Log the error in a production environment
        $msg = "Server Error: Could not prepare login statement.";
    } else {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close(); // Close statement immediately

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // 3. Secure Password Verification
            if (password_verify($password, $user['password'])) {
                
                // 4. Session Security: Prevent Session Hijacking
                session_regenerate_id(true);

                // 5. Role-Specific Session Keys
                // These MUST match the check in students-dashboard.php
                $_SESSION['STUDENT_ID']     = (int)$user['id']; // Cast ID to int for safety
                $_SESSION['STUDENT_NAME']   = $user['name'];
                $_SESSION['STUDENT_ROLE']   = 'student'; // CRITICAL: This role check is used by the dashboard
                
                // Clear any leftover generic keys
                unset($_SESSION['user_id']);
                
                header("Location: students-dashboard.php");
                exit();
            } else {
                $msg = "❌ Invalid Password!";
            }
        } else {
            $msg = "❌ Invalid Email or no student account found!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Student Login | Dnyanashree Girls Hostel</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
/* === CSS Styles === */
body {
    font-family: 'Poppins', sans-serif;
    margin:0; height:100vh;
    display:flex; justify-content:center; align-items:center;
    background: linear-gradient(-45deg, #ff758c, #ff7eb3, #6a11cb, #2575fc);
    background-size: 400% 400%;
    animation: gradientBG 12s ease infinite;
}
@keyframes gradientBG {0% {background-position:0% 50%;} 50% {background-position:100% 50%;} 100% {background-position:0% 50%;}}

.login-container {
    display:flex; width:90%; max-width:1000px; min-height:70vh;
    border-radius:20px; overflow:hidden;
    box-shadow:0 12px 50px rgba(0,0,0,0.25);
    background: rgba(255,255,255,0.05); backdrop-filter: blur(15px);
    animation: fadeIn 1s ease;
}
@keyframes fadeIn {from {opacity:0; transform: scale(0.95);} to {opacity:1; transform: scale(1);}}

/* Left panel */
.login-left {
    flex:1; background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
    color:white; display:flex; flex-direction:column;
    justify-content:center; align-items:center; text-align:center;
    padding: 40px 30px; position: relative; overflow:hidden;
}
.login-left::after {
    content:''; position:absolute; width:300%; height:300%;
    background: rgba(255,255,255,0.05); border-radius:50%;
    top:-50%; left:-50%; animation: rotateCircle 25s linear infinite;
}
@keyframes rotateCircle {0% {transform: rotate(0deg);} 100% {transform: rotate(360deg);}}
.login-left img.logo {
    width:200px; height:200px; border-radius:50%; background:white;
    padding:10px; margin-bottom:20px; box-shadow:0 6px 25px rgba(0,0,0,0.3);
    animation:bounceIn 1.2s ease;
}
@keyframes bounceIn {0% {transform: scale(0.5); opacity:0;} 60% {transform: scale(1.1); opacity:1;} 100% {transform: scale(1);}}

/* Right panel */
.login-left h1 { font-size:26px; font-weight:700; margin-bottom:15px; text-shadow:0 2px 6px rgba(0,0,0,0.3);}
.login-left p { font-size:15px; max-width:350px; opacity:0.9; }

.login-right {
    flex:1; display:flex; justify-content:center; align-items:center;
    padding:40px 30px; background: rgba(255,255,255,0.1); backdrop-filter: blur(20px);
}
.login-card {
    width:100%; max-width:400px; background: rgba(255,255,255,0.95);
    border-radius:16px; padding:35px 25px; box-shadow:0 8px 30px rgba(0,0,0,0.15);
    animation: slideUp 0.8s ease;
}
@keyframes slideUp {from {transform: translateY(30px); opacity:0;} to {transform: translateY(0); opacity:1;}}
.login-card h3 {text-align:center; margin-bottom:25px; font-weight:600; color:#333;}
.form-control {border-radius:10px; transition:0.3s;}
.form-control:focus {border-color:#6a11cb; box-shadow:0 0 10px rgba(106,17,203,0.3); outline:none;}

.password-wrapper { position: relative; }
.password-wrapper input { padding-right: 45px; }
.password-wrapper .toggle-password {
    position:absolute; top:50%; right:12px; transform:translateY(-50%);
    cursor:pointer; color:#888; font-size:1.2rem; z-index:2;
}
.password-wrapper .toggle-password:hover {color:#6a11cb;}

.btn-login {
    width:100%; background: linear-gradient(90deg, #ff758c, #ff7eb3);
    border:none; color:white; font-weight:600; padding:12px;
    border-radius:10px; transition: all 0.3s ease;
}
.btn-login:hover {
    transform: translateY(-3px);
    box-shadow:0 6px 20px rgba(255,118,168,0.5);
}
.alert { font-size:14px; padding:6px 10px; text-align:center; }

@media(max-width:768px){
    .login-container {flex-direction:column;}
    .login-left, .login-right {flex: unset; width:100%;}
    .login-left {padding:30px 20px;}
    .login-right {padding:30px 20px; margin-top:-20px;}
}
</style>
</head>
<body>

<div class="login-container">
    <div class="login-left">
        <img src="assets/img/logo.png" alt="Hostel Logo" class="logo">
        <h1>Dnyanashree Girls Hostel</h1>
        <p>Welcome! Login to access your student dashboard, fees, room info, and complaints portal.</p>
    </div>

    <div class="login-right">
        <div class="login-card">
            <h3><i class="bi bi-person-circle"></i> Student Login</h3>

            <?php if ($msg != ""): ?>
                <div class="alert alert-danger"><?php echo $msg; ?></div>
            <?php endif; ?>

            <form method="POST" action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>">
                <div class="mb-3">
                    <label for="student_id" class="form-label">Email</label>
                    <input type="email" class="form-control" id="student_id" name="student_id" required>
                </div>

                <div class="mb-3 password-wrapper">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" required>
                    <span class="toggle-password"><i class="bi bi-eye-slash"></i></span>
                </div>

                <button type="submit" class="btn btn-login">Login</button>
            </form>
            
            <div class="text-center mt-3"><small>Are you a Staff member? <a href="staff-login.php">Login Here</a></small></div>
        </div>
    </div>
</div>

<script>
// Toggle password visibility
const togglePassword = document.querySelector('.toggle-password i');
const passwordField = document.querySelector('#password');
togglePassword.addEventListener('click', () => {
    const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
    passwordField.setAttribute('type', type);
    
    // Toggle the eye icon classes
    togglePassword.classList.toggle('bi-eye');
    togglePassword.classList.toggle('bi-eye-slash');
});
</script>
</body>
</html>