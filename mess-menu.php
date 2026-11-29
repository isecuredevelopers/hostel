<?php
session_start();
// Assuming config.php contains the database connection in $conn
include 'includes/config.php'; 

// --- FIXED ACCESS CONTROL ---
// The correct session key is ADMIN_ROLE (from your debug info).
// Allowed roles: 'admin', 'superadmin', 'warden'
$allowed_roles = ['admin', 'superadmin', 'warden'];

if (!isset($_SESSION['ADMIN_ROLE']) || !in_array($_SESSION['ADMIN_ROLE'], $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}
// ----------------------------

$errors = [];
$success = "";

// --- Handle Delete ---
if(isset($_GET['delete_id'])){
    $del_id = intval($_GET['delete_id']);
    if($del_id>0){
        // Using prepared statements for secure deletion
        $stmt = $conn->prepare("DELETE FROM mess_menu WHERE id=?");
        $stmt->bind_param("i",$del_id);
        $stmt->execute();
        if($stmt->affected_rows>0) $success="✅ Menu entry deleted successfully.";
        else $errors[]="Failed to delete menu entry.";
        $stmt->close();
    }
    // Redirect to avoid repeated deletion on refresh
    header("Location: mess-menu.php");
    exit();
}

// --- Handle Add / Update menu ---
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_menu'])){
    $menu_id   = intval($_POST['menu_id']);
    // Sanitize and validate inputs
    $mess_name = trim($_POST['mess_name']);
    $day_name  = $_POST['day_name'];
    $breakfast = trim($_POST['breakfast']);
    $lunch     = trim($_POST['lunch']);
    $dinner    = trim($_POST['dinner']);

    if(empty($mess_name)) $errors[]="Please select a mess.";
    if(empty($day_name)) $errors[]="Please select a day.";

    if(empty($errors)){
        if($menu_id>0){
            // Update existing (U)
            $stmt = $conn->prepare("UPDATE mess_menu SET mess_name=?, day_name=?, breakfast=?, lunch=?, dinner=?, updated_at=NOW() WHERE id=?");
            $stmt->bind_param("sssssi",$mess_name,$day_name,$breakfast,$lunch,$dinner,$menu_id);
            if($stmt->execute()) $success="✅ Menu updated successfully.";
            else $errors[]="Failed to update menu: ".$conn->error;
            $stmt->close();
        } else {
            // Insert new (I)
            $stmt = $conn->prepare("INSERT INTO mess_menu (mess_name, day_name, breakfast, lunch, dinner) VALUES (?,?,?,?,?)");
            $stmt->bind_param("sssss",$mess_name,$day_name,$breakfast,$lunch,$dinner);
            if($stmt->execute()) $success="✅ Menu added successfully.";
            else $errors[]="Failed to add menu: ".$conn->error;
            $stmt->close();
        }
    }
}

// Fetch active messes for the form dropdown
$messes_result = $conn->query("SELECT mess_name FROM mess_list WHERE status='active' ORDER BY mess_name ASC");
// Reset pointer for second use in filter dropdown
$messes_result->data_seek(0);
$messes_filter_result = $conn->query("SELECT mess_name FROM mess_list WHERE status='active' ORDER BY mess_name ASC");

// Fetch menu entries (using FIELD for custom day ordering)
$menus = $conn->query("SELECT * FROM mess_menu ORDER BY FIELD(day_name,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), mess_name ASC");
?>

<?php include 'includes/header.php'; ?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">

<style>
.main-content { padding:20px; margin-left:250px; transition: margin 0.3s; }
@media(max-width:991px){ .main-content { margin-left:0; padding:15px; } }

.card { border-radius:12px; box-shadow:0 6px 20px rgba(0,0,0,0.08); margin-bottom:20px; }
.table th, .table td { vertical-align: middle !important; }
/* Using bg-* classes for modern Bootstrap badges */
.badge-action { cursor:pointer; }
.bg-primary { background-color: #007bff !important; color: white; }
.bg-danger { background-color: #dc3545 !important; color: white; }

@media(max-width:576px){
    .row.g-3 .col-md-4, .row.g-3 .col-md-3 { width:100%; margin-bottom:10px; }
    .table-responsive { overflow-x:auto; }
}
</style>

<div class="container-fluid">
    <main class="col-md-10 main-content">

        <div class="card p-4">
            <h4><i class="bi bi-journal-bookmark-fill"></i> Set Mess Menu</h4>

            <?php if($errors): ?>
                <div class="alert alert-danger mt-2">
                    <ul class="mb-0"><?php foreach($errors as $err) echo "<li>".htmlspecialchars($err)."</li>"; ?></ul>
                </div>
            <?php endif; ?>
            <?php if($success): ?><div class="alert alert-success mt-2"><?= htmlspecialchars($success) ?></div><?php endif; ?>

            <form method="post" class="row g-3 mt-2">
                <input type="hidden" name="menu_id" id="menu_id" value="">
                <div class="col-md-3">
                    <label class="form-label">Select Mess</label>
                    <select name="mess_name" id="mess_name_input" class="form-select" required>
                        <option value="">-- Choose Mess --</option>
                        <?php while($m=$messes_result->fetch_assoc()): ?>
                            <option value="<?= htmlspecialchars($m['mess_name']) ?>"><?= htmlspecialchars($m['mess_name']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Day</label>
                    <select name="day_name" id="day_name_input" class="form-select" required>
                        <option value="">-- Select Day --</option>
                        <?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day): ?>
                            <option value="<?= $day ?>"><?= $day ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Breakfast</label>
                    <input type="text" id="breakfast_input" name="breakfast" class="form-control" placeholder="Breakfast items">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Lunch</label>
                    <input type="text" id="lunch_input" name="lunch" class="form-control" placeholder="Lunch items">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Dinner</label>
                    <input type="text" id="dinner_input" name="dinner" class="form-control" placeholder="Dinner items">
                </div>

                <div class="col-md-2 align-self-end">
                    <button type="submit" name="save_menu" class="btn btn-primary w-100">
                        <i class="bi bi-save"></i> Save Menu
                    </button>
                </div>
            </form>
        </div>

        <div class="card p-4">
            <h5>Weekly Mess Menu</h5>
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <select id="messFilter" class="form-select">
                        <option value="">-- Show All Mess --</option>
                        <?php 
                        while($m2=$messes_filter_result->fetch_assoc()){
                            echo "<option>".htmlspecialchars($m2['mess_name'])."</option>";
                        }
                        ?>
                    </select>
                </div>
            </div>

            <div class="table-responsive">
                <table id="menuTable" class="table table-striped table-bordered align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>#</th>
                            <th>Mess Name</th>
                            <th>Day</th>
                            <th>Breakfast</th>
                            <th>Lunch</th>
                            <th>Dinner</th>
                            <th>Created At</th>
                            <th>Updated At</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $i=1;
                        if($menus && $menus->num_rows>0){
                            while($row=$menus->fetch_assoc()){
                                // Data row with 9 <td> elements
                                echo "<tr>
                                <td>{$i}</td>
                                <td>".htmlspecialchars($row['mess_name'])."</td>
                                <td>".htmlspecialchars($row['day_name'])."</td>
                                <td>".htmlspecialchars($row['breakfast'])."</td>
                                <td>".htmlspecialchars($row['lunch'])."</td>
                                <td>".htmlspecialchars($row['dinner'])."</td>
                                <td>".(!empty($row['created_at'])?date("d-m-Y h:i A",strtotime($row['created_at'])):'')."</td>
                                <td>".(!empty($row['updated_at'])?date("d-m-Y h:i A",strtotime($row['updated_at'])):'')."</td>
                                <td>
                                    <span class='badge bg-primary badge-action editBtn' 
                                        data-id='{$row['id']}' 
                                        data-mess='".htmlspecialchars($row['mess_name'])."' 
                                        data-day='".htmlspecialchars($row['day_name'])."'
                                        data-breakfast='".htmlspecialchars($row['breakfast'])."'
                                        data-lunch='".htmlspecialchars($row['lunch'])."'
                                        data-dinner='".htmlspecialchars($row['dinner'])."'>Edit</span>
                                    &nbsp;
                                    <a href='mess-menu.php?delete_id={$row['id']}' onclick='return confirm(\"Are you sure?\");' class='badge bg-danger'>Delete</a>
                                </td>
                                </tr>";
                                $i++;
                            }
                        } 
                        ?>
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
    // Initialize DataTables
    var table = $('#menuTable').DataTable({
        responsive:true,
        pageLength:10,
        // Sort by Day (column 2) then Mess Name (column 1)
        order:[[2,'asc'],[1,'asc']] 
    });

    // Mess filter integration with DataTables
    $('#messFilter').on('change', function(){
        // Column index 1 is 'Mess Name'
        table.column(1).search(this.value).draw();
    });

    // Edit button click logic
    $('.editBtn').on('click', function(){
        // Populate the form fields with the row data
        $('#menu_id').val($(this).data('id'));
        $('#mess_name_input').val($(this).data('mess'));
        $('#day_name_input').val($(this).data('day'));
        $('#breakfast_input').val($(this).data('breakfast'));
        $('#lunch_input').val($(this).data('lunch'));
        $('#dinner_input').val($(this).data('dinner'));
        
        // Scroll to the top form for editing
        $('html,body').animate({scrollTop:0},500);
    });
});
</script>

<?php include 'includes/footer.php'; ?>