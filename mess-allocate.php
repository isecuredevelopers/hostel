<?php
session_start();
include 'includes/config.php';

// 🛑 FIX 1: Access Control - Checking for specific ADMIN_ID and ADMIN_ROLE
if (!isset($_SESSION['ADMIN_ID']) || !in_array(strtolower($_SESSION['ADMIN_ROLE'] ?? ''), ['admin','superadmin','warden'])) {
    header("Location: staff-login.php");
    exit();
}

$errors = [];
$success = "";

// Allocate student
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['allocate'])){
    // Input Sanitization and Validation
    $student_id = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);
    $mess_id = filter_input(INPUT_POST, 'mess_id', FILTER_VALIDATE_INT);
    
    // Check if filter_input failed (which returns false or null if not set)
    if($student_id === false || $student_id <= 0) $errors[] = "Please select a valid student.";
    if($mess_id === false || $mess_id <= 0) $errors[] = "Please select a valid mess.";

    if(empty($errors)){
        // Check for existing active allocation
        $check = $conn->prepare("SELECT id FROM mess_allocations WHERE student_id=? AND status='active'");
        $check->bind_param("i", $student_id);
        $check->execute();
        $check->store_result();

        if($check->num_rows > 0){
            $errors[] = "⚠️ **Allocation Conflict:** This student is currently active in a mess. Please deallocate them first before re-allocating.";
        } else {
            // Perform the insertion
            $insert = $conn->prepare("INSERT INTO mess_allocations (student_id, mess_id, status) VALUES (?, ?, 'active')");
            $insert->bind_param("ii", $student_id, $mess_id);
            if($insert->execute()) $success = "✅ Student successfully allocated to the mess!";
            else $errors[] = "❌ Failed to allocate student: " . $conn->error;
            $insert->close();
        }
        $check->close();
    }
}

// Fetch students, messes, allocations
$students = $conn->query("SELECT id, full_name, room_no FROM students ORDER BY full_name ASC");
$messes = $conn->query("SELECT id, mess_name, owner_name, final_cost FROM mess_list WHERE status='active' ORDER BY mess_name ASC");
$allocations = $conn->query("
    SELECT ma.id AS alloc_id, s.full_name, s.room_no, m.mess_name, m.owner_name, m.final_cost, ma.status, ma.allocated_at
    FROM mess_allocations ma
    JOIN students s ON ma.student_id = s.id
    JOIN mess_list m ON ma.mess_id = m.id
    ORDER BY ma.allocated_at DESC
");
?>

<?php 
$page_title = "Mess Allocation | Dnyanashree Girls Hostel";
include 'includes/header.php'; 
?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<style>
.main-content { padding: 20px; margin-left: 250px; transition: margin 0.3s; }
@media(max-width: 991px){ .main-content { margin-left:0; padding:15px; } }

.card { border-radius:12px; box-shadow:0 6px 20px rgba(0,0,0,0.08); margin-bottom:20px; }
.table th, .table td { vertical-align: middle !important; }

/* Adjusted badge for clarity */
.badge-active { background-color:#198754; color:#fff; padding:6px 10px; border-radius:8px; font-weight:600; font-size: 0.85em; }

@media(max-width:576px){
    .row.g-3 .col-md-4, .row.g-3 .col-md-2 { width: 100%; margin-bottom:10px; }
    .table-responsive { overflow-x:auto; }
    /* Fix button stacking on mobile */
    .col-md-2.align-self-end { margin-top: 10px; }
}
</style>

<div class="container-fluid">
    <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content"> 
        <h2 class="mb-4">Mess Management</h2>
        
        <div class="card p-4">
            <h4><i class="bi bi-person-plus-fill"></i> Allocate Student to Mess</h4>

            <?php if(!empty($errors)): ?>
                <div class="alert alert-danger mt-2">
                    <ul class="mb-0"><?php foreach($errors as $err) echo "<li>".htmlspecialchars($err)."</li>"; ?></ul>
                </div>
            <?php endif; ?>
            <?php if($success): ?><div class="alert alert-success mt-2"><?= htmlspecialchars($success) ?></div><?php endif; ?>

            <form method="post" class="row g-3 mt-2">
                <div class="col-md-4">
                    <label for="studentSelect" class="form-label">Select Student</label>
                    <select name="student_id" id="studentSelect" class="form-select" required>
                        <option value="">-- Choose Student --</option>
                        <?php while($s=$students->fetch_assoc()): ?>
                            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?> (Room <?= htmlspecialchars($s['room_no']) ?>)</option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label for="messSelect" class="form-label">Select Mess</label>
                    <select name="mess_id" id="messSelect" class="form-select" required>
                        <option value="">-- Choose Mess --</option>
                        <?php while($m=$messes->fetch_assoc()): ?>
                            <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['mess_name']) ?> - <?= htmlspecialchars($m['owner_name']) ?> (₹<?= number_format($m['final_cost'],2) ?>)</option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="col-md-2 align-self-end">
                    <button type="submit" name="allocate" class="btn btn-success w-100">
                        <i class="bi bi-check-circle"></i> Allocate
                    </button>
                </div>
            </form>
        </div>

        <div class="card p-4">
            <h5><i class="bi bi-list-ul"></i> Current Allocations History</h5>
            <div class="table-responsive mt-3">
                <table id="allocTable" class="table table-striped table-bordered align-middle w-100">
                    <thead class="table-dark">
                        <tr>
                            <th>#</th>
                            <th>Student Name</th>
                            <th>Room</th>
                            <th>Mess Name</th>
                            <th>Owner</th>
                            <th>Cost (₹)</th>
                            <th>Status</th>
                            <th>Allocated At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $i=1; while($a=$allocations->fetch_assoc()): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= htmlspecialchars($a['full_name']) ?></td>
                            <td><?= htmlspecialchars($a['room_no']) ?></td>
                            <td><?= htmlspecialchars($a['mess_name']) ?></td>
                            <td><?= htmlspecialchars($a['owner_name']) ?></td>
                            <td><?= number_format($a['final_cost'],2) ?></td>
                            <td>
                                <?php 
                                    $status_text = ucfirst($a['status']);
                                    $status_class = ($a['status'] == 'active') ? 'badge-active' : 'badge bg-secondary';
                                    echo "<span class='{$status_class}'>{$status_text}</span>";
                                ?>
                            </td>
                            <td><?= date("d-m-Y h:i A", strtotime($a['allocated_at'])) ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script>
$(document).ready(function(){
    $('#allocTable').DataTable({
        responsive:true,
        pageLength: 10,
        // Order by the 8th column (Allocated At) descending
        order: [[7, "desc"]], 
    });
});
</script>

<?php 
// Close database results
if (isset($students) && is_object($students)) $students->close();
if (isset($messes) && is_object($messes)) $messes->close();
if (isset($allocations) && is_object($allocations)) $allocations->close();

include 'includes/footer.php'; 
?>