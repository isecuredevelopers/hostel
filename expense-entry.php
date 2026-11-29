<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include 'includes/config.php'; // Assuming this provides $conn object

// Define the upload directory (CRITICAL: Must be correct path and writable)
$upload_dir = __DIR__ . '/uploads/receipts/';
if (!is_dir($upload_dir)) {
    if (!mkdir($upload_dir, 0777, true) && !is_dir($upload_dir)) {
        error_log("Failed to create expense receipt directory: " . $upload_dir);
    }
}

// 🔐 Security: Check login and role
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$allowed_roles = ['admin', 'superadmin', 'warden', 'staff'];
$user_role = strtolower($_SESSION['ADMIN_ROLE']);

if (!in_array($user_role, $allowed_roles)) {
    header("Location: admin-dashboard.php");
    exit();
}

$page_title = "Expense Entry & Report | Dnyanashree Girls Hostel";
include 'includes/header.php'; // Ensure Bootstrap is linked here

// --- EXPENSE ENTRY LOGIC (Same as before) ---
$entry_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_expense'])) {
    // Input Sanitization and Validation
    $amount = filter_var($_POST['amount'], FILTER_VALIDATE_FLOAT);
    $category = trim($_POST['category']);
    $description = trim($_POST['description']);
    $payment_method = trim($_POST['payment_method']);
    $transaction_reference = trim($_POST['transaction_reference']);
    $admin_name = $_SESSION['ADMIN_NAME'] ?? 'Unknown Admin'; 
    $receipt_file = NULL;

    if ($amount > 0 && !empty($category) && !empty($payment_method)) {
        
        // 1. Handle File Upload (Receipt)
        if (isset($_FILES['receipt_image']) && $_FILES['receipt_image']['error'] === UPLOAD_ERR_OK) {
            $file_tmp_path = $_FILES['receipt_image']['tmp_name'];
            $file_name = basename($_FILES['receipt_image']['name']);
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'pdf'])) {
                $new_file_name = time() . '_' . uniqid() . '.' . $file_ext;
                $dest_path = $upload_dir . $new_file_name;

                if (move_uploaded_file($file_tmp_path, $dest_path)) {
                    $receipt_file = $new_file_name; 
                } else {
                    $entry_message = '<div class="alert alert-warning alert-dismissible fade show" role="alert">Error uploading file to server. Continuing without receipt.<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
                }
            } else {
                 $entry_message = '<div class="alert alert-warning alert-dismissible fade show" role="alert">Invalid file type. Only JPG, PNG, PDF allowed. Continuing without receipt.<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
            }
        }

        // 2. Check for Duplicate Entry
        $duplicate_stmt = $conn->prepare("
            SELECT id 
            FROM expenses 
            WHERE amount = ? AND category = ? AND description = ? AND payment_method = ? AND DATE(created_at) = CURDATE()
        ");
        $duplicate_stmt->bind_param("dsss", $amount, $category, $description, $payment_method);
        $duplicate_stmt->execute();
        $duplicate_result = $duplicate_stmt->get_result();

        if ($duplicate_result->num_rows > 0) {
            $entry_message = '<div class="alert alert-warning alert-dismissible fade show" role="alert">Duplicate expense detected.<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
            $duplicate_stmt->close();
        } else {
            $duplicate_stmt->close();

            // 3. Proceed with Insert
            $stmt = $conn->prepare("INSERT INTO expenses (amount, category, description, payment_method, transaction_reference, admin_name, receipt_file) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("dssssss", $amount, $category, $description, $payment_method, $transaction_reference, $admin_name, $receipt_file);
                if ($stmt->execute()) {
                    $entry_message = '<div class="alert alert-success alert-dismissible fade show" role="alert">Expense added successfully! Amount: ₹ ' . number_format($amount, 2) . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
                } else {
                    $entry_message = '<div class="alert alert-danger alert-dismissible fade show" role="alert">Database Error: ' . $stmt->error . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
                }
                $stmt->close();
            } else {
                $entry_message = '<div class="alert alert-danger alert-dismissible fade show" role="alert">Database preparation error.<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
            }
        }
    } else {
        $entry_message = '<div class="alert alert-warning alert-dismissible fade show" role="alert">Please fill in **Amount**, **Category**, and **Payment Method** correctly.<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
}

// --- REPORT FILTERS & QUERY (Same as before) ---
$where = [];
$params = [];
$types = "";

$current_date = date('Y-m-d');
$filter_date = $_GET['date'] ?? '';
$filter_from_date = $_GET['from_date'] ?? '';
$filter_to_date = $_GET['to_date'] ?? '';
$filter_category = $_GET['category'] ?? '';
$filter_admin_name = $_GET['admin_name'] ?? '';

if (empty($filter_date) && empty($filter_from_date) && empty($filter_to_date) && !isset($_GET['filter'])) {
    $filter_date = $current_date; 
}

if (!empty($filter_date)) {
    $where[] = "DATE(e.created_at) = ?";
    $params[] = $filter_date;
    $types .= "s";
    $filter_from_date = $filter_to_date = '';
}
if (!empty($filter_from_date) && !empty($filter_to_date)) {
    $where[] = "DATE(e.created_at) BETWEEN ? AND ?";
    $params[] = $filter_from_date;
    $params[] = $filter_to_date;
    $types .= "ss";
    $filter_date = '';
}
if (!empty($filter_category)) {
    $where[] = "e.category LIKE ?";
    $params[] = "%" . $filter_category . "%";
    $types .= "s";
}
if (!empty($filter_admin_name)) {
    $where[] = "e.admin_name LIKE ?";
    $params[] = "%" . $filter_admin_name . "%";
    $types .= "s";
}

$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

$sql = "SELECT e.* FROM expenses e $where_sql ORDER BY e.created_at DESC";
$stmt = $conn->prepare($sql);

if ($params) {
    if (strlen($types) === count($params)) {
        $stmt->bind_param($types, ...$params);
    } 
}
$stmt->execute();
$result = $stmt->get_result();

// Summary Totals
$today_total = $conn->query("SELECT SUM(amount) AS total FROM expenses WHERE DATE(created_at)=CURDATE()")->fetch_assoc()['total'] ?? 0;
$month_total = $conn->query("SELECT SUM(amount) AS total FROM expenses WHERE MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())")->fetch_assoc()['total'] ?? 0;
$all_total = $conn->query("SELECT SUM(amount) AS total FROM expenses")->fetch_assoc()['total'] ?? 0;
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<link href="https://cdn.datatables.net/1.13.5/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/responsive/2.4.1/css/responsive.dataTables.min.css"/>

<style>
.page-header {
    background: #f8f9fa;
    padding: 18px 20px;
    border-radius: 10px;
    margin-bottom: 18px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.05);
}
.filter-card, .entry-card {
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}
.entry-card .card-header { font-weight: 600; }
.summary-cards {
    /* CSS Grid for responsive card layout */
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
    gap: 18px;
    margin-bottom: 18px;
}
.summary-card {
    border-radius: 10px;
    color: #fff;
    padding: 18px;
    text-align: center;
    box-shadow: 0 4px 10px rgba(0,0,0,0.08);
}
.summary-card h5 { margin: 0; font-size: 1rem; font-weight: 500; }
.summary-card p { margin: 6px 0 0; font-size: 1.25rem; font-weight: 600; }
.bg-today { background: #0d6efd; }
.bg-month { background: #198754; }
.bg-total { background: #6f42c1; }
tfoot tr td { background: #e9ecef !important; font-weight: 600; border-top: 2px solid #dee2e6; }
/* This class helps DataTables manage overflow if necessary */
.dataTables_wrapper {
    overflow-x: auto; 
}
</style>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 px-md-4 main-content"> 
            <div class="page-header">
                <h4><i class="bi bi-cash-coin me-2"></i>Expense Entry & Report</h4>
                <p>Add new expenses and view daily, date-wise, and admin-wise hostel expenses.</p>
            </div>

            <div class="card entry-card mb-4">
                <div class="card-header bg-primary text-white">
                    <i class="bi bi-pencil-square me-2"></i>New Expense Entry
                </div>
                <div class="card-body">
                    <?= $entry_message ?>
                    <form method="POST" class="row g-3" enctype="multipart/form-data"> 
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Amount (₹)*</label>
                            <input type="number" step="0.01" name="amount" class="form-control" required placeholder="e.g. 500.50">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Category*</label>
                            <input type="text" name="category" class="form-control" required placeholder="Mess, Maintenance, Bills, etc.">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Description</label>
                            <input type="text" name="description" class="form-control" placeholder="Detailed note on the expense">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Payment Method*</label>
                            <select name="payment_method" class="form-select" required>
                                <option value="">Select Method</option>
                                <option value="Cash">Cash</option>
                                <option value="Online">Online/UPI</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Transaction Ref</label>
                            <input type="text" name="transaction_reference" class="form-control" placeholder="UPI ID / Ref.">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Upload Receipt/Bill</label>
                            <input type="file" name="receipt_image" class="form-control" accept="image/*, application/pdf" capture="camera">
                            <small class="form-text text-muted">Tap for Camera/Gallery (Max 5MB)</small>
                        </div>
                        <div class="col-12 col-sm-6 col-md-3 text-end align-self-end">
                            <button type="submit" name="add_expense" class="btn btn-success w-100"><i class="bi bi-plus-circle me-1"></i> Add Expense</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="summary-cards">
                <div class="summary-card bg-today">
                    <h5>Today’s Expenses</h5>
                    <p>₹ <?= number_format($today_total, 2) ?></p>
                </div>
                <div class="summary-card bg-month">
                    <h5>This Month</h5>
                    <p>₹ <?= number_format($month_total, 2) ?></p>
                </div>
                <div class="summary-card bg-total">
                    <h5>Overall Total</h5>
                    <p>₹ <?= number_format($all_total, 2) ?></p>
                </div>
            </div>

            <div class="card filter-card mb-4">
                <div class="card-header bg-secondary text-white fw-bold">
                    <i class="bi bi-funnel me-2"></i>Filter Expense Report (Default: Current Date)
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <input type="hidden" name="filter" value="1"> 
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Date (Single Day)</label>
                            <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($filter_date) ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">From Date</label>
                            <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">To Date</label>
                            <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Category</label>
                            <input type="text" name="category" class="form-control" placeholder="Mess, Maintenance, etc." value="<?= htmlspecialchars($filter_category) ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Admin / Warden Name</label>
                            <input type="text" name="admin_name" class="form-control" placeholder="Search by name" value="<?= htmlspecialchars($filter_admin_name) ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-9 text-end align-self-end">
                            <button type="submit" class="btn btn-primary btn-sm my-1"><i class="bi bi-search"></i> Filter</button>
                            <a href="expense-report.php?filter=1&date=&from_date=&to_date=" class="btn btn-secondary btn-sm my-1"><i class="bi bi-arrow-clockwise"></i> Reset (Show All)</a> 
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm mb-5">
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="expenseTable" class="table table-bordered table-striped align-middle w-100">
                            <thead class="table-dark text-center">
                                <tr>
                                    <th>#</th>
                                    <th>Category</th>
                                    <th>Description</th>
                                    <th>Amount (₹)</th>
                                    <th>Method</th>
                                    <th>Txn Ref</th>
                                    <th>Receipt</th> 
                                    <th>Admin/Warden</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $i = 1;
                                $total = 0;
                                while ($row = $result->fetch_assoc()):
                                    $total += $row['amount'];
                                ?>
                                <tr>
                                    <td><?= $i++ ?></td>
                                    <td><?= htmlspecialchars($row['category']) ?></td>
                                    <td><?= htmlspecialchars($row['description']) ?></td>
                                    <td class="text-danger fw-semibold">₹ <?= number_format($row['amount'], 2) ?></td>
                                    <td><?= htmlspecialchars($row['payment_method']) ?></td>
                                    <td><?= htmlspecialchars($row['transaction_reference']) ?></td>
                                    <td class="text-center">
                                        <?php if (!empty($row['receipt_file'])): ?>
                                            <a href="uploads/receipts/<?= htmlspecialchars($row['receipt_file']) ?>" target="_blank" class="btn btn-sm btn-info text-white">
                                                <i class="bi bi-receipt"></i> View
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($row['admin_name']) ?></td>
                                    <td><?= date('d-M-Y h:i A', strtotime($row['created_at'])) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="text-end">Total for Filtered Data:</td>
                                    <td class="text-danger fw-bold">₹ <?= number_format($total, 2) ?></td>
                                    <td colspan="5"></td> 
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <div class="alert alert-danger fw-bold text-end mt-3 p-2 shadow-sm">
                **Total Expense in Filtered Report:** <span class="text-start ms-2">₹<?= number_format($total, 2) ?></span>
            </div>
        </main>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.4.1/js/dataTables.responsive.min.js"></script> 
<script>
$(document).ready(function() {
    $('#expenseTable').DataTable({
        // Enable Responsive behavior
        responsive: {
            details: {
                // Ensure columns collapse gracefully
                display: $.fn.dataTable.Responsive.display.childRowImmediate,
                type: 'none'
            }
        },
        // ⭐️ CRITICAL FIX: Define priority to control which columns hide first on smaller screens (laptops/tablets)
        columnDefs: [
            // Lower number = High Priority (Stays visible longer)
            { responsivePriority: 1, targets: 3 }, // Amount (Most Important)
            { responsivePriority: 2, targets: 1 }, // Category
            { responsivePriority: 3, targets: 8 }, // Date
            { responsivePriority: 4, targets: 0 }, // # Serial Number
            { responsivePriority: 5, targets: 6 }, // Receipt Link
            // Higher number = Low Priority (Hides first into the '+' icon)
            { responsivePriority: 100, targets: 2 }, // Description
            { responsivePriority: 100, targets: 4 }, // Method
            { responsivePriority: 100, targets: 5 }, // Txn Ref
            { responsivePriority: 100, targets: 7 }, // Admin/Warden
            { responsivePriority: 1000, targets: '_all' } // Default safety fallback
        ],
        order: [[8, 'desc']],
        // Disable DataTables native horizontal scroll bar
        scrollX: false 
    });
});
</script>