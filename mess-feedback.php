<?php
session_start();
include 'includes/config.php';

// 🛡 FIX: Access Control — Allow admin, superadmin, and warden
$allowed_roles = ['admin', 'superadmin', 'warden'];

if (
    !isset($_SESSION['ADMIN_ID']) ||
    !isset($_SESSION['ADMIN_ROLE']) ||
    !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)
) {
    header("Location: staff-login.php");
    exit();
}

// 🧹 Suppress PHP notices/warnings (to prevent HTML injection breaking table)
error_reporting(0);
ini_set('display_errors', 0);

/* -------------------------------------------------------------------------- */
/* Fetch Mess Feedback Records */
/* -------------------------------------------------------------------------- */
function fetch_all_mess_feedback($conn) {
    $sql = "
        SELECT 
            s.id AS student_id,
            s.full_name,
            s.application_no,
            ml.mess_name,
            ma.id AS allocation_id,
            ma.allocated_at,
            ma.rating,
            ma.feedback_text
        FROM mess_allocations ma
        JOIN students s ON s.id = ma.student_id
        LEFT JOIN mess_list ml ON ml.id = ma.mess_id
        WHERE ma.rating IS NOT NULL 
        ORDER BY ma.allocated_at DESC
    ";
    $res = $conn->query($sql);
    return ($res !== false) ? $res : null;
}

/* -------------------------------------------------------------------------- */
/* Fetch Overall Summary */
/* -------------------------------------------------------------------------- */
function fetch_overall_mess_summary($conn) {
    $stmt = $conn->prepare("
        SELECT 
            COUNT(CASE WHEN rating IS NOT NULL THEN 1 END) AS total_feedbacks, 
            AVG(rating) AS avg_rating 
        FROM mess_allocations 
        WHERE rating IS NOT NULL
    ");
    if ($stmt === false) return ['total_feedbacks' => 0, 'avg_rating' => 0];
    $stmt->execute();
    $res = $stmt->get_result();
    $summary = $res->fetch_assoc();
    $stmt->close();
    return $summary ?? ['total_feedbacks' => 0, 'avg_rating' => 0];
}

$feedback_records = fetch_all_mess_feedback($conn);
$summary = fetch_overall_mess_summary($conn);

$page_title = "Mess Feedback Report | Dnyanashree Girls Hostel";
include 'includes/header.php';
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css"/>
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.bootstrap5.min.css"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"/>

<div class="content-area">
    <div class="card shadow">
        <div class="card-body p-4">
            <h2 class="fw-bold text-center mb-4"><i class="bi bi-chat-text-fill text-success me-2"></i> Mess Feedback Report</h2>

            <div class="row mb-4 text-center g-3">
                <div class="col-md-6">
                    <div class="p-3 border rounded bg-light shadow-sm">
                        <h5 class="text-muted mb-1">Total Feedbacks Received</h5>
                        <h3 class="fw-bold text-primary"><?= number_format($summary['total_feedbacks']) ?></h3>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 border rounded bg-light shadow-sm">
                        <h5 class="text-muted mb-1">Overall Average Rating</h5>
                        <h3 class="fw-bold text-success">
                            <?= $summary['avg_rating'] > 0 ? number_format($summary['avg_rating'], 2) . ' / 5' : 'N/A' ?>
                        </h3>
                    </div>
                </div>
            </div>
            
            <hr>

            <h5 class="mb-3">Detailed Feedback List</h5>

            <div class="table-responsive">
                <table id="feedbackReportTable" class="table table-hover align-middle mb-0 w-100">
                    <thead class="table-dark">
                        <tr>
                            <th>#</th>
                            <th>Student Name</th>
                            <th>Mess Service</th>
                            <th>Rating</th>
                            <th>Feedback Date</th>
                            <th>Detailed Comment</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    if($feedback_records && $feedback_records->num_rows > 0):
                        $i=1;
                        while($record = $feedback_records->fetch_assoc()):
                            $rating = intval($record['rating']);
                            $stars = '';
                            for ($j = 1; $j <= 5; $j++) {
                                $stars .= $j <= $rating 
                                    ? '<i class="bi bi-star-fill text-warning me-1"></i>' 
                                    : '<i class="bi bi-star text-secondary me-1"></i>';
                            }
                    ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= htmlspecialchars($record['full_name']) ?><br><small class="text-muted">ID: <?= htmlspecialchars($record['application_no']) ?></small></td>
                            <td><?= htmlspecialchars($record['mess_name'] ?? 'N/A') ?></td>
                            <td data-sort="<?= $rating ?>">
                                <?= $stars ?><br><span class="badge bg-primary"><?= $rating ?>/5</span>
                            </td>
                            <td><?= date('d M, Y', strtotime($record['allocated_at'])) ?></td>
                            <td>
                                <?php if (!empty($record['feedback_text'])): ?>
                                    <button class="btn btn-sm btn-outline-info view-comment-btn" data-comment="<?= htmlspecialchars($record['feedback_text']) ?>">
                                        <i class="bi bi-eye"></i> View Comment
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted">No comment</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; else: ?>
                        <tr><td colspan="6" class="text-center py-4"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i> No mess feedback records found yet.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="commentModal" tabindex="-1" aria-labelledby="commentModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="commentModalLabel"><i class="bi bi-chat-dots-fill"></i> Student Comment</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p id="modalCommentText" class="lead text-dark"></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<?php if (isset($feedback_records) && is_object($feedback_records)) $feedback_records->free(); ?>
<div class="footer-fixed">
    <?php include 'includes/footer.php'; ?>
</div>

<style>
html, body { height: 100%; margin:0; }
.content-area {
    min-height: calc(100vh - 70px);
    margin-left: var(--sidebar-current-width, 260px);
    padding: 90px 30px 20px;
    max-width: calc(100% - var(--sidebar-current-width, 260px));
    box-sizing: border-box;
}
@media (max-width: 768px){
    .content-area { margin-left:0 !important; max-width:100% !important; width:100% !important; padding:80px 16px 90px 16px; }
}
.card { border-radius: 12px; }
</style>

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
$(window).on('load', function(){
    // 🧹 Clean invalid/mismatched rows before init
    const $table = $('#feedbackReportTable');
    const headerCount = $table.find('thead th').length;
    $table.find('tbody tr').each(function(){
        if ($(this).find('td').length !== headerCount) {
            console.warn('⚠️ Removing malformed row:', $(this).text());
            $(this).remove();
        }
    });

    // ✅ Initialize safely after full DOM loaded
    let table = $table.DataTable({
        dom: 'Bfrtip',
        buttons: [
            { extend: 'excel', title: 'Mess_Feedback_Report', exportOptions: { columns: ':visible:not(:last-child)' } },
            { extend: 'pdf', title: 'Mess_Feedback_Report', exportOptions: { columns: ':visible:not(:last-child)' } },
            { extend: 'print', title: 'Mess_Feedback_Report', exportOptions: { columns: ':visible:not(:last-child)' } }
        ],
        responsive: true,
        scrollX: true,
        pageLength: 10,
        order: [[4, "desc"]],
        columnDefs: [
            { targets: -1, orderable: false, searchable: false },
            { targets: 1, width: "20%" },
            { targets: 3, type: "num", orderDataType: "dom-data" }
        ]
    });

    // 🟦 Handle comment modal
    $('#feedbackReportTable').on('click', '.view-comment-btn', function(){
        $('#modalCommentText').text($(this).data('comment'));
        new bootstrap.Modal(document.getElementById('commentModal')).show();
    });
});
</script>
