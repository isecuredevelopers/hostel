<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

// --- START: Security Check (Using ADMIN_ID and ADMIN_ROLE) ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

// Allowed roles for staff/admin to access this page
$allowed_roles = ['admin', 'superadmin', 'warden', 'staff'];
if (!in_array(strtolower($_SESSION['ADMIN_ROLE'] ?? ''), $allowed_roles)) {
    header("Location: admin-dashboard.php");
    exit();
}
// --- END: Security Check ---

// --- Handle Form Submission ---
if(isset($_POST['save_entry'])){
    // 1. Sanitize and validate inputs
    $student_id = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);
    $action_type = trim($_POST['action_type'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $raw_action_date = trim($_POST['action_date'] ?? '');
    $action_date = parseUIDateToDB($raw_action_date) ?: date('Y-m-d');
    
    // FIX: Ensure time is in HH:MM:SS format for MySQL
    $action_time = trim($_POST['action_time'] ?? '') . ':00'; 

    $message = "";
    $message_class = "alert-danger"; // Default class for failure

    if ($student_id && in_array($action_type, ['checkin', 'checkout']) && $action_date && $action_time) {
        
        // 2. Use prepared statement to get Room & Bed Info
        $stmt_student = $conn->prepare("SELECT room_no, bed_no FROM students WHERE id = ?");
        $stmt_student->bind_param("i", $student_id);
        $stmt_student->execute();
        $student_res = $stmt_student->get_result();
        $student = $student_res->fetch_assoc();
        $stmt_student->close();

        $room_no = $student['room_no'] ?? '';
        $bed_no = $student['bed_no'] ?? '';

        // Insert Entry using Prepared Statement
        $stmt = $conn->prepare("INSERT INTO checkin_checkout (student_id, room_no, bed_no, action_type, reason, action_date, action_time, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssssss", $student_id, $room_no, $bed_no, $action_type, $reason, $action_date, $action_time, $remarks);
        
        if ($stmt->execute()) {
            $message = "✅ Entry saved successfully!";
            $message_class = "alert-success";
        } else {
            $message = "❌ Error saving entry: " . $stmt->error;
            $message_class = "alert-danger";
        }
        $stmt->close();
    } else {
        $message = "⚠️ Invalid data submitted. Please check your inputs.";
        $message_class = "alert-warning";
    }

    // 3. Post-Redirect-Get (PRG) pattern
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_class'] = $message_class; // Store message class
    header("Location: checkin-checkout.php");
    exit();
}

$page_title = "Check-In / Check-Out | Today | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<style>
.card {
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    padding: 20px;
    margin-bottom: 25px;
    background-color: #fff;
}

.card h4 {
    font-weight: 600;
    margin-bottom: 15px;
}

.table-responsive {
    overflow-x: auto;
}
</style>

<div class="main-content">
    <div class="container-fluid">

        <div class="card shadow-sm">
            <h4>Student Check-In / Check-Out</h4>

            <?php
            // Display flash message with dynamic class
            if (isset($_SESSION['flash_message'])) {
                $msg = htmlspecialchars($_SESSION['flash_message']);
                // Retrieve stored class, default to 'alert-info' if not set
                $class = htmlspecialchars($_SESSION['flash_class'] ?? 'alert-info'); 
                
                echo "<div class='alert {$class} alert-dismissible fade show' role='alert'>
                    {$msg}
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                  </div>";
                unset($_SESSION['flash_message']); // Clear the message
                unset($_SESSION['flash_class']); // Clear the class
            }
            ?>

            <form method="POST" action="">
                <div class="row g-3">
                    <div class="col-md-4 col-sm-6 col-12">
                        <select name="student_id" class="form-select" required>
                            <option value="">-- Select Student --</option>
                            <?php
                            $res = $conn->query("SELECT id, full_name, room_no, bed_no FROM students ORDER BY full_name");
                            while($row = $res->fetch_assoc()){
                                // Use htmlspecialchars to prevent XSS
                                echo "<option value='{$row['id']}'>" . htmlspecialchars($row['full_name']) . " (Room " . htmlspecialchars($row['room_no']) . " - Bed " . htmlspecialchars($row['bed_no']) . ")</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3 col-sm-6 col-12">
                        <select name="action_type" class="form-select" required>
                            <option value="checkin">Check-In</option>
                            <option value="checkout">Check-Out</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-sm-6 col-12">
                        <label class="form-label small">Action Date (DD/MM/YYYY)</label>
                        <input type="text" name="action_date" class="form-control flatpickr-date" value="<?= date('d/m/Y') ?>" placeholder="DD/MM/YYYY" required autocomplete="off">
                    </div>
                    <div class="col-md-2 col-sm-6 col-12">
                        <input type="time" name="action_time" class="form-control" required>
                    </div>
                    <div class="col-md-6 col-12">
                        <input type="text" name="reason" class="form-control" placeholder="Reason">
                    </div>
                    <div class="col-md-6 col-12">
                        <input type="text" name="remarks" class="form-control" placeholder="Remarks">
                    </div>
                    <div class="col-12 text-end">
                        <button type="submit" name="save_entry" class="btn btn-primary">Save Entry</button>
                    </div>
                </div>
            </form>
        </div>

        <div class="card shadow-sm">
            <h4>Today's Records</h4>
            <div class="table-responsive">
                <table class="table table-bordered table-hover w-100" id="today-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student Name</th>
                        <th>Room</th>
                        <th>Bed</th>
                        <th>Action</th>
                        <th>Reason</th>
                        <th>Time</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $today = date('Y-m-d');
                    // Use prepared statement for fetching records
                    $stmt = $conn->prepare("SELECT c.*, s.full_name FROM checkin_checkout c JOIN students s ON s.id=c.student_id WHERE c.action_date=? ORDER BY c.action_time DESC");
                    $stmt->bind_param("s", $today);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $count = 1;
                    while($row = $res->fetch_assoc()){
                        $color = $row['action_type']=='checkin' ? 'success':'danger';
                        // Use htmlspecialchars on all output to prevent XSS
                        echo "<tr>
                            <td>{$count}</td>
                            <td>" . htmlspecialchars($row['full_name']) . "</td>
                            <td>" . htmlspecialchars($row['room_no']) . "</td>
                            <td>" . htmlspecialchars($row['bed_no']) . "</td>
                            <td><span class='badge bg-{$color}'>" . htmlspecialchars($row['action_type']) . "</span></td>
                            <td>" . htmlspecialchars($row['reason']) . "</td>
                            <td>" . htmlspecialchars($row['action_time']) . "</td>
                            <td>" . htmlspecialchars($row['remarks']) . "</td>
                        </tr>";
                        $count++;
                    }
                    $stmt->close();
                    ?>
                </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script>
$(document).ready(function(){
    $('#today-table').DataTable({
        responsive: true,
        "order": [] // Disable initial ordering, rely on PHP order
    });
});
</script>

<?php include 'includes/footer.php'; ?>