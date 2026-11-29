<?php
// staff-duty-roster.php
session_start();
include 'includes/config.php';

$page_title = "Staff Duty Roster | Dnyanashree Girls Hostel";

// 🔒 Security: Only Admin / Superadmin / Warden can access
$allowed_roles = ['admin','superadmin','warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$success_message = $error_message = "";

// 🕒 Shift Mapping
$shift_text_map = ['Day' => 1, 'Night' => 2];

// ✅ Update Roster
if (isset($_POST['update_roster'])) {
    $staff_id = intval($_POST['staff_id']);
    $shift = $_POST['duty_shift'] ?? 'Day';
    $block = $_POST['assigned_block'] ?? '';
    $today = date('Y-m-d');
    $shift_id = $shift_text_map[$shift] ?? 1;

    try {
        $conn->begin_transaction();

        // Update current staff info
        $stmt1 = $conn->prepare("UPDATE hostel_staff SET duty_shift=?, assigned_block=?, updated_at=NOW() WHERE id=?");
        $stmt1->bind_param("ssi", $shift, $block, $staff_id);
        $stmt1->execute();
        $stmt1->close();

        // Insert/Update into roster schedule
        $stmt2 = $conn->prepare("
            REPLACE INTO staff_roster_schedule (staff_id, roster_date, duty_shift, assigned_block, updated_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt2->bind_param("isii", $staff_id, $today, $shift_id, $block);
        $stmt2->execute();
        $stmt2->close();

        $conn->commit();
        $success_message = "✅ Duty updated successfully for today!";
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = "❌ Error: " . $e->getMessage();
    }
}

// 🧍 Fetch All Staff
$staff_list = [];
$res = $conn->query("SELECT id, name, designation, duty_shift, assigned_block FROM hostel_staff WHERE status='Active' ORDER BY name ASC");
while ($row = $res->fetch_assoc()) $staff_list[] = $row;

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <div class="d-flex justify-content-between align-items-center mt-3 mb-4">
                <h2><i class="bi bi-clipboard-check text-primary"></i> Staff Duty Roster</h2>
                <a href="staff-management.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Back to Dashboard
                </a>
            </div>

            <p class="text-muted mb-3">
                Manage who is on <strong>Day</strong> or <strong>Night</strong> duty and assign them to hostel blocks.
            </p>

            <?php if ($success_message): ?>
                <div class="alert alert-success"><?= $success_message ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-danger"><?= $error_message ?></div>
            <?php endif; ?>

            <div class="card shadow-sm p-4 mb-4 border-0">
                <h5 class="text-primary mb-3"><i class="bi bi-person-gear"></i> Update Current Assignments</h5>

                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle text-center">
                        <thead class="table-light">
                            <tr>
                                <th>Staff Name</th>
                                <th>Designation</th>
                                <th>Shift</th>
                                <th>Assigned Block</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($staff_list)): ?>
                                <?php foreach ($staff_list as $s): ?>
                                    <form method="POST">
                                        <tr>
                                            <td><?= htmlspecialchars($s['name']) ?></td>
                                            <td><?= htmlspecialchars($s['designation']) ?></td>
                                            <td>
                                                <select name="duty_shift" class="form-select form-select-sm">
                                                    <option value="Day" <?= $s['duty_shift']=='Day'?'selected':'' ?>>Day</option>
                                                    <option value="Night" <?= $s['duty_shift']=='Night'?'selected':'' ?>>Night</option>
                                                </select>
                                            </td>
                                            <td>
                                                <input type="text" name="assigned_block" class="form-control form-control-sm"
                                                    placeholder="e.g. Block A"
                                                    value="<?= htmlspecialchars($s['assigned_block']) ?>">
                                            </td>
                                            <td>
                                                <input type="hidden" name="staff_id" value="<?= $s['id'] ?>">
                                                <button type="submit" name="update_roster" class="btn btn-sm btn-success w-100">
                                                    <i class="bi bi-save"></i> Save
                                                </button>
                                            </td>
                                        </tr>
                                    </form>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="text-center text-muted">No active staff found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card shadow-sm p-4 mb-4 border-0">
                <h5 class="text-primary mb-3"><i class="bi bi-calendar3"></i> Monthly Duty Calendar</h5>
                <p class="text-muted mb-3">See all staff duty assignments for the month.</p>
                <div id="calendar"></div>
            </div>

        </main>
    </div>
</div>

<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/main.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/main.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const calendarEl = document.getElementById('calendar');
    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        height: 'auto',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: ''
        },
        events: 'staff-roster-events.php',
        eventColor: '#0d6efd',
        displayEventTime: false
    });
    calendar.render();
});
</script>

<?php include 'includes/footer.php'; ?>
