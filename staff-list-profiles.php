<?php
session_start();
include 'includes/config.php';

// 🔒 Security Check
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Staff Profiles | Dnyanashree Girls Hostel";
include 'includes/header.php';

// Fetch all staff records
$staff_query = $conn->query("SELECT * FROM hostel_staff ORDER BY id DESC");
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <!-- Welcome Card -->
            <div class="welcome-card">
                <h2>Staff Profiles <i class="bi bi-person-lines-fill"></i></h2>
                <p>View and manage all hostel staff profiles. Edit or delete records as necessary.</p>
            </div>

            <div class="card shadow-sm mt-3 p-4">

                <!-- Action Button -->
                <div class="mb-3 d-flex justify-content-end">
                    <a href="staff-add-onboarding.php" class="btn btn-primary btn-lg">
                        <i class="bi bi-person-plus-fill"></i> Add New Staff
                    </a>
                </div>

                <!-- Staff Table -->
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Staff Code</th>
                                <th>Name</th>
                                <th>Designation</th>
                                <th>Mobile</th>
                                <th>Joining Date</th>
                                <th>Basic Salary (₹)</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($staff_query && $staff_query->num_rows > 0): ?>
                                <?php $count = 1; ?>
                                <?php while ($row = $staff_query->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= $count++ ?></td>
                                        <td><?= htmlspecialchars($row['staff_code']) ?></td>
                                        <td><?= htmlspecialchars($row['name']) ?></td>
                                        <td><?= htmlspecialchars($row['designation']) ?></td>
                                        <td><?= htmlspecialchars($row['mobile']) ?></td>
                                        <td><?= date('d-M-Y', strtotime($row['joining_date'])) ?></td>
                                        <td>₹ <?= number_format($row['basic_salary'], 2) ?></td>
                                        <td>
                                            <?php if($row['status'] === 'Active'): ?>
                                                <span class="badge bg-success">Active</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="staff-edit.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-warning me-1 mb-1">
                                                <i class="bi bi-pencil-square"></i> Edit
                                            </a>
                                            <a href="staff-delete.php?id=<?= $row['id'] ?>" 
                                               class="btn btn-sm btn-danger mb-1" 
                                               onclick="return confirm('Are you sure you want to delete this staff?');">
                                                <i class="bi bi-trash-fill"></i> Delete
                                            </a>
                                            <a href="staff-view.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-info mb-1">
                                                <i class="bi bi-eye-fill"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center">No staff records found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<?php include 'includes/footer.php'; ?>
