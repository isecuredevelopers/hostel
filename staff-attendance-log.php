<?php
session_start();
include 'includes/config.php';

// 🔒 Security: Only admin/superadmin
$allowed_roles = ['admin', 'superadmin'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Daily Attendance Log | Dnyanashree Girls Hostel";

$success_message = $error_message = "";
$today = date('Y-m-d');

// ✅ Handle today's attendance submission
if (isset($_POST['save_all_attendance']) && !empty($_POST['attendance'])) {
    foreach ($_POST['attendance'] as $staff_id => $data) {
        $status = $data['status'] ?? 'Absent';
        $in_time = !empty($data['in_time']) ? $data['in_time'] : NULL;
        $out_time = !empty($data['out_time']) ? $data['out_time'] : NULL;

        $check = $conn->prepare("SELECT attendance_id FROM staff_attendance WHERE staff_id=? AND attendance_date=?");
        $check->bind_param("is", $staff_id, $today);
        $check->execute();
        $res = $check->get_result();

        if ($res->num_rows > 0) {
            $update = $conn->prepare("UPDATE staff_attendance SET status=?, in_time=?, out_time=? WHERE staff_id=? AND attendance_date=?");
            $update->bind_param("sssds", $status, $in_time, $out_time, $staff_id, $today);
            $update->execute();
        } else {
            $insert = $conn->prepare("INSERT INTO staff_attendance (staff_id, attendance_date, in_time, out_time, status) VALUES (?,?,?,?,?)");
            $insert->bind_param("dssss", $staff_id, $today, $in_time, $out_time, $status);
            $insert->execute();
        }
    }
    $success_message = "✅ Attendance successfully saved for " . date("F d, Y");
} elseif (isset($_POST['save_all_attendance'])) {
    $error_message = "⚠️ No attendance data submitted.";
}

// Fetch active staff for today's attendance
$staff_data = [];
$query = "
    SELECT hs.id, hs.name, hs.designation,
           sa.status, sa.in_time, sa.out_time
    FROM hostel_staff hs
    LEFT JOIN staff_attendance sa 
           ON sa.staff_id = hs.id 
          AND sa.attendance_date = ?
    WHERE hs.status = 'Active'
    ORDER BY hs.name ASC
";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $today);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $staff_data[$row['id']] = $row;

// ---------- Attendance History Fetch ----------
$history_from = $_GET['from_date'] ?? date('Y-m-01'); // default start of month
$history_to   = $_GET['to_date'] ?? date('Y-m-d');     // default today

$history_stmt = $conn->prepare("
    SELECT sa.attendance_date, hs.name, hs.designation, sa.status, sa.in_time, sa.out_time
    FROM staff_attendance sa
    JOIN hostel_staff hs ON sa.staff_id = hs.id
    WHERE sa.attendance_date BETWEEN ? AND ?
    ORDER BY sa.attendance_date DESC, hs.name ASC
");
$history_stmt->bind_param("ss", $history_from, $history_to);
$history_stmt->execute();
$history_res = $history_stmt->get_result();
$history_records = $history_res->fetch_all(MYSQLI_ASSOC);

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <!-- Welcome Card -->
            <div class="welcome-card">
                <h2>Daily Staff Attendance Log <i class="bi bi-calendar-check"></i></h2>
                <p class="text-muted">Mark attendance for today: <b><?= date('F d, Y') ?></b></p>
            </div>

            <!-- Alerts -->
            <?php if ($success_message): ?>
                <div class="alert alert-success"><?= $success_message ?></div>
            <?php elseif ($error_message): ?>
                <div class="alert alert-danger"><?= $error_message ?></div>
            <?php endif; ?>

            <!-- Attendance Form Card -->
            <div class="card shadow-sm p-4 mb-4">
                <form method="POST">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>Staff Name</th>
                                    <th>Designation</th>
                                    <th>Status</th>
                                    <th>In Time</th>
                                    <th>Out Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(!empty($staff_data)): ?>
                                    <?php foreach($staff_data as $id => $data): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($data['name']) ?></td>
                                            <td><?= htmlspecialchars($data['designation']) ?></td>
                                            <td>
                                                <select name="attendance[<?= $id ?>][status]" class="form-select form-select-sm">
                                                    <option value="Present" <?= ($data['status']=='Present')?'selected':'' ?>>Present</option>
                                                    <option value="Absent" <?= ($data['status']=='Absent')?'selected':'' ?>>Absent</option>
                                                    <option value="Leave" <?= ($data['status']=='Leave')?'selected':'' ?>>On Leave</option>
                                                </select>
                                            </td>
                                            <td><input type="time" name="attendance[<?= $id ?>][in_time]" class="form-control form-control-sm" value="<?= $data['in_time'] ?>"></td>
                                            <td><input type="time" name="attendance[<?= $id ?>][out_time]" class="form-control form-control-sm" value="<?= $data['out_time'] ?>"></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="5" class="text-center text-muted">No staff available.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <button type="submit" name="save_all_attendance" class="btn btn-success btn-lg mt-3">
                        <i class="bi bi-save"></i> Save / Update Today's Attendance
                    </button>
                </form>
            </div>

            <!-- Attendance History Card -->
            <div class="card shadow-sm p-4 mt-4">
                <h4>📅 Attendance History</h4>
                <form class="row g-3 mb-3" method="GET">
                    <div class="col-md-4">
                        <label class="form-label">From</label>
                        <input type="date" class="form-control" name="from_date" value="<?= htmlspecialchars($history_from) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">To</label>
                        <input type="date" class="form-control" name="to_date" value="<?= htmlspecialchars($history_to) ?>">
                    </div>
                    <div class="col-md-4 align-self-end">
                        <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-search"></i> Search</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Date</th>
                                <th>Staff Name</th>
                                <th>Designation</th>
                                <th>Status</th>
                                <th>In Time</th>
                                <th>Out Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($history_records)): ?>
                                <tr><td colspan="6" class="text-center text-muted">No records found for selected dates.</td></tr>
                            <?php else: ?>
                                <?php foreach($history_records as $rec): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($rec['attendance_date']) ?></td>
                                        <td><?= htmlspecialchars($rec['name']) ?></td>
                                        <td><?= htmlspecialchars($rec['designation']) ?></td>
                                        <td><?= htmlspecialchars($rec['status']) ?></td>
                                        <td><?= htmlspecialchars($rec['in_time']) ?></td>
                                        <td><?= htmlspecialchars($rec['out_time']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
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
