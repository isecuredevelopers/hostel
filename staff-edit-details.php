<?php
// ... (PHP/Security/Fetch/Update Logic remains the same as before) ...
$page_title = "Edit Staff Details | Dnyanashree Girls Hostel";
include 'includes/header.php';
include 'includes/config.php';
// ... (Fetch current data and handle POST logic remains the same) ...
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">
            <h2 class="mb-4">Edit Staff Details: <?php echo htmlspecialchars($staff['name']); ?> <i class="bi bi-pencil"></i></h2>
            
            <?php if ($success_message): ?><div class="alert alert-success"><?php echo $success_message; ?></div><?php endif; ?>
            <?php if ($error_message): ?><div class="alert alert-danger"><?php echo $error_message; ?></div><?php endif; ?>

            <form method="POST" action="staff-edit-details.php?id=<?php echo $staff_id; ?>">
                <div class="card shadow-sm p-4 mb-4">
                    
                    <h4>Personal & Contact Information</h4>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="staff_name" class="form-label">Full Name</label>
                            <input type="text" class="form-control" id="staff_name" name="staff_name" value="<?php echo htmlspecialchars($staff['name']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="staff_mobile" class="form-label">Contact Number</label>
                            <input type="text" class="form-control" id="staff_mobile" name="staff_mobile" value="<?php echo htmlspecialchars($staff['mobile']); ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="staff_address" class="form-label">Residential Address</label>
                        <textarea class="form-control" id="staff_address" name="staff_address" rows="2" required><?php echo htmlspecialchars($staff['address']); ?></textarea>
                    </div>

                    <hr>

                    <h4>Employment & Operational Details</h4>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="staff_designation" class="form-label">Designation</label>
                            <select class="form-select" id="staff_designation" name="designation" required>
                                <option value="Warden" <?php if ($staff['designation'] == 'Warden') echo 'selected'; ?>>Warden</option>
                                <option value="Cook" <?php if ($staff['designation'] == 'Cook') echo 'selected'; ?>>Cook</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="basic_salary" class="form-label">Basic Monthly Salary (₹)</label>
                            <input type="number" step="0.01" class="form-control" id="basic_salary" name="basic_salary" value="<?php echo $staff['basic_salary']; ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="staff_status" class="form-label">Employment Status</label>
                            <select class="form-select" id="staff_status" name="status" required>
                                <option value="Active" <?php if ($staff['status'] == 'Active') echo 'selected'; ?>>Active</option>
                                <option value="Inactive" <?php if ($staff['status'] == 'Inactive') echo 'selected'; ?>>Inactive</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="duty_shift" class="form-label">Duty Shift</label>
                            <select class="form-select" id="duty_shift" name="duty_shift" required>
                                <option value="Day" <?php if ($staff['duty_shift'] == 'Day') echo 'selected'; ?>>Day (8am-5pm)</option>
                                <option value="Night" <?php if ($staff['duty_shift'] == 'Night') echo 'selected'; ?>>Night (5pm-2am)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="assigned_block" class="form-label">Assigned Block/Area</label>
                            <input type="text" class="form-control" id="assigned_block" name="assigned_block" value="<?php echo htmlspecialchars($staff['assigned_block']); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="login_allowed" class="form-label">System Login Allowed</label>
                            <select class="form-select" id="login_allowed" name="is_login_allowed" required>
                                <option value="1" <?php if ($staff['is_login_allowed'] == 1) echo 'selected'; ?>>Yes</option>
                                <option value="0" <?php if ($staff['is_login_allowed'] == 0) echo 'selected'; ?>>No (Lock Access)</option>
                            </select>
                        </div>
                    </div>

                    <div class="d-grid d-md-block"> <button type="submit" name="update_staff" class="btn btn-success btn-lg me-md-3 mb-2 mb-md-0"><i class="bi bi-save"></i> Save Changes</button>
                        <a href="staff-view.php?id=<?php echo $staff_id; ?>" class="btn btn-secondary btn-lg">Cancel</a>
                    </div>
                </div>
            </form>

        </main>
    </div>
</div>

<?php include 'includes/footer.php'; ?>