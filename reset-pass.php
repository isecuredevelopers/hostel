<?php
session_start();
include 'includes/config.php';

$page_title = "Reset Password | Dnyanashree Girls Hostel";
$msg = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST['email']);
    $new_pass = trim($_POST['new_password']);
    $confirm_pass = trim($_POST['confirm_password']);

    if ($email && $new_pass && $confirm_pass) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email=?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($res && $res->num_rows > 0) {
            if ($new_pass === $confirm_pass) {
                $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
                $update = $conn->prepare("UPDATE users SET password=? WHERE email=?");
                $update->bind_param("ss", $hashed, $email);
                if ($update->execute()) {
                    $msg = "<div class='alert alert-success text-center'>✅ Password reset successfully!</div>";
                } else {
                    $msg = "<div class='alert alert-danger text-center'>❌ Failed to update password.</div>";
                }
            } else {
                $msg = "<div class='alert alert-warning text-center'>⚠️ Passwords do not match!</div>";
            }
        } else {
            $msg = "<div class='alert alert-danger text-center'>❌ Email not found!</div>";
        }
    } else {
        $msg = "<div class='alert alert-warning text-center'>⚠️ Please fill all fields.</div>";
    }
}

// include 'includes/header.php';    <-- removed, replaced by standalone HTML wrapper
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
    /* Responsive layout with mobile-friendly vh handling */
    :root { --vh: 1vh; }

    html, body {
        margin: 0;
        padding: 0;
        font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial;
        background: linear-gradient(135deg, #e3f2fd, #f8f9fa);
        color: #222;
        -webkit-font-smoothing:antialiased;
        -moz-osx-font-smoothing:grayscale;
    }

    /* Use dynamic vh to prevent mobile chrome address-bar issues */
    body {
        min-height: calc(var(--vh, 1vh) * 100);
        display: flex;
        flex-direction: column;
    }

    /* Main area centers content but allows breathing room on small screens */
    .main-content {
        flex: 1;
        display: flex;
        justify-content: center;
        align-items: center;
        padding: 24px;
    }

    /* Card sizing and appearance */
    .card {
        width: 100%;
        max-width: 520px;
        margin: 0 auto;
        border-radius: 1rem;
        box-shadow: 0 6px 30px rgba(0,0,0,0.08);
        background: #fff;
        overflow: hidden;
    }

    /* Header */
    .card-header {
        border-radius: 1rem 1rem 0 0;
        background: linear-gradient(90deg, #0d6efd, #3a8dde);
        color: #fff;
    }

    /* Inputs and controls */
    .card-body {
        padding: 20px;
    }

    .form-control {
        border-radius: 0.6rem;
        padding: 12px;
        font-size: 1rem;
        box-shadow: none;
    }

    .input-group .btn {
        border-radius: 0.5rem;
        padding: 8px 10px;
    }

    /* Primary button */
    .btn-primary {
        background: linear-gradient(90deg,#0d6efd,#3a8dde);
        border: none;
        border-radius: 0.6rem;
        font-size: 1.05rem;
        padding: 12px;
        font-weight: 500;
        transition: transform .18s ease, box-shadow .18s ease;
    }
    .btn-primary:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 20px rgba(13,110,253,0.18);
    }

    /* Footer styling preserved but responsive */
    footer {
        background: #0d6efd;
        color: #fff;
        text-align: center;
        padding: 10px 0;
        flex-shrink: 0;
    }

    /* Smaller devices adjustments */
    @media (max-width: 576px) {
        .main-content { padding: 16px; }
        .card { border-radius: 0.75rem; box-shadow: 0 6px 18px rgba(0,0,0,0.06); }
        .card-body { padding: 16px; }
        .form-label { font-size: 0.95rem; }
        .form-control { padding: 10px; font-size: 0.95rem; }
        .btn-primary { font-size: 1rem; padding: 11px; }
        .card-header h4 { font-size: 1.05rem; }
        .input-group .btn { padding: 8px; min-width: 44px; }
    }

    /* Medium screens */
    @media (min-width: 577px) and (max-width: 992px) {
        .card { max-width: 480px; }
        .card-body { padding: 18px; }
    }

    /* Larger screens */
    @media (min-width: 993px) {
        .card { max-width: 520px; }
    }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="card">
            <div class="card-header text-center py-3">
                <h4 class="mb-0"><i class="bi bi-shield-lock"></i> Reset Password</h4>
            </div>
            <div class="card-body p-4">
                <?php echo $msg; ?>
                <form method="POST" action="">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">User Email</label>
                        <input type="email" name="email" class="form-control" placeholder="Enter your email" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">New Password</label>
                        <div class="input-group">
                            <input type="password" name="new_password" id="new_password" class="form-control" placeholder="Enter new password" required>
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('new_password','icon1')">
                                <i class="bi bi-eye" id="icon1"></i>
                            </button>
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" name="confirm_password" id="confirm_password" class="form-control" placeholder="Re-enter new password" required>
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('confirm_password','icon2')">
                                <i class="bi bi-eye" id="icon2"></i>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check-circle"></i> Reset Password</button>
                </form>
            </div>
        </div>
    </div>

    <script>
    /* Set CSS variable --vh for mobile viewport height issues, and keep it updated */
    (function(){
        function setVh(){
            document.documentElement.style.setProperty('--vh', (window.innerHeight * 0.01) + 'px');
        }
        setVh();
        window.addEventListener('resize', setVh);
    })();

    /* Toggle password visibility (preserves previous behavior) */
    function togglePassword(id, iconId){
        const input = document.getElementById(id);
        const icon = document.getElementById(iconId);
        if(!input || !icon) return;
        if(input.type === "password"){
            input.type = "text";
            icon.classList.replace("bi-eye","bi-eye-slash");
        } else {
            input.type = "password";
            icon.classList.replace("bi-eye-slash","bi-eye");
        }
    }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
