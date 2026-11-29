<?php
session_start();

// --- Role-Based Access Control ---
if (!isset($_SESSION['user_role'])) {
    header("Location: staff-login.php");
    exit();
}

$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!in_array(strtolower($_SESSION['user_role']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Students Management | Dnyanashree Girls Hostel";
include 'includes/header.php';
include 'includes/config.php';

    // Handle AJAX resend admission email
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'resend_admission_email') {
        include_once 'includes/functions.php';
        header('Content-Type: application/json');
        $student_id = intval($_POST['student_id'] ?? 0);
        $error = null;
        $sent = resendAdmissionNotification($conn, $student_id, $error);
        echo json_encode([
            'success' => $sent,
            'message' => $sent ? 'Confirmation email sent successfully!' : ('Email failed: ' . ($error ?: 'Unknown error'))
        ]);
        exit;
    }

    // Handle AJAX update
    if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ajax_update'])){
        include_once 'includes/functions.php';
        $id = intval($_POST['id']);
        $full_name = trim($_POST['full_name'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        $guardian_name = trim($_POST['guardian_name'] ?? '');
        $guardian_contact = trim($_POST['guardian_contact'] ?? '');
        $room_id = intval($_POST['room_id'] ?? 0);
        $bed_no = intval($_POST['bed_no'] ?? 0);
        $monthly_fee = floatval($_POST['monthly_fee'] ?? 0);

        if ($id <= 0 || empty($full_name)) {
            echo "❌ Invalid student ID or name.";
            exit;
        }

        $data = [
            'full_name' => $full_name,
            'contact' => $contact,
            'guardian_name' => $guardian_name,
            'guardian_contact' => $guardian_contact,
            'room_id' => $room_id,
            'bed_no' => $bed_no,
            'monthly_fee' => $monthly_fee
        ];

        $admin_id = intval($_SESSION['ADMIN_ID'] ?? ($_SESSION['user_id'] ?? 1));
        $admin_name = $_SESSION['ADMIN_NAME'] ?? ($_SESSION['user_name'] ?? 'Admin');
        $error = null;
        $updated = updateStudentAdmissionDetails($conn, $id, $data, $admin_id, $admin_name, $error);

        if ($updated) {
            echo "✅ Student updated successfully!";
        } else {
            echo "❌ " . ($error ?: "Failed to update student.");
        }
        exit;
    }

    // Fetch all students with room info, fee snapshot, and email status
    $sql = "SELECT s.id, s.full_name, s.gender, s.dob, s.contact, s.email, s.guardian_name, s.guardian_contact,
                s.admission_date, s.monthly_fee, s.billing_anchor_day, s.email_sent, s.email_error,
                r.id as room_id, r.room_no, r.name AS room_name, r.type AS room_type,
                ra.bed_no, ra.allot_date
            FROM students s
            LEFT JOIN room_allotments ra 
                ON ra.student_id = s.id 
                AND ra.id = (SELECT MAX(id) FROM room_allotments WHERE student_id = s.id)
            LEFT JOIN rooms r ON r.id = ra.room_id
            ORDER BY s.id DESC";
    $result = $conn->query($sql);

    // Fetch rooms for dropdown
    $rooms_data = [];
    $rooms_result = $conn->query("SELECT * FROM rooms ORDER BY floor, room_no");
    while($r = $rooms_result->fetch_assoc()){
        $rooms_data[] = $r;
    }
    ?>

    <!-- DataTables CSS & Buttons -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css"/>
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.bootstrap5.min.css"/>
    <!-- Font Awesome for Social Media Icons in Footer -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css"/>

    <!-- Replaced inline-styled container with a project-aligned wrapper -->
    <div class="content-area">

        <?php if (!empty($_SESSION['flash_success'])): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm mb-4" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($_SESSION['flash_success']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php unset($_SESSION['flash_success']); ?>
        <?php endif; ?>

        <div class="card shadow">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="fw-bold">Students Report</h2>
                    <!-- Add button removed as requested -->
                </div>

                <div class="table-responsive">
                    <table id="studentsTable" class="table table-hover align-middle mb-0 w-100">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Contact</th>
                                <th>Room</th>
                                <th>Bed No</th>
                                <th>Admission Date</th>
                                <th>Monthly Fee (₹)</th>
                                <th>Billing Cycle</th>
                                <th>Email Status</th>
                                <th>Guardian</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $i=1;
                        include_once 'includes/functions.php';
                        while($row = $result->fetch_assoc()) {
                            $anchor = (int)($row['billing_anchor_day'] ?: date('j', strtotime($row['admission_date'] ?: 'now')));
                            $cycle_label = getDayOrdinal($anchor) . ' of month';
                            $monthly_fee_val = number_format(floatval($row['monthly_fee']), 2);
                            $adm_date_val = !empty($row['admission_date']) ? formatUIDate($row['admission_date']) : '-';

                            // Email notification status
                            if (empty($row['email'])) {
                                $email_badge = "<span class='badge bg-secondary' title='No email address on file'><i class='bi bi-dash-circle me-1'></i>Email Not Provided</span>";
                            } elseif (!empty($row['email_sent'])) {
                                $email_badge = "<span class='badge bg-success' title='Confirmation email sent'><i class='bi bi-check-circle me-1'></i>Sent</span>";
                            } else {
                                $reason = htmlspecialchars($row['email_error'] ?: 'Not sent yet');
                                $email_badge = "<span class='badge bg-warning text-dark' title='{$reason}'><i class='bi bi-exclamation-triangle me-1'></i>Failed</span>
                                                <button class='btn btn-sm btn-outline-primary py-0 px-2 btn-resend-email ms-1' data-id='{$row['id']}' title='Resend Admission Email'><i class='bi bi-arrow-repeat'></i></button>";
                            }

                            $room_display = (!empty($row['room_no']) ? "Room {$row['room_no']}" : '-') . (!empty($row['room_name']) ? " ({$row['room_name']})" : '');
                            $email_display = !empty($row['email']) ? htmlspecialchars($row['email']) : '<span class="text-muted fst-italic">No Email</span>';

                            echo "<tr data-id='{$row['id']}'>
                                <td>{$i}</td>
                                <td class='full_name'><strong>{$row['full_name']}</strong></td>
                                <td class='contact'>{$row['contact']}<br><small class='text-muted'>{$email_display}</small></td>
                                <td class='room_no'>{$room_display}</td>
                                <td class='bed_no'>".($row['bed_no'] ?: '-')."</td>
                                <td class='admission_date'>{$adm_date_val}</td>
                                <td class='monthly_fee text-success fw-bold'>₹{$monthly_fee_val}</td>
                                <td class='billing_cycle'><small class='fw-semibold text-primary'>{$cycle_label}</small></td>
                                <td class='email_status' id='emailStatus_{$row['id']}'>{$email_badge}</td>
                                <td class='guardian'>{$row['guardian_name']} ({$row['guardian_contact']})</td>
                                <td>
                                    <a href='admin-edit-admission.php?student_id={$row['id']}' class='btn btn-sm btn-primary editBtn' title='Edit Complete Student Admission'>
                                        <i class='bi bi-pencil-square me-1'></i>Edit
                                    </a>
                                </td>
                            </tr>";
                            $i++;
                        }
                        ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"> <!-- slightly larger for better alignment -->
        <div class="modal-content rounded-4">
        <div class="modal-header bg-primary text-white">
            <h5 class="modal-title">Edit Student</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form id="editStudentForm">
            <div class="modal-body">
            <input type="hidden" name="id" id="edit_id">
            <input type="hidden" name="ajax_update" value="1">
            <div class="mb-3">
                <label class="form-label">Full Name</label>
                <input type="text" class="form-control" name="full_name" id="edit_name" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Contact</label>
                <input type="text" class="form-control" name="contact" id="edit_contact" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Guardian Name</label>
                <input type="text" class="form-control" name="guardian_name" id="edit_guardian" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Guardian Contact</label>
                <input type="text" class="form-control" name="guardian_contact" id="edit_gcontact" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Room</label>
                <select name="room_id" id="edit_room" class="form-select" required>
                    <option value="">-- Select Room --</option>
                    <?php
                    foreach($rooms_data as $r){
                        echo "<option value='{$r['id']}' data-capacity='{$r['capacity']}'>Room {$r['room_no']} - {$r['name']}</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Bed No</label>
                <select name="bed_no" id="edit_bed" class="form-select" required>
                    <option value="">-- Select Room First --</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Agreed Monthly Fee (₹)</label>
                <input type="number" step="0.01" min="0" class="form-control" name="monthly_fee" id="edit_monthly_fee" required>
                <div class="form-text">Individual student monthly fee snapshot. Updating this will not alter past fee invoices.</div>
            </div>
            </div>
            <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-success">Save Changes</button>
            </div>
        </form>
        </div>
    </div>
    </div>

    <!-- START OF STYLING FIXES -->
    <style>
    /* Layout wrapper aligns page content with main sidebar */
    .content-area {
        margin-left: var(--sidebar-current-width, 260px);
        padding: 90px 30px 90px 30px;
        max-width: calc(100% - var(--sidebar-current-width, 260px));
        box-sizing: border-box;
    }

    /* Ensure full height for proper fixed positioning and avoid footer overlap */
    html, body {
        height: 100%;
        margin: 0;
        padding-bottom: 70px;
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .content-area {
            margin-left: 0 !important;
            max-width: 100% !important;
            width: 100% !important;
            padding: 80px 16px 110px 16px;
        }
        .modal-dialog.modal-lg { max-width: 900px; }
    }

    /* Ensure DataTable fits and allows horizontal scroll when needed */
    .table-responsive { overflow-x: auto; }
    </style>
    <!-- END OF STYLING FIXES -->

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
        let table = $('#studentsTable').DataTable({
            dom: 'Bfrtip',
            buttons: ['excel', 'pdf', 'print'],
            responsive: true,
            scrollX: true,
            columnDefs: [
                { targets: '_all', defaultContent: '-' }
            ]
        });

        let roomBeds = {};
        <?php
        // Resetting the result pointer to re-use the query result
        $rooms_result->data_seek(0);
        
        $rooms_data_for_js = [];
        // Re-fetch rooms data for JS since the original loop was outside the document ready
        while($r = $rooms_result->fetch_assoc()){
             $rooms_data_for_js[] = $r;
        }

        foreach($rooms_data_for_js as $r){
            $used = [];
            $res = $conn->query("SELECT bed_no FROM room_allotments WHERE room_id={$r['id']} AND status='allocated'");
            while($b = $res->fetch_assoc()) $used[] = $b['bed_no'];
            $available = [];
            for($i=1;$i<=$r['capacity'];$i++){
                if(!in_array($i,$used)) $available[] = $i;
            }
            // Include the bed that is currently allotted to the student being edited (if available)
            // Note: In a production environment, this JS logic should probably fetch the current student's bed dynamically
            // For now, we rely on the data attributes passed to the edit button.
            echo "roomBeds[{$r['id']}] = [" . implode(',', $available) . "];";
        }
        ?>

        function loadBeds(roomId, selectedBed = null){
            let bedSelect = $('#edit_bed');
            bedSelect.empty();
            let currentBedVal = parseInt(selectedBed);

            if(!roomId){
                bedSelect.append('<option value="">-- Select Room First --</option>');
                return;
            }
            
            let beds = roomBeds[roomId] ? [...roomBeds[roomId]] : []; // Start with available beds
            
            // If there's a selected bed and it's not already in the available list, add it
            // This is crucial because when editing a student, their current bed is "used" but should still be selectable.
            if(currentBedVal && !beds.includes(currentBedVal)){
                beds.push(currentBedVal);
                beds.sort((a, b) => a - b);
            }

            if(beds.length === 0) bedSelect.append('<option value="">No Beds Available</option>');
            else {
                bedSelect.append('<option value="">-- Select Bed --</option>');
                beds.forEach(b=>{
                    let sel = (b===currentBedVal)?'selected':'';
                    bedSelect.append('<option value="'+b+'" '+sel+'>'+b+'</option>');
                });
            }
        }

        $(document).on('click', '.editBtn', function(){
            let id = $(this).data('id');
            let roomNo = $(this).data('room');
            let bedNo = $(this).data('bed');
            
            $('#edit_id').val(id);
            $('#edit_name').val($(this).data('name'));
            $('#edit_contact').val($(this).data('contact'));
            $('#edit_guardian').val($(this).data('guardian'));
            $('#edit_gcontact').val($(this).data('gcontact'));
            $('#edit_monthly_fee').val($(this).data('fee') || 0);

            // Find the room ID based on the room number in the table (Room No column)
            // This relies on the table data having the room_no, but the dropdown uses room_id
            // For a stable edit form, we need the Room ID. Since the PHP part only outputs room_no, 
            // we'll rely on Bootstrap's mechanism to select the correct room number option text/value.
            
            let selectedRoomId = '';
            $('#edit_room option').each(function() {
                // Check if the option's visible text contains the room number
                if ($(this).text().includes("Room " + roomNo + " -")) {
                    selectedRoomId = $(this).val();
                    return false; // break the loop
                }
            });

            $('#edit_room').val(selectedRoomId);

            // Load beds, passing the selected room ID and the student's current bed number
            loadBeds(selectedRoomId, bedNo);
            
            new bootstrap.Modal(document.getElementById('editStudentModal')).show();
        });

        $('#edit_room').on('change', function(){
            // When room changes, we are selecting a new room, so currentBed is reset to null
            loadBeds($(this).val());
        });

        $('#editStudentForm').on('submit', function(e){
            e.preventDefault();
            $.post('', $(this).serialize(), function(resp){
                // Instead of a plain alert, use a better notification or modal
                console.log(resp);
                alert(resp);
                location.reload();
            }).fail(function(xhr, status, error) {
                console.error("Update failed: ", xhr.responseText);
                alert("An error occurred during update. Check the console for details.");
            });
        });

        $(document).on('click', '.btn-resend-email', function(e){
            e.preventDefault();
            let btn = $(this);
            let id = btn.data('id');
            let origHtml = btn.html();
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status"></span>');
            
            $.post('', { action: 'resend_admission_email', student_id: id }, function(res){
                if(res.success){
                    alert('✅ ' + res.message);
                    location.reload();
                } else {
                    alert('❌ ' + res.message);
                    btn.prop('disabled', false).html(origHtml);
                }
            }, 'json').fail(function(){
                alert('❌ Network or server error resending email.');
                btn.prop('disabled', false).html(origHtml);
            });
        });
    });
    </script>

    <?php include 'includes/footer.php'; ?>