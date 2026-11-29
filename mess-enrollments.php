<?php
session_start();
include 'includes/config.php';

// ✅ Access Control: Allow admin, superadmin, and warden roles
$allowed_roles = ['admin', 'superadmin', 'warden'];

if (
    !isset($_SESSION['ADMIN_ID']) ||
    !isset($_SESSION['ADMIN_ROLE']) ||
    !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)
) {
    header("Location: staff-login.php");
    exit();
}

$msg = "";
$errors = [];

// --------------------------------------------------------------------------
// Handle Add Mess (🛡️ Using Prepared Statements)
// --------------------------------------------------------------------------
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_mess'])){
    // Sanitize and validate inputs
    $name = filter_input(INPUT_POST, 'mess_name', FILTER_SANITIZE_STRING);
    $owner = filter_input(INPUT_POST, 'owner_name', FILTER_SANITIZE_STRING);
    $staff = filter_input(INPUT_POST, 'staff_name', FILTER_SANITIZE_STRING);
    $monthly = filter_input(INPUT_POST, 'monthly_cost', FILTER_VALIDATE_FLOAT);
    $discount = filter_input(INPUT_POST, 'discount', FILTER_VALIDATE_FLOAT);
    
    // Simple validation
    if (empty($name) || empty($owner) || empty($staff) || $monthly === false || $discount === false) {
        $errors[] = "Invalid or missing input data.";
    } else {
        $final = $monthly - $discount;
        
        $stmt = $conn->prepare("INSERT INTO mess_list (mess_name, owner_name, staff_name, monthly_cost, discount, final_cost, status)
                             VALUES (?, ?, ?, ?, ?, ?, 'active')");
                             
        // Types: s (string), s (string), s (string), d (double), d (double), d (double)
        $stmt->bind_param("sssiid", $name, $owner, $staff, $monthly, $discount, $final); 

        if($stmt->execute()) {
            $msg = "✅ Mess added successfully!";
        } else {
            $errors[] = "Failed to add Mess: " . $stmt->error;
        }
        $stmt->close();
    }
}

// --------------------------------------------------------------------------
// Handle Deactivate (Leave) (🛡️ Using Prepared Statements)
// --------------------------------------------------------------------------
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['leave_mess'])){
    $id = filter_input(INPUT_POST, 'mess_id', FILTER_VALIDATE_INT);
    $reason = filter_input(INPUT_POST, 'reason', FILTER_SANITIZE_STRING);

    if($id > 0 && !empty($reason)){
        $stmt = $conn->prepare("UPDATE mess_list SET status='inactive', leave_reason=? WHERE id=?");
        $stmt->bind_param("si", $reason, $id);
        
        if($stmt->execute()) {
            $msg = "❌ Mess marked as inactive: " . htmlspecialchars($reason);
        } else {
            $errors[] = "Failed to deactivate Mess: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $errors[] = "Invalid Mess ID or missing reason for deactivation.";
    }
}

// --------------------------------------------------------------------------
// Fetch All
// --------------------------------------------------------------------------
$messes = $conn->query("SELECT * FROM mess_list ORDER BY id DESC");


$page_title = "Mess Management | Dnyanashree Girls Hostel";
include 'includes/header.php'; // Assuming this includes the opening tags and admin sidebar
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
/* Adjust main-content margin if your header includes a sidebar */
.main-content {
    padding: 20px;
    margin-left: 250px; /* Adjust based on your actual sidebar width */
    min-height: 100vh;
}
@media (max-width: 991px) {
    .main-content { margin-left: 0; }
}
.page-title {
    margin-top: 20px;
    margin-bottom: 10px;
    font-weight: 700;
    color: #0d6efd; /* Primary color */
}
.card {
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
}
.mess-status.active { color: #28a745; font-weight: bold; }
.mess-status.inactive { color: #dc3545; font-weight: bold; }
</style>

<div class="container-fluid">
    <div class="main-content">
        <h2 class="page-title"><i class="bi bi-person-lines-fill me-2"></i> Mess Management</h2>
        <p class="text-muted">Manage all mess facilities, add new mess, or deactivate old ones.</p>

        <?php if(!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach($errors as $err) echo "<li>" . htmlspecialchars($err) . "</li>"; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if($msg): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= htmlspecialchars($msg) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="card mb-4 p-4">
            <h5 class="card-title text-success"><i class="bi bi-plus-circle"></i> Add New Mess Service</h5>
            <form method="post" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Mess Name <span class="text-danger">*</span></label>
                    <input type="text" name="mess_name" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Owner Name <span class="text-danger">*</span></label>
                    <input type="text" name="owner_name" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Staff/Manager Name <span class="text-danger">*</span></label>
                    <input type="text" name="staff_name" class="form-control" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Monthly Cost (₹) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" name="monthly_cost" id="monthly_cost" class="form-control" value="0.00" min="0" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Discount (₹)</label>
                    <input type="number" step="0.01" name="discount" id="discount" class="form-control" value="0.00" min="0">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Final Cost (₹)</label>
                    <input type="number" step="0.01" id="final_cost" class="form-control bg-light" readonly value="0.00">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" name="add_mess" class="btn btn-success w-100">
                        <i class="bi bi-check-circle"></i> Submit Mess Details
                    </button>
                </div>
            </form>
        </div>

        <div class="card p-4">
            <h5 class="card-title text-primary"><i class="bi bi-list-columns-reverse"></i> Current Mess List (<?= $messes->num_rows ?>)</h5>
            <div class="table-responsive mt-3">
                <table class="table table-bordered table-striped align-middle table-hover" id="messTable">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Mess Name</th>
                            <th>Owner</th>
                            <th>Staff</th>
                            <th>Monthly Cost</th>
                            <th>Discount</th>
                            <th>Final Cost</th>
                            <th>Status</th>
                            <th>Reason (if left)</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($m = $messes->fetch_assoc()): ?>
                            <tr>
                                <td><?= $m['id'] ?></td>
                                <td><?= htmlspecialchars($m['mess_name']) ?></td>
                                <td><?= htmlspecialchars($m['owner_name']) ?></td>
                                <td><?= htmlspecialchars($m['staff_name']) ?></td>
                                <td>₹<?= number_format($m['monthly_cost'],2) ?></td>
                                <td>₹<?= number_format($m['discount'],2) ?></td>
                                <td><strong>₹<?= number_format($m['final_cost'],2) ?></strong></td>
                                <td class="mess-status <?= $m['status'] ?>"><?= ucfirst($m['status']) ?></td>
                                <td><?= htmlspecialchars($m['leave_reason'] ?? '-') ?></td>
                                <td style="min-width: 250px;">
                                    <?php if($m['status'] == 'active'): ?>
                                        <form method="post" class="d-flex" onsubmit="return confirm('WARNING: Deactivating this mess will prevent new allocations. Are you sure you want to proceed?');">
                                            <input type="hidden" name="mess_id" value="<?= $m['id'] ?>">
                                            <input type="text" name="reason" class="form-control form-control-sm me-2" placeholder="Reason for Deactivation" required>
                                            <button type="submit" name="leave_mess" class="btn btn-sm btn-danger flex-shrink-0">
                                                <i class="bi bi-x-circle"></i> Deactivate
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">Inactive Mess</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const monthlyCostInput = document.getElementById('monthly_cost');
    const discountInput = document.getElementById('discount');
    const finalCostInput = document.getElementById('final_cost');

    const calculateFinalCost = () => {
        const m = parseFloat(monthlyCostInput.value) || 0;
        const d = parseFloat(discountInput.value) || 0;
        let final = m - d;
        if (final < 0) final = 0; // Prevent negative final cost
        finalCostInput.value = final.toFixed(2);
    };

    monthlyCostInput.addEventListener('input', calculateFinalCost);
    discountInput.addEventListener('input', calculateFinalCost);
    
    // Initial calculation on page load
    calculateFinalCost();
});
</script>

<?php 
// Close database results
if (isset($messes) && is_object($messes)) $messes->free(); 
include 'includes/footer.php'; 
?>