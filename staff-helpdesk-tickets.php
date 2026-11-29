<?php
session_start();
include 'includes/config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Security check
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), array_map('strtolower', $allowed_roles))) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Staff Helpdesk Tickets | Dnyanashree Girls Hostel";
$success_message = $error_message = "";

// Handle Resolve Action
if (!empty($_POST['resolve_ticket_id'])) {
    $ticket_id = intval($_POST['resolve_ticket_id']);
    $resolution_details = trim($_POST['resolution_details'] ?? '');
    $resolved_by = intval($_SESSION['ADMIN_ID']);

    if ($ticket_id > 0 && $resolution_details !== '') {
        $stmt = $conn->prepare("UPDATE staff_complaints SET status='Resolved', resolved_by=?, resolution_details=? WHERE ticket_id=?");
        if ($stmt) {
            $stmt->bind_param('isi', $resolved_by, $resolution_details, $ticket_id);
            if ($stmt->execute()) {
                $success_message = "Ticket #$ticket_id marked as resolved.";
            } else {
                $error_message = "Error updating ticket: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $error_message = "Database error: " . $conn->error;
        }
    } else {
        $error_message = "Please provide resolution details.";
    }
}

// Fetch Tickets
$tickets = [];
$q = "
    SELECT sc.*, hs.name AS staff_name, u.name AS resolver_name
    FROM staff_complaints sc
    JOIN hostel_staff hs ON hs.id = sc.staff_id
    LEFT JOIN users u ON u.id = sc.resolved_by
    ORDER BY sc.created_at DESC
";
$res = $conn->query($q);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $tickets[] = $row;
    }
} else {
    $error_message = "Failed to fetch tickets: " . $conn->error;
}

include 'includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">
            <h2 class="mb-4 text-primary">Staff Helpdesk Tickets <i class="bi bi-ticket-detailed"></i></h2>

            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show"><?php echo htmlspecialchars($success_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show"><?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm p-3 mb-4">
                <div class="table-responsive">
                    <table id="ticketsTable" class="table table-striped table-bordered table-hover align-middle">
                        <thead class="table-dark text-center">
                            <tr>
                                <th>Ticket ID</th>
                                <th>Staff Name</th>
                                <th>Subject</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Created At</th>
                                <th>Resolved By</th>
                                <th>Resolution Details</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!empty($tickets)): ?>
                            <?php foreach ($tickets as $t): ?>
                                <tr>
                                    <td class="text-center"><?php echo intval($t['ticket_id']); ?></td>
                                    <td><?php echo htmlspecialchars($t['staff_name']); ?></td>
                                    <td><?php echo htmlspecialchars($t['subject']); ?></td>
                                    <td class="text-center">
                                        <?php
                                        $priority_badge = 'secondary';
                                        if ($t['priority'] === 'High') $priority_badge = 'danger';
                                        elseif ($t['priority'] === 'Medium') $priority_badge = 'warning';
                                        elseif ($t['priority'] === 'Low') $priority_badge = 'success';
                                        ?>
                                        <span class="badge bg-<?php echo $priority_badge; ?>"><?php echo htmlspecialchars($t['priority']); ?></span>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($t['status'] === 'Resolved'): ?>
                                            <span class="badge bg-success">Resolved</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center"><?php echo date('d-M-Y H:i', strtotime($t['created_at'])); ?></td>
                                    <td><?php echo htmlspecialchars($t['resolver_name'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($t['resolution_details'] ?? '-'); ?></td>
                                    <td class="text-center">
                                        <?php if ($t['status'] !== 'Resolved'): ?>
                                            <button class="btn btn-sm btn-success mb-1" data-bs-toggle="modal" data-bs-target="#resolveModal<?php echo $t['ticket_id']; ?>">
                                                <i class="bi bi-check-circle"></i> Resolve
                                            </button>

                                            <!-- Resolve Modal -->
                                            <div class="modal fade" id="resolveModal<?php echo $t['ticket_id']; ?>" tabindex="-1">
                                              <div class="modal-dialog">
                                                <form method="POST">
                                                  <div class="modal-content">
                                                    <div class="modal-header">
                                                      <h5 class="modal-title">Resolve Ticket #<?php echo $t['ticket_id']; ?></h5>
                                                      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <input type="hidden" name="resolve_ticket_id" value="<?php echo $t['ticket_id']; ?>">
                                                        <div class="mb-3">
                                                            <label>Resolution Details</label>
                                                            <textarea name="resolution_details" class="form-control" rows="3" required></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                      <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                      <button type="submit" class="btn btn-success">Mark as Resolved</button>
                                                    </div>
                                                  </div>
                                                </form>
                                              </div>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">No actions</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <?php for ($i=0;$i<9;$i++): ?>
                                    <td class="text-center">-</td>
                                <?php endfor; ?>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- DataTables CSS/JS -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

<script>
$(document).ready(function() {
    $('#ticketsTable').DataTable({
        dom: 'Bfrtip',
        buttons: ['copy','csv','excel','pdf','print'],
        pageLength: 25,
        responsive: true
    });
});
</script>

<?php include 'includes/footer.php'; ?>
