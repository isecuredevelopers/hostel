<?php
session_start();

// ✅ Access Control: Allow only admin, superadmin, warden
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array($_SESSION['ADMIN_ROLE'], ['admin', 'superadmin', 'warden'])) {
    header("Location: staff-login.php");
    exit();
}

include 'includes/config.php';
$page_title = "Room Change Requests | Dnyanashree Girls Hostel";
include 'includes/header.php';

$msg = "";
$alertType = "info";

// --- Handle Request Action (Approve or Reject) ---
if (isset($_GET['action']) && isset($_GET['request_id'])) {
    $request_id = filter_input(INPUT_GET, 'request_id', FILTER_VALIDATE_INT);
    $action = $_GET['action'];

    if (!$request_id || !in_array($action, ['approve', 'reject'])) {
        $msg = "Invalid request data.";
        $alertType = "danger";
    } else {
        $stmt = $conn->prepare("SELECT student_id, current_bed_id, requested_bed_id, status FROM room_change_requests WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $request = $result->fetch_assoc();
        $stmt->close();

        if ($request) {
            $student_id = intval($request['student_id']);
            $current_bed_id = intval($request['current_bed_id']);
            $requested_bed_id = intval($request['requested_bed_id']);

            if ($request['status'] !== 'Pending') {
                $msg = "This request has already been processed.";
                $alertType = "warning";
            } else {
                if ($action === 'approve') {
                    $stmt = $conn->prepare("SELECT status FROM beds WHERE id = ?");
                    $stmt->bind_param("i", $requested_bed_id);
                    $stmt->execute();
                    $bed_result = $stmt->get_result();
                    $bed = $bed_result->fetch_assoc();
                    $stmt->close();

                    if (!$bed) {
                        $msg = "Requested bed not found.";
                        $alertType = "danger";
                    } elseif ($bed['status'] !== 'Vacant') {
                        $msg = "Requested bed is not vacant. Cannot approve.";
                        $alertType = "danger";
                    } else {
                        $conn->begin_transaction();
                        try {
                            $stmt1 = $conn->prepare("UPDATE beds SET student_id=NULL, status='Vacant' WHERE id = ?");
                            $stmt1->bind_param("i", $current_bed_id);
                            $stmt1->execute();
                            $stmt1->close();

                            $stmt2 = $conn->prepare("UPDATE beds SET student_id=?, status='Occupied' WHERE id = ?");
                            $stmt2->bind_param("ii", $student_id, $requested_bed_id);
                            $stmt2->execute();
                            $stmt2->close();

                            $stmt3 = $conn->prepare("UPDATE room_change_requests SET status='Approved' WHERE id = ?");
                            $stmt3->bind_param("i", $request_id);
                            $stmt3->execute();
                            $stmt3->close();

                            $conn->commit();
                            $msg = "✅ Request approved successfully! Student moved to new bed.";
                            $alertType = "success";
                        } catch (Exception $e) {
                            $conn->rollback();
                            $msg = "❌ Database transaction failed. " . $e->getMessage();
                            $alertType = "danger";
                        }
                    }
                } elseif ($action === 'reject') {
                    $stmt = $conn->prepare("UPDATE room_change_requests SET status='Rejected' WHERE id = ?");
                    $stmt->bind_param("i", $request_id);
                    $stmt->execute();
                    $stmt->close();

                    $msg = "❌ Request rejected.";
                    $alertType = "danger";
                }
            }
        } else {
            $msg = "Request not found.";
            $alertType = "danger";
        }
    }

    $_SESSION['flash_msg'] = $msg;
    $_SESSION['alert_type'] = $alertType;
    header("Location: room-requests.php");
    exit();
}

if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $alertType = $_SESSION['alert_type'];
    unset($_SESSION['flash_msg'], $_SESSION['alert_type']);
}

$requests_query = $conn->query("
    SELECT rcr.*, 
           s.full_name AS student_name, 
           r1.room_no AS current_room_no, b1.bed_no AS current_bed_no, 
           r2.room_no AS requested_room_no, b2.bed_no AS requested_bed_no
    FROM room_change_requests rcr
    LEFT JOIN students s ON rcr.student_id = s.id
    LEFT JOIN beds b1 ON rcr.current_bed_id = b1.id
    LEFT JOIN rooms r1 ON b1.room_id = r1.id 
    LEFT JOIN beds b2 ON rcr.requested_bed_id = b2.id
    LEFT JOIN rooms r2 ON b2.room_id = r2.id
    ORDER BY rcr.created_at DESC
");

$requests = $requests_query ? $requests_query->fetch_all(MYSQLI_ASSOC) : [];
?>

<div class="container py-4">
    <div class="card shadow-sm rounded-4 p-4">
        <h4>Room Change Requests</h4>
        <?php if ($msg != ""): ?>
            <div class="alert alert-<?php echo $alertType; ?> my-3"><?php echo htmlspecialchars($msg); ?></div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mt-3">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th>Current Room/Bed</th>
                        <th>Requested Room/Bed</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $i = 1;
                    if (empty($requests)) {
                        echo '<tr><td colspan="7" class="text-center text-muted py-3">No room change requests found.</td></tr>';
                    }
                    foreach ($requests as $r) {
                        $current_bed_display = htmlspecialchars($r['current_room_no'] ?? 'N/A') . " / " . htmlspecialchars($r['current_bed_no'] ?? 'N/A');
                        $requested_bed_display = htmlspecialchars($r['requested_room_no'] ?? 'N/A') . " / " . htmlspecialchars($r['requested_bed_no'] ?? 'N/A');
                        $student_name_display = htmlspecialchars($r['student_name'] ?? 'Unknown Student');
                    ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><?php echo $student_name_display; ?></td>
                        <td><?php echo $current_bed_display; ?></td>
                        <td><?php echo $requested_bed_display; ?></td>
                        <td style="white-space:normal; max-width:250px;"><?php echo htmlspecialchars($r['reason']); ?></td>
                        <td>
                            <?php
                            $status_class = match ($r['status']) {
                                'Pending' => 'bg-warning',
                                'Approved' => 'bg-success',
                                default => 'bg-danger',
                            };
                            echo "<span class='badge {$status_class}'>" . htmlspecialchars($r['status']) . "</span>";
                            ?>
                        </td>
                        <td class="actions">
                            <?php if ($r['status'] == 'Pending') { ?>
                                <a href="?action=approve&request_id=<?php echo $r['id']; ?>" class="btn btn-sm btn-success confirm-action" data-action="Approve">Approve</a>
                                <a href="?action=reject&request_id=<?php echo $r['id']; ?>" class="btn btn-sm btn-danger confirm-action" data-action="Reject">Reject</a>
                            <?php } else { echo "-"; } ?>
                        </td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.btn-sm { padding:0.25rem 0.5rem; font-size:0.85rem; border-radius:8px; }
.card { transition:0.3s; }
.card:hover { transform:translateY(-3px); box-shadow:0 12px 35px rgba(0,0,0,0.12); }
@media (max-width: 767.98px) {
    .table-responsive thead { display: none; }
    .table-responsive td { display: block; width: 100%; }
    .table-responsive td[data-label]::before {
        content: attr(data-label) ": ";
        font-weight: 600;
        color: #333;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('.confirm-action').forEach(function(el){
        el.addEventListener('click', function(e){
            var action = this.getAttribute('data-action');
            if(!confirm(action + ' this room change request?')){
                e.preventDefault();
            }
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
