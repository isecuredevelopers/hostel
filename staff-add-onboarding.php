<?php
session_start();
include 'includes/config.php';

// 🔒 Security Check
$allowed_roles = ['admin', 'superadmin'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Add New Staff (Onboarding) | Dnyanashree Girls Hostel";
include 'includes/header.php';

$success_message = $error_message = "";

// 📝 Handle Form Submission
if (isset($_POST['submit_onboarding'])) {
    $name         = trim($_POST['staff_name']);
    $mobile       = trim($_POST['staff_contact']);
    $address      = trim($_POST['staff_address']);
    $designation  = trim($_POST['staff_role']);
    $joining_date = $_POST['joining_date'];
    $basic_salary = floatval($_POST['basic_salary']);
    $username     = trim($_POST['login_username']);
    $password     = trim($_POST['login_password']);

    if ($name === "" || $mobile === "" || $designation === "" || $joining_date === "" || $basic_salary <= 0) {
        $error_message = "Please fill all required fields correctly.";
    } else {
        // Generate Staff Code
        $code_prefix = "STF";
        $result = $conn->query("SELECT staff_code FROM hostel_staff ORDER BY id DESC LIMIT 1");
        $last_code = ($result && $row = $result->fetch_assoc()) ? intval(substr($row['staff_code'], 3)) : 0;
        $new_code = $code_prefix . str_pad($last_code + 1, 3, '0', STR_PAD_LEFT);

        $sql = "INSERT INTO hostel_staff 
                (staff_code, name, mobile, address, designation, joining_date, basic_salary, status, is_login_allowed, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', ?, ?, NOW())";

        try {
            $stmt = $conn->prepare($sql);
            $is_login_allowed = 1;
            $created_by = $_SESSION['ADMIN_ID'] ?? 'system';

            $stmt->bind_param("ssssssdis", 
                $new_code, $name, $mobile, $address, $designation, $joining_date,
                $basic_salary, $is_login_allowed, $created_by
            );

            if ($stmt->execute()) {
                $staff_id = $stmt->insert_id;

                // Optional login creation
                if (!empty($username) && !empty($password)) {
                    $hashed_password = password_hash($password, PASSWORD_BCRYPT);
                    $stmt_login = $conn->prepare("
                        INSERT INTO staff_login (staff_id, username, password_hash, created_at) 
                        VALUES (?, ?, ?, NOW())
                    ");
                    $stmt_login->bind_param("iss", $staff_id, $username, $hashed_password);
                    $stmt_login->execute();
                    $stmt_login->close();
                }

                $success_message = "🎉 Staff onboarding completed successfully! <br>New Staff Code: <strong>{$new_code}</strong>";
            } else {
                $error_message = "Error adding staff record. Please try again.";
            }

            $stmt->close();
        } catch (Exception $e) {
            $error_message = "Database error: " . $e->getMessage();
        }
    }
}
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <!-- Welcome Card -->
            <div class="welcome-card">
                <h2>Add New Staff (Onboarding) <i class="bi bi-person-plus-fill"></i></h2>
                <p>Fill all staff details carefully. Fields marked required must be filled.</p>
            </div>

            <!-- Success/Error Alerts -->
            <?php if ($success_message): ?>
                <div class="alert alert-success"><?php echo $success_message; ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-danger"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <!-- Form Card -->
            <div class="card shadow-sm p-4 mt-3">
                <form method="POST">

                    <!-- 1. Personal & Contact Details -->
                    <h4>1. Personal & Contact Details</h4>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="staff_name" required
                                   value="<?= htmlspecialchars($_POST['staff_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Number <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="staff_contact" pattern="\d{10}" maxlength="10" required
                                   value="<?= htmlspecialchars($_POST['staff_contact'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Residential Address <span class="text-danger">*</span></label>
                            <textarea class="form-control" name="staff_address" rows="2" required><?= htmlspecialchars($_POST['staff_address'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <hr>

                    <!-- 2. Hostel Role & Employment -->
                    <h4>2. Hostel Role & Employment</h4>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label">Role / Designation <span class="text-danger">*</span></label>
                            <select class="form-select" name="staff_role" required>
                                <option value="">Select Role</option>
                                <?php
                                $roles = ['Warden', 'Cook', 'Cleaner', 'Security Guard'];
                                foreach ($roles as $role) {
                                    $sel = (($_POST['staff_role'] ?? '') === $role) ? 'selected' : '';
                                    echo "<option value='$role' $sel>$role</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Joining Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" name="joining_date" required
                                   value="<?= htmlspecialchars($_POST['joining_date'] ?? date('Y-m-d')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Basic Monthly Salary (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control" name="basic_salary" required
                                   value="<?= htmlspecialchars($_POST['basic_salary'] ?? '') ?>">
                        </div>
                    </div>

                    <hr>

                    <!-- 3. System Access -->
                    <h4>3. System Access (Login)</h4>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" name="login_username" value="<?= htmlspecialchars($_POST['login_username'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Temporary Password</label>
                            <input type="password" class="form-control" name="login_password">
                        </div>
                    </div>

                    <!-- Form Buttons -->
                    <div class="d-grid d-md-block">
                        <button type="submit" name="submit_onboarding" class="btn btn-success btn-lg me-2 mb-2 mb-md-0">
                            <i class="bi bi-save"></i> Complete Onboarding
                        </button>
                        <a href="staff-list-profiles.php" class="btn btn-secondary btn-lg">Cancel</a>
                    </div>

                </form>
            </div>

        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<?php include 'includes/footer.php'; ?>
