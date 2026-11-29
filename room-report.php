<?php
session_start();
// Access Control Check
if(!isset($_SESSION['user_role']) || $_SESSION['user_role'] != 'admin'){
    header("Location: staff-login.php");
    exit();
}

include 'includes/config.php';
$page_title = "Room Report | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- 1. Input Validation and Sanitization (Critical Security Fix) ---
$room_id = filter_input(INPUT_GET, 'room_id', FILTER_VALIDATE_INT);

// --- 2. Fetch Room Details Securely ---
$room = null;
if ($room_id) {
    // Use Prepared Statement
    $stmt = $conn->prepare("SELECT * FROM rooms WHERE id = ?");
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $room = $result->fetch_assoc();
    $stmt->close();
}

// Check if room was found
if (!$room) {
    echo '<div class="container py-5"><div class="alert alert-danger text-center">❌ Error: Invalid or missing Room ID.</div></div>';
    include 'includes/footer.php';
    exit();
}

// --- 3. Fetch Bed/Student Details Securely (Critical Security Fix) ---
$beds = [];
// Use Prepared Statement
$stmt = $conn->prepare("
    SELECT b.*, s.full_name as student_name, s.application_no
    FROM beds b 
    LEFT JOIN students s ON b.student_id = s.id
    WHERE b.room_id = ?
    ORDER BY b.bed_no ASC
");
$stmt->bind_param("i", $room_id);
$stmt->execute();
$beds = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$occupied_count = array_sum(array_map(fn($b) => $b['status'] == 'Occupied', $beds));
$vacant_count = $room['capacity'] - $occupied_count;

?>

<div class="container py-4">
    <div class="card shadow-sm rounded-4 p-4">
        
        <h4 class="mb-3">Room Report - **<?php echo htmlspecialchars($room['room_no'] ?? 'N/A') . ' (' . htmlspecialchars($room['name'] ?? 'N/A') . ')'; ?>**</h4>
        
        <div class="mb-4 p-3 bg-light rounded">
            <div class="row">
                <div class="col-6 col-md-3"><strong>Floor:</strong> <?php echo htmlspecialchars($room['floor'] ?? '-'); ?></div>
                <div class="col-6 col-md-3"><strong>Capacity:</strong> <?php echo htmlspecialchars($room['capacity'] ?? 0); ?></div>
                <div class="col-6 col-md-3 text-success"><strong>Vacant Beds:</strong> <?php echo $vacant_count; ?></div>
                <div class="col-6 col-md-3 text-danger"><strong>Occupied Beds:</strong> <?php echo $occupied_count; ?></div>
            </div>
        </div>

        <style>
            /* mobile card spacing */
            .bed-card { border:1px solid #e9ecef; padding:0.75rem; border-radius:.5rem; margin-bottom:.75rem; }
            .bed-label { font-weight:600; margin-right:0.5rem; }
            .status-occupied { color:#dc3545; font-weight:600; }
            .status-vacant { color:#28a745; font-weight:600; }
            /* ensure long names wrap */
            .text-break-me { word-break: break-word; white-space: normal; }
        </style>

        <div class="table-responsive d-none d-sm-block mt-3">
            <?php if (empty($beds)): ?>
                <div class="alert alert-warning text-center">No beds have been configured for this room.</div>
            <?php else: ?>
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Bed No.</th>
                        <th>Bed Type</th>
                        <th>Student Name</th>
                        <th>Application No.</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i=1; foreach($beds as $b){ ?>
                    <tr>
                        <td><?php echo htmlspecialchars($b['bed_no'] ?? $i); ?></td>
                        <td class="text-break-me"><?php echo htmlspecialchars($b['bed_type'] ?? '-'); ?></td>
                        <td class="text-break-me"><?php echo htmlspecialchars($b['student_name'] ?? "-"); ?></td>
                        <td><?php echo htmlspecialchars($b['application_no'] ?? "-"); ?></td>
                        <td class="<?php echo ($b['status']=='Occupied' ? 'text-danger' : 'text-success'); ?>">
                            <?php echo htmlspecialchars($b['status'] ?? 'N/A'); ?>
                        </td>
                    </tr>
                    <?php $i++; } ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <div class="d-block d-sm-none mt-3">
            <?php if(empty($beds)){ ?>
                <div class="text-muted text-center">No beds found for this room.</div>
            <?php } else { $i=1; foreach($beds as $b){ 
                $isOccupied = ($b['status'] === 'Occupied');
            ?>
            <div class="bed-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div>
                            <span class="bed-label">Bed <?php echo htmlspecialchars($b['bed_no'] ?? $i); ?>:</span>
                            <span class="text-break-me"><?php echo htmlspecialchars($b['bed_type'] ?? '-'); ?></span>
                        </div>
                        <div class="text-muted small mt-1">Student: <span class="text-break-me"><?php echo htmlspecialchars($b['student_name'] ?? "-"); ?></span></div>
                        <div class="text-muted small">App No: <span class="text-break-me"><?php echo htmlspecialchars($b['application_no'] ?? "-"); ?></span></div>
                    </div>
                    <div class="text-end">
                        <div class="<?php echo $isOccupied ? 'status-occupied' : 'status-vacant'; ?>">
                            <?php echo htmlspecialchars($b['status'] ?? 'N/A'); ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php $i++; } } ?>
        </div>

    </div>
</div>

<?php include 'includes/footer.php'; ?>