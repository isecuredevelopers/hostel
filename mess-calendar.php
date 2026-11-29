<?php
session_start();
include 'includes/config.php';

// --- Access Control: Allow only specific roles ---
$allowed_roles = ['admin', 'superadmin', 'warden'];

if (
    !isset($_SESSION['ADMIN_ID']) || 
    !isset($_SESSION['ADMIN_ROLE']) || 
    !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)
) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Mess Calendar & Attendance | Dnyanashree Girls Hostel";

// --- Initialization and Default Values ---
$selected_date = $_GET['date'] ?? date('Y-m-d');
$selected_mess_id = $_GET['mess_id'] ?? null;

$message = "";
$message_type = "";

// 1. Fetch active Mess List
$mess_list_sql = "SELECT id, mess_name FROM mess_list WHERE status = 'active' ORDER BY mess_name";
$mess_list_res = $conn->query($mess_list_sql);
$active_messes = [];

if ($mess_list_res) {
    while ($row = $mess_list_res->fetch_assoc()) {
        $active_messes[$row['id']] = htmlspecialchars($row['mess_name']);
    }
    // Release the result set memory immediately
    $mess_list_res->free(); 
    unset($mess_list_res);
}

// Set default mess if none is selected
if (empty($selected_mess_id) && !empty($active_messes)) {
    $selected_mess_id = array_key_first($active_messes);
}

$current_mess_name = $active_messes[$selected_mess_id] ?? "Select Mess";

/* -------------------------------------------------------------------------- */
/* ## Attendance Submission Logic (POST Request)                              */
/* -------------------------------------------------------------------------- */

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_attendance'])) {
    $attendance_data = $_POST['attendance'] ?? [];
    $date_to_record = $_POST['record_date'] ?? date('Y-m-d');
    $mess_id_to_record = $_POST['record_mess_id'] ?? 0;
    $recorded_by = $_SESSION['ADMIN_ID'] ?? NULL; 

    if (empty($attendance_data) || $mess_id_to_record == 0) {
        $message = "Error: No attendance data received or Mess ID is missing.";
        $message_type = "danger";
    } else {
        $conn->begin_transaction();
        
        // UPSERT query to insert new records or update existing ones
        $upsert_sql = "
            INSERT INTO mess_attendance (allocation_id, record_date, meal_type, status, recorded_by) 
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            status=VALUES(status), recorded_by=VALUES(recorded_by), recorded_at=CURRENT_TIMESTAMP()
        ";
        $stmt_upsert = $conn->prepare($upsert_sql);

        if ($stmt_upsert) {
            try {
                foreach ($attendance_data as $allocation_id => $meals) {
                    $allocation_id = intval($allocation_id);
                    if ($allocation_id <= 0) continue; 

                    $meal_types = ['B', 'L', 'D'];
                    
                    foreach ($meal_types as $meal) {
                        // Status is 'P' (Present) if checked, 'A' (Absent) otherwise
                        $status = (isset($meals[$meal]) && $meals[$meal] == 'P') ? 'P' : 'A';
                        
                        // Bind parameters: i (int), s (string), s (string), s (string), i (int)
                        $stmt_upsert->bind_param("isssi", $allocation_id, $date_to_record, $meal, $status, $recorded_by);
                        $stmt_upsert->execute();
                    }
                }
                
                $conn->commit();
                $message = "Attendance successfully updated for **" . count($attendance_data) . " students** on **" . htmlspecialchars($date_to_record) . "** at **" . ($active_messes[$mess_id_to_record] ?? 'Selected Mess') . "**.";
                $message_type = "success";
                
            } catch (Exception $e) {
                $conn->rollback();
                $message = "Database Error: " . $e->getMessage();
                $message_type = "danger";
            }
            $stmt_upsert->close();
        } else {
            $message = "Database error preparing statement: " . $conn->error;
            $message_type = "danger";
        }
    }
}


/* -------------------------------------------------------------------------- */
/* ## Data Fetching for Display                                              */
/* -------------------------------------------------------------------------- */

$daily_menu = [
    'breakfast' => 'N/A',
    'lunch' => 'N/A',
    'dinner' => 'N/A'
];
$student_list = [];
$attendance_records = [];
// Initialize result variables for later cleanup
$menu_result = null; 
$att_result = null; 

if ($selected_mess_id) {
    // 2. Fetch Menu for the selected date
    $day_name = date('l', strtotime($selected_date)); 
    
    $menu_sql = "SELECT breakfast, lunch, dinner FROM mess_menu WHERE mess_name = ? AND day_name = ?";
    $stmt_menu = $conn->prepare($menu_sql);
    if ($stmt_menu && $stmt_menu->bind_param("ss", $current_mess_name, $day_name) && $stmt_menu->execute()) {
        $menu_result = $stmt_menu->get_result();
        if ($menu_row = $menu_result->fetch_assoc()) {
            $daily_menu = $menu_row;
        }
        $stmt_menu->close();
        // The menu_result is needed for cleanup later
    }
    
    // 3. Fetch Active Students in the selected mess
    $students_sql = "
        SELECT 
            s.id AS student_id,
            s.full_name,
            s.application_no,
            ma.id AS allocation_id
        FROM mess_allocations ma
        JOIN students s ON s.id = ma.student_id
        WHERE ma.mess_id = ? AND ma.status = 'active'
        ORDER BY s.full_name
    ";
    $stmt_students = $conn->prepare($students_sql);
    if ($stmt_students && $stmt_students->bind_param("i", $selected_mess_id) && $stmt_students->execute()) {
        $student_list = $stmt_students->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_students->close();
    }
    
    // 4. Fetch Existing Attendance
    if (!empty($student_list)) {
        $allocation_ids = array_column($student_list, 'allocation_id');
        $id_placeholders = implode(',', array_fill(0, count($allocation_ids), '?'));

        $attendance_sql = "
            SELECT allocation_id, meal_type, status 
            FROM mess_attendance 
            WHERE allocation_id IN ($id_placeholders) AND record_date = ?
        ";
        
        $stmt_att = $conn->prepare($attendance_sql);
        
        if ($stmt_att) {
            $types = str_repeat('i', count($allocation_ids)) . 's';
            $params = array_merge($allocation_ids, [$selected_date]);
            
            // Prepare for dynamic bind_param using references
            $bind_params = [];
            $bind_params[] = &$types;
            for ($k = 0; $k < count($params); $k++) {
                $bind_params[] = &$params[$k];
            }
            
            call_user_func_array([$stmt_att, 'bind_param'], $bind_params);
            
            if ($stmt_att->execute()) {
                $att_result = $stmt_att->get_result();
                while ($row = $att_result->fetch_assoc()) {
                    // Structure: attendance_records[allocation_id][meal_type] = status
                    $attendance_records[$row['allocation_id']][$row['meal_type']] = $row['status'];
                }
            }
            $stmt_att->close();
            // The att_result is needed for cleanup later
        }
    }
}


include 'includes/header.php'; // Includes opening HTML/Body tags and admin sidebar
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>
/* Custom style for layout and table */
html, body { height: 100%; margin:0; }
.content-area {
    min-height: calc(100vh - 70px);
    margin-left: var(--sidebar-current-width, 260px); 
    padding: 40px 30px 20px 30px;
    max-width: calc(100% - var(--sidebar-current-width, 260px));
    box-sizing: border-box;
}
@media (max-width: 768px){
    .content-area { margin-left:0 !important; max-width:100% !important; width:100% !important; padding:80px 16px 90px 16px; }
}
.attendance-header {
    font-size: 0.9rem;
    font-weight: 600;
}
.attendance-checkbox {
    width: 20px;
    height: 20px;
    cursor: pointer;
}
</style>

<div class="content-area">
    <div class="card shadow">
        <div class="card-body">
            <h2 class="fw-bold text-center mb-4"><i class="bi bi-calendar-check-fill text-info me-2"></i> Mess Activity & Attendance</h2>
            
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <?= $message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="p-3 mb-4 border rounded bg-light">
                <form method="GET" action="" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label for="date-selector" class="form-label">Select Date</label>
                        <input type="date" class="form-control" id="date-selector" name="date" 
                                value="<?= htmlspecialchars($selected_date) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="mess-selector" class="form-label">Select Mess Service</label>
                        <select class="form-select" id="mess-selector" name="mess_id" required>
                            <option value="">Choose Mess...</option>
                            <?php foreach ($active_messes as $id => $name): ?>
                                <option value="<?= $id ?>" <?= (intval($selected_mess_id) == $id) ? 'selected' : '' ?>>
                                    <?= $name ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-search"></i> Show Details
                        </button>
                    </div>
                </form>
            </div>
            
            <?php if ($selected_mess_id && !empty($student_list)): ?>
            
                <h4 class="mt-4 mb-3 text-secondary">
                    <i class="bi bi-geo-alt-fill"></i> Current Mess: <span class="text-primary"><?= htmlspecialchars($current_mess_name) ?></span> 
                    <span class="ms-3 badge bg-info">Day: <?= date('l, d M Y', strtotime($selected_date)) ?></span>
                </h4>
                
                <div class="row mb-4">
                    <div class="col-md-12">
                        <div class="card border-info">
                            <div class="card-header bg-info text-white fw-bold"><i class="bi bi-journal-text"></i> Today's Menu (<?= date('l', strtotime($selected_date)) ?>)</div>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item"><strong>Breakfast:</strong> <?= htmlspecialchars($daily_menu['breakfast']) ?></li>
                                <li class="list-group-item"><strong>Lunch:</strong> <?= htmlspecialchars($daily_menu['lunch']) ?></li>
                                <li class="list-group-item"><strong>Dinner:</strong> <?= htmlspecialchars($daily_menu['dinner']) ?></li>
                            </ul>
                        </div>
                    </div>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="record_date" value="<?= htmlspecialchars($selected_date) ?>">
                    <input type="hidden" name="record_mess_id" value="<?= htmlspecialchars($selected_mess_id) ?>">

                    <h4 class="mt-4 mb-3 text-success"><i class="bi bi-list-check"></i> Daily Attendance for Students (Check for Present)</h4>
                    
                    <div class="table-responsive">
                        <table id="attendanceTable" class="table table-striped table-hover align-middle mb-0 w-100">
                            <thead class="table-dark">
                                <tr>
                                    <th>#</th>
                                    <th>Student Name (Allocation ID)</th>
                                    <th class="attendance-header text-center">Breakfast (B)</th>
                                    <th class="attendance-header text-center">Lunch (L)</th>
                                    <th class="attendance-header text-center">Dinner (D)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if(!empty($student_list)):
                                    $i=1;
                                    foreach($student_list as $s):
                                        $alloc_id = $s['allocation_id'];
                                        // Check existing status or default to Absent ('A')
                                        $b_status = $attendance_records[$alloc_id]['B'] ?? 'A';
                                        $l_status = $attendance_records[$alloc_id]['L'] ?? 'A';
                                        $d_status = $attendance_records[$alloc_id]['D'] ?? 'A';
                                        
                                        $b_checked = ($b_status == 'P') ? 'checked' : '';
                                        $l_checked = ($l_status == 'P') ? 'checked' : '';
                                        $d_checked = ($d_status == 'P') ? 'checked' : '';
                                ?>
                                    <tr>
                                        <td><?= $i ?></td>
                                        <td>
                                            <?= htmlspecialchars($s['full_name']) ?>
                                            <small class="text-muted d-block">Alloc ID: <?= $alloc_id ?></small>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input attendance-checkbox" 
                                                     id="B-<?= $alloc_id ?>" name="attendance[<?= $alloc_id ?>][B]" value="P" <?= $b_checked ?>>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input attendance-checkbox" 
                                                     id="L-<?= $alloc_id ?>" name="attendance[<?= $alloc_id ?>][L]" value="P" <?= $l_checked ?>>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input attendance-checkbox" 
                                                     id="D-<?= $alloc_id ?>" name="attendance[<?= $alloc_id ?>][D]" value="P" <?= $d_checked ?>>
                                        </td>
                                    </tr>
                                <?php
                                        $i++;
                                    endforeach;
                                else:
                                ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-danger">No active students found for this Mess.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="mt-4 text-center">
                        <button type="submit" name="submit_attendance" class="btn btn-success btn-lg">
                            <i class="bi bi-save-fill"></i> Save Daily Attendance
                        </button>
                    </div>
                </form>

            <?php elseif ($selected_mess_id && empty($student_list)): ?>
                <div class="alert alert-warning text-center mt-4">
                    <i class="bi bi-exclamation-triangle-fill"></i> No active students are currently allocated to **<?= htmlspecialchars($current_mess_name) ?>**.
                </div>
            <?php else: ?>
                <div class="alert alert-info text-center mt-4">
                    <i class="bi bi-info-circle-fill"></i> Please select a **Date** and a **Mess Service** from the panel above to view the menu and record attendance.
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<div class="footer-fixed">
    <?php include 'includes/footer.php'; ?>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

<script>
$(document).ready(function(){
    // Initialize DataTables for the attendance list
    $('#attendanceTable').DataTable({
        dom: 'Bfrtip',
        buttons: [
            {
                extend: 'excel',
                title: 'Mess Attendance - <?= htmlspecialchars($current_mess_name) ?> (<?= htmlspecialchars($selected_date) ?>)',
                exportOptions: { columns: [0, 1, 2, 3, 4] } 
            },
            'print'
        ],
        paging: true,
        ordering: true,
        responsive: true,
        scrollX: false,
        columnDefs: [
            { targets: [2, 3, 4], orderable: false, searchable: false, className: 'text-center' }
        ]
    });
});
</script>

<?php 
// **Database Cleanup:** Safely free result sets if they exist and are mysqli_result objects
if (isset($menu_result) && $menu_result instanceof mysqli_result) $menu_result->free(); 
if (isset($att_result) && $att_result instanceof mysqli_result) $att_result->free(); 
?>