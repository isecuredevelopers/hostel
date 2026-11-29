<?php
session_start();
include 'includes/config.php';

// 🔒 Role access
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "View Ticket | Dnyanashree Girls Hostel";
$ticket_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$success = $error = "";

// 🧾 Fetch ticket details
$sql = "
    SELECT sc.*, hs.name AS staff_name, hs.designation, hs.mobile, hs.email 
    FROM staff_complaints sc
    LEFT JOIN hostel_staff hs ON sc.staff_id = hs.id
    WHERE sc.ticket_id = ?
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $ticket_id);
$stmt->execute();
$result = $stmt->get_result();
$ticket = $result->fetch_assoc();

if (!$ticket) {
    die("<div class='alert alert-danger m-5 text-center'>Ticket not found!</div>");
}

// 💬 Handle reply or status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reply'])) {
    $reply = trim($_POST['reply_message']);
    $status = $_POST['status'];
    $resolved_by = $_SESSION['ADMIN_ROLE'];
    $admin_name = $_SESSION['ADMIN_ROLE'] . ' (' . $_SESSION['ADMIN_ID'] . ')';

    if ($reply != "") {
        // Save to replies table (optional — if you have one)
        $conn->query("CREATE TABLE IF NOT EXISTS staff_ticket_replies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT,
            reply_by VARCHAR(100),
            message TEXT,
            reply_date DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $stmt2 = $conn->prepare("INSERT INTO staff_ticket_replies (ticket_id, reply_by, message) VALUES (?, ?, ?)");
        $stmt2->bind_param("iss", $ticket_id, $admin_name, $reply);
        $stmt2->execute();
    }

    // Update ticket status
    $stmt3 = $conn->prepare("UPDATE staff_complaints SET status=?, resolved_by=?, updated_at=NOW() WHERE ticket_id=?");
    $stmt3->bind_param("ssi", $status, $resolved_by, $ticket_id);

    if ($stmt3->execute()) {
        $success = "Ticket updated successfully!";
    } else {
        $error = "Error updating ticket: " . $conn->error;
    }

    // Refresh ticket data
    header("Location: ticket-view.php?id=" . $ticket_id . "&msg=updated");
    exit();
}

// Fetch all replies for this ticket
$replies = $conn->query("SELECT * FROM staff_ticket_replies WHERE ticket_id=$ticket_id ORDER BY reply_date ASC");

include 'includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-10 offset-md-1">

            <a href="staff-helpdesk-tickets.php" class="btn btn-secondary mb-3">
                <i class="bi bi-arrow-left-circle"></i> Back to Tickets
            </a>

            <div class="card shadow-sm mb-4">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <h4 class="mb-0">Ticket #<?php echo $ticket['ticket_id']; ?> - <?php echo htmlspecialchars($ticket['subject']); ?></h4>
                    <span class="badge 
                        <?php 
                            echo ($ticket['status'] == 'Open') ? 'bg-danger' : 
                                 (($ticket['status'] == 'In Progress') ? 'bg-warning text-dark' : 'bg-success'); 
                        ?>">
                        <?php echo $ticket['status']; ?>
                    </span>
                </div>
                <div class="card-body">
                    <p><strong>Priority:</strong> 
                        <span class="badge 
                            <?php echo ($ticket['priority'] == 'High') ? 'bg-danger' : 
                                         (($ticket['priority'] == 'Medium') ? 'bg-warning text-dark' : 'bg-success'); ?>">
                            <?php echo $ticket['priority']; ?>
                        </span>
                    </p>
                    <p><strong>Reported By:</strong> <?php echo htmlspecialchars($ticket['staff_name']); ?> (<?php echo $ticket['designation']; ?>)</p>
                    <p><strong>Contact:</strong> <?php echo $ticket['mobile']; ?> | <?php echo $ticket['email']; ?></p>
                    <p><strong>Date Reported:</strong> <?php echo date('d M Y, h:i A', strtotime($ticket['created_at'])); ?></p>
                    <hr>
                    <p><strong>Description:</strong></p>
                    <p class="border p-3 bg-light rounded"><?php echo nl2br(htmlspecialchars($ticket['description'])); ?></p>
                </div>
            </div>

            <!-- 💬 Replies Section -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Replies / Updates</h5>
                </div>
                <div class="card-body" style="max-height: 300px; overflow-y: auto;">
                    <?php if ($replies->num_rows > 0): ?>
                        <?php while ($r = $replies->fetch_assoc()): ?>
                            <div class="border rounded p-2 mb-2 bg-light">
                                <small class="text-muted d-block mb-1">
                                    <i class="bi bi-person-circle"></i> 
                                    <?php echo htmlspecialchars($r['reply_by']); ?> 
                                    | <?php echo date('d M Y, h:i A', strtotime($r['reply_date'])); ?>
                                </small>
                                <p class="mb-0"><?php echo nl2br(htmlspecialchars($r['message'])); ?></p>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="text-muted text-center">No replies yet.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 📝 Reply Form -->
            <div class="card shadow-sm mb-5">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-reply-fill"></i> Reply / Update Ticket</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label for="reply_message" class="form-label">Your Reply</label>
                            <textarea name="reply_message" id="reply_message" rows="3" class="form-control" placeholder="Type your reply..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Update Status</label>
                            <select name="status" class="form-select">
                                <option value="Open" <?php if ($ticket['status']=='Open') echo 'selected'; ?>>Open</option>
                                <option value="In Progress" <?php if ($ticket['status']=='In Progress') echo 'selected'; ?>>In Progress</option>
                                <option value="Resolved" <?php if ($ticket['status']=='Resolved') echo 'selected'; ?>>Resolved</option>
                            </select>
                        </div>
                        <button type="submit" name="reply" class="btn btn-success">
                            <i class="bi bi-send"></i> Submit
                        </button>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
