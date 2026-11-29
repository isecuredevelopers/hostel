<?php
session_start();
include 'includes/config.php';

// ✅ Access Control: Allow only admin, superadmin, or warden
$allowed_roles = ['admin', 'superadmin', 'warden'];

if (
    !isset($_SESSION['ADMIN_ID']) || 
    !isset($_SESSION['ADMIN_ROLE']) || 
    !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)
) {
    header("Location: staff-login.php");
    exit();
}

$errors = [];
$success = "";

// Handle deallocation
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deallocate'])){
    // Use filter_input for sanitization
    $allocation_id = filter_input(INPUT_POST, 'allocation_id', FILTER_VALIDATE_INT);
    
    if($allocation_id > 0){
        // Prepared statement for safety
        $update = $conn->prepare("UPDATE mess_allocations SET status='deallocated' WHERE id=?");
        $update->bind_param("i", $allocation_id);
        if($update->execute()) $success = "âœ… Student successfully deallocated. The student can now be allocated to a new mess.";
        else $errors[] = "Failed to deallocate: " . $conn->error;
        $update->close();
    } else {
        $errors[] = "Invalid allocation selected.";
    }
}

// Fetch Mess list for filter
$mess_list_res = $conn->query("SELECT id, mess_name FROM mess_list WHERE status='active' ORDER BY mess_name ASC");

// Handle Mess filter
$selected_mess = filter_input(INPUT_GET, 'mess_id', FILTER_VALIDATE_INT);
$selected_mess = $selected_mess === false ? 0 : $selected_mess;

$where = "ma.status='active'";
$params = [];
$types = '';

if($selected_mess > 0) {
    $where .= " AND ma.mess_id=?";
    $params[] = &$selected_mess;
    $types .= 'i';
}

// Fetch active allocations with optional Mess filter (using Prepared Statement for the main query for robustness, though GET parameters are ints)
$base_sql = "
    SELECT ma.id AS alloc_id, s.full_name, s.room_no, m.mess_name, m.owner_name, m.final_cost, ma.allocated_at
    FROM mess_allocations ma
    JOIN students s ON ma.student_id = s.id
    JOIN mess_list m ON ma.mess_id = m.id
    WHERE $where
    ORDER BY ma.allocated_at DESC
";

$stmt_alloc = $conn->prepare($base_sql);

if (!empty($params)) {
    // Dynamically bind parameters
    $bind_params = [];
    $bind_params[] = &$types;
    for ($k = 0; $k < count($params); $k++) {
        $bind_params[] = &$params[$k];
    }
    call_user_func_array([$stmt_alloc, 'bind_param'], $bind_params);
}

$stmt_alloc->execute();
$allocations = $stmt_alloc->get_result();
?>

<?php 
$page_title = "Mess Deallocation | Dnyanashree Girls Hostel";
include 'includes/header.php'; // Assuming this includes the opening tags and admin sidebar
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">


<style>
/* General padding */
.main-content { padding: 20px; margin-left: 250px; transition: margin 0.3s; }
@media(max-width: 991px){ .main-content { margin-left:0; padding:15px; } }

/* Card */
.card { border-radius: 12px; box-shadow: 0 6px 20px rgba(0,0,0,0.08); margin-bottom: 20px; }

/* Table */
.table th, .table td { vertical-align: middle !important; }

/* Deallocate button */
.btn-deallocate {
    background-color: #dc3545; color: #fff; border: none; border-radius: 6px;
    padding: 6px 14px; font-size: 0.9rem; transition: all 0.2s;
    width: 100%; max-width: 120px;
}
.btn-deallocate:hover { background-color: #b02a37; transform: translateY(-2px); }

/* Responsive for small devices */
@media (max-width: 768px){
    .main-content { padding: 15px; }
    .btn-deallocate { max-width: 100%; margin-top: 6px; }
}

@media (max-width: 576px){
    .table-responsive { overflow-x: auto; }
}
</style>

<div class="container-fluid">
    <main class="col-md-10 main-content">

        <div class="card p-3 mb-3">
            <h4 class="mb-0"><i class="bi bi-person-dash-fill text-danger me-2"></i> Deallocate Students from Mess</h4>
            <p class="text-muted mb-0">List of currently active mess allocations. Click 'Deallocate' to remove a student from their current mess service.</p>
        </div>

        <?php if($errors): ?>
            <div class="alert alert-danger mt-2">
                <ul class="mb-0"><?php foreach($errors as $err) echo "<li>".htmlspecialchars($err)."</li>"; ?></ul>
            </div>
        <?php endif; ?>
        <?php if($success): ?>
            <div class="alert alert-success mt-2"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <div class="card p-3 mb-4">
            <form method="get" class="row g-3 align-items-end">
                <div class="col-sm-12 col-md-4">
                    <label for="mess_id" class="form-label">Filter by Mess</label>
                    <select name="mess_id" id="mess_id" class="form-select" onchange="this.form.submit()">
                        <option value="0">-- All Active Messes --</option>
                        <?php while($m = $mess_list_res->fetch_assoc()): ?>
                            <option value="<?= $m['id'] ?>" <?= ($selected_mess==$m['id'])?'selected':'' ?>>
                                <?= htmlspecialchars($m['mess_name']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </form>
        </div>

        <div class="card p-3">
            <h5 class="mb-3">Active Allocations (<?= $allocations->num_rows ?>)</h5>
            <div class="table-responsive">
                <table id="deallocTable" class="table table-striped table-bordered nowrap" style="width:100%">
                    <thead class="table-dark">
                        <tr>
                            <th>#</th>
                            <th>Student Name</th>
                            <th>Room</th>
                            <th>Mess Name</th>
                            <th>Owner</th>
                            <th>Cost (â‚¹)</th>
                            <th>Allocated At</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $i=1; while($a = $allocations->fetch_assoc()): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= htmlspecialchars($a['full_name']) ?></td>
                            <td><?= htmlspecialchars($a['room_no']) ?></td>
                            <td><?= htmlspecialchars($a['mess_name']) ?></td>
                            <td><?= htmlspecialchars($a['owner_name']) ?></td>
                            <td><?= number_format($a['final_cost'],2) ?></td>
                            <td><?= date("d-m-Y h:i A", strtotime($a['allocated_at'])) ?></td>
                            <td>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Are you sure you want to DEALLOCATE <?= addslashes(htmlspecialchars($a['full_name'])) ?> from <?= addslashes(htmlspecialchars($a['mess_name'])) ?>? This action cannot be easily undone.');">
                                    <input type="hidden" name="allocation_id" value="<?= $a['alloc_id'] ?>">
                                    <button type="submit" name="deallocate" class="btn btn-deallocate btn-sm">
                                        <i class="bi bi-x-circle"></i> Deallocate
                                    </button>
                                </form>
                            </td>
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
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

<script>
$(document).ready(function(){
    $('#deallocTable').DataTable({
        responsive:true,
        pageLength: 10,
        // Order by Allocated At (column 6) descending
        order: [[6, "desc"]], 
        dom: 'Bfrtip',
        buttons: ['copy', 'excel', 'pdf', 'print']
    });
});
</script>

<?php 
// Close database results
if (isset($mess_list_res) && is_object($mess_list_res)) $mess_list_res->close();
if (isset($allocations) && is_object($allocations)) $allocations->close();
if (isset($stmt_alloc) && is_object($stmt_alloc)) $stmt_alloc->close();

include 'includes/footer.php'; 
?>