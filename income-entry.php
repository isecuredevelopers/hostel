<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include 'includes/config.php'; 

// Check for necessary session variable (assuming proper login structure)
if (!isset($_SESSION['ADMIN_NAME'])) {
    // If Admin name is not set, redirect or set a default
    // header("Location: staff-login.php");
    // exit();
}

$page_title = "Income Entry (Other than Fees) | Dnyanashree Girls Hostel";
include 'includes/header.php';

// Define upload directory
$upload_dir = __DIR__ . '/uploads/income_receipts/';
if (!is_dir($upload_dir)) {
    if (!mkdir($upload_dir, 0777, true) && !is_dir($upload_dir)) {
        error_log("Failed to create income receipt directory: " . $upload_dir);
    }
}

// Initialize message
$entry_message = '';

// --- INCOME ENTRY LOGIC ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_income'])) { // Added a submit button name
    $amount = filter_var($_POST['amount'] ?? 0, FILTER_VALIDATE_FLOAT);
    $source = trim($_POST['source'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $payment_method = trim($_POST['payment_method'] ?? '');
    $transaction_reference = trim($_POST['transaction_reference'] ?? '');
    $admin_name = $_SESSION['ADMIN_NAME'] ?? 'Admin'; 
    $receipt_file = NULL;

    if ($amount > 0 && !empty($source) && !empty($payment_method)) {
        // File Upload Logic
        if (!empty($_FILES['receipt']['name']) && $_FILES['receipt']['error'] === UPLOAD_ERR_OK) {
            $file_tmp_path = $_FILES['receipt']['tmp_name'];
            $file_ext = strtolower(pathinfo(basename($_FILES['receipt']['name']), PATHINFO_EXTENSION));

            if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'pdf'])) {
                $new_file_name = time() . '_' . uniqid() . '.' . $file_ext;
                $dest_path = $upload_dir . $new_file_name;

                if (move_uploaded_file($file_tmp_path, $dest_path)) {
                    $receipt_file = 'uploads/income_receipts/' . $new_file_name; 
                }
            }
        }

        // Check for Duplicate Entry
        $duplicate_stmt = $conn->prepare("
            SELECT id FROM income 
            WHERE amount = ? AND source = ? AND description = ? AND payment_method = ? AND DATE(created_at) = CURDATE()
        ");
        $duplicate_stmt->bind_param("dsss", $amount, $source, $description, $payment_method);
        $duplicate_stmt->execute();
        $duplicate_result = $duplicate_stmt->get_result();
        $duplicate_stmt->close();

        if ($duplicate_result->num_rows > 0) {
            $entry_message = '<div class="alert alert-warning alert-dismissible fade show" role="alert">Duplicate income detected.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        } else {
            // Insert new income
            $stmt = $conn->prepare("INSERT INTO income (amount, source, description, payment_method, transaction_reference, admin_name, receipt_file) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("dssssss", $amount, $source, $description, $payment_method, $transaction_reference, $admin_name, $receipt_file);
                if ($stmt->execute()) {
                    $entry_message = '<div class="alert alert-success alert-dismissible fade show" role="alert">Income added successfully! Amount: ₹' . number_format($amount, 2) . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
                } else {
                    $entry_message = '<div class="alert alert-danger alert-dismissible fade show" role="alert">Database Error: ' . $stmt->error . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
                }
                $stmt->close();
            }
        }
    } else {
         $entry_message = '<div class="alert alert-danger alert-dismissible fade show" role="alert">Please fill Amount, Source, and Payment Method correctly.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
}


// --- REPORT FILTERS & QUERY (New Logic for Current Month Default) ---
$where = [];
$params = [];
$types = "";

$current_month_start = date('Y-m-01');
$current_month_end = date('Y-m-t');

// Get filter values, use null coalescing operator to prevent warnings
$filter_date = $_GET['date'] ?? '';
$filter_from_date = $_GET['from_date'] ?? '';
$filter_to_date = $_GET['to_date'] ?? '';
$filter_source = $_GET['source'] ?? '';
$filter_admin_name = $_GET['admin_name'] ?? '';

// ⭐️ FIX: Set Default Filter to Current Month if no filter is explicitly set
if (empty($filter_date) && empty($filter_from_date) && empty($filter_to_date) && !isset($_GET['filter'])) {
    $filter_from_date = $current_month_start; 
    $filter_to_date = $current_month_end; 
}


if (!empty($filter_date)) {
    $where[] = "DATE(i.created_at) = ?";
    $params[] = $filter_date;
    $types .= "s";
    $filter_from_date = $filter_to_date = ''; // Clear range if single date is set
}
if (!empty($filter_from_date) && !empty($filter_to_date)) {
    $where[] = "DATE(i.created_at) BETWEEN ? AND ?";
    $params[] = $filter_from_date;
    $params[] = $filter_to_date;
    $types .= "ss";
    $filter_date = ''; // Clear single date if range is set
}
if (!empty($filter_source)) {
    $where[] = "i.source LIKE ?";
    $params[] = "%" . $filter_source . "%";
    $types .= "s";
}
if (!empty($filter_admin_name)) {
    $where[] = "i.admin_name LIKE ?";
    $params[] = "%" . $filter_admin_name . "%";
    $types .= "s";
}

$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

$sql = "SELECT i.* FROM income i $where_sql ORDER BY i.created_at DESC";
$stmt = $conn->prepare($sql);

if ($params) {
    if (strlen($types) === count($params)) {
        $stmt->bind_param($types, ...$params);
    } 
}
$stmt->execute();
$result = $stmt->get_result();

// Summary Totals for display
$today_total = $conn->query("SELECT SUM(amount) AS total FROM income WHERE DATE(created_at)=CURDATE()")->fetch_assoc()['total'] ?? 0;
$month_total = $conn->query("SELECT SUM(amount) AS total FROM income WHERE MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())")->fetch_assoc()['total'] ?? 0;
$all_total = $conn->query("SELECT SUM(amount) AS total FROM income")->fetch_assoc()['total'] ?? 0;
?>

<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/responsive/2.4.1/css/responsive.dataTables.min.css"/>
<link href="https://cdn.datatables.net/1.13.5/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<style>
/* Ensure main content handles different screen sizes correctly */
.main-content-wrapper {
    /* Default spacing for smaller screens */
    padding-left: 0.5rem !important; 
    padding-right: 0.5rem !important;
}

/* CRITICAL FIX: Add margin/padding to main content for fixed sidebar */
@media (min-width: 768px) {
    /* Set padding-left equal to the width of your fixed sidebar (e.g., 250px) */
    .main-content-wrapper {
        padding-left: 250px !important; /* Adjust this value if your sidebar width is different */
        padding-right: 1.5rem !important; /* Keep right padding normal */
        transition: padding-left 0.3s;
    }
}

.summary-cards {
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
.bg-today { background: #198754; } /* Green for Income */
.bg-month { background: #0d6efd; } /* Blue for Income */
.bg-total { background: #6f42c1; }
tfoot tr td { background: #e9ecef !important; font-weight: 600; border-top: 2px solid #dee2e6; }

/* Ensure DataTables rows don't cause horizontal overflow */
.dataTables_wrapper {
    overflow-x: auto; 
}
</style>

<div class="container-fluid main-content-wrapper"> 
    <div class="row">
        <div class="col-12 px-4 mt-4"> 
            
            <div class="card shadow-lg mb-4">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0"><i class="bi bi-currency-dollar me-2"></i>Income Entry (Other than Fees)</h4>
                </div>
                <div class="card-body">
                    <?= $entry_message; ?>

                    <form method="POST" enctype="multipart/form-data" class="row g-3">
                        <input type="hidden" name="save_income" value="1"> <div class="col-12 col-md-4">
                            <label class="form-label">Amount (₹)*</label>
                            <input type="number" step="0.01" name="amount" class="form-control" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Source*</label>
                            <input type="text" name="source" class="form-control" placeholder="e.g., Donation, Rent, Misc" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Payment Method*</label>
                            <select name="payment_method" class="form-select" required>
                                <option value="">Select</option>
                                <option value="Cash">Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="UPI">UPI</option>
                                <option value="Cheque">Cheque</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-12">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="2"></textarea>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Transaction Reference (optional)</label>
                            <input type="text" name="transaction_reference" class="form-control">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Upload Receipt (optional)</label>
                            <input type="file" name="receipt" class="form-control" accept="image/*,application/pdf">
                        </div>
                        <div class="col-12 text-center mt-4">
                            <button type="submit" class="btn btn-success px-5"><i class="bi bi-check-circle me-2"></i>Save Income</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="summary-cards">
                <div class="summary-card bg-today">
                    <h5>Today’s Income</h5>
                    <p>₹ <?= number_format($today_total, 2) ?></p>
                </div>
                <div class="summary-card bg-month">
                    <h5>This Month Income</h5>
                    <p>₹ <?= number_format($month_total, 2) ?></p>
                </div>
                <div class="summary-card bg-total">
                    <h5>Overall Total Income</h5>
                    <p>₹ <?= number_format($all_total, 2) ?></p>
                </div>
            </div>

            <div class="card shadow-sm mb-4">
                <div class="card-header bg-secondary text-white fw-bold">
                    <i class="bi bi-funnel me-2"></i>Filter Income Report (Default: Current Month)
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <input type="hidden" name="filter" value="1"> 
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Date (Single Day)</label>
                            <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($filter_date ?? '') ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">From Date</label>
                            <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date ?? '') ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">To Date</label>
                             <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date ?? '') ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Source</label>
                            <input type="text" name="source" class="form-control" placeholder="Donation, Rent, etc." value="<?= htmlspecialchars($filter_source ?? '') ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-3">
                            <label class="form-label">Admin / Warden Name</label>
                            <input type="text" name="admin_name" class="form-control" placeholder="Search by name" value="<?= htmlspecialchars($filter_admin_name ?? '') ?>">
                        </div>
                        <div class="col-12 col-sm-6 col-md-9 text-end align-self-end">
                            <button type="submit" class="btn btn-primary btn-sm my-1"><i class="bi bi-search"></i> Filter Report</button>
                            <a href="income-entry.php" class="btn btn-secondary btn-sm my-1"><i class="bi bi-arrow-clockwise"></i> Reset (Current Month)</a> 
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-lg mt-4">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="bi bi-clipboard-data me-2"></i>Income Records</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="incomeTable" class="table table-bordered table-striped align-middle w-100">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Amount (₹)</th>
                                    <th>Source</th>
                                    <th>Description</th>
                                    <th>Method</th>
                                    <th>Reference</th>
                                    <th>Admin</th>
                                    <th>Receipt</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $total_filtered = 0;
                                // Use the filtered $result from the report logic above
                                if ($result && $result->num_rows > 0) {
                                    $i = 1;
                                    while ($row = $result->fetch_assoc()) {
                                        $total_filtered += $row['amount'];
                                        
                                        // ⭐️ FIX: Apply null coalescing operator (?? '') to prevent htmlspecialchars() warning
                                        // Line 201: The error was likely here or similar display lines. Fixed by ?? ''.
                                        $description = htmlspecialchars($row['description'] ?? ''); 
                                        $reference = htmlspecialchars($row['transaction_reference'] ?? '');
                                        $admin_name_display = htmlspecialchars($row['admin_name'] ?? '');
                                        $source_display = htmlspecialchars($row['source'] ?? '');
                                        $method_display = htmlspecialchars($row['payment_method'] ?? '');
                                        
                                        $receipt_file = $row['receipt_file'] ?? '';
                                        $display_path = !empty($receipt_file) ? htmlspecialchars($receipt_file) : '';

                                        echo "<tr>
                                            <td>{$i}</td>
                                            <td class='text-success fw-semibold'>₹" . number_format($row['amount'], 2) . "</td>
                                            <td>{$source_display}</td>
                                            <td>{$description}</td>
                                            <td>{$method_display}</td>
                                            <td>{$reference}</td>
                                            <td>{$admin_name_display}</td>
                                            <td class='text-center'>";
                                        if (!empty($display_path)) {
                                            echo "<a href='{$display_path}' target='_blank' class='btn btn-sm btn-info text-white'><i class='bi bi-file-earmark-text'></i> View</a>";
                                        } else {
                                            echo "—";
                                        }
                                        echo "</td>
                                            <td>" . date('d-M-Y h:i A', strtotime($row['created_at'])) . "</td>
                                        </tr>";
                                        $i++;
                                    }
                                } else {
                                    echo "<tr><td colspan='9' class='text-center'>No income records found for this filter.</td></tr>";
                                }
                                ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="text-end">Total Income for Filtered Data:</td>
                                    <td class="text-success fw-bold">₹ <?= number_format($total_filtered, 2) ?></td>
                                    <td colspan="5"></td> 
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    
                    <div class="alert alert-success fw-bold text-end mt-3 p-2 shadow-sm">
                        **Total Income in Filtered Report:** <span class="text-start ms-2">₹<?= number_format($total_filtered, 2) ?></span>
                    </div>

                </div>
            </div>

        </div> 
    </div> 
</div> 

<?php include 'includes/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.4.1/js/dataTables.responsive.min.js"></script> 

<script>
$(document).ready(function() {
    $('#incomeTable').DataTable({
        responsive: {
            details: {
                display: $.fn.dataTable.Responsive.display.childRowImmediate,
                type: 'none'
            }
        },
        // Column Priority to manage hiding/showing on smaller screens
        columnDefs: [
            { responsivePriority: 1, targets: 1 }, // Amount (High Priority)
            { responsivePriority: 2, targets: 2 }, // Source
            { responsivePriority: 3, targets: 8 }, // Date
            { responsivePriority: 4, targets: 0 }, // # Serial Number
            { responsivePriority: 5, targets: 7 }, // Receipt Link
            { responsivePriority: 100, targets: 3 }, // Description (Low Priority - hides first)
            { responsivePriority: 100, targets: 4 }, // Method
            { responsivePriority: 100, targets: 5 }, // Reference
            { responsivePriority: 100, targets: 6 }, // Admin
            { responsivePriority: 1000, targets: '_all' } 
        ],
        order: [[8, 'desc']],
        scrollX: false,
        // Disable the default DataTables search box since we have custom filters
        // searching: false 
    });
});
</script>