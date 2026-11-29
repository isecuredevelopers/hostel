<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

// --- START: SECURITY & ROLE CHECK FIX ---
// 1. Session Existence Check (Using the established Admin Keys)
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

// 2. Define Allowed Roles for THIS Specific Page
// Room allocation is critical, usually limited to Admin, Superadmin, and Warden.
$allowed_roles = ['admin', 'superadmin', 'warden']; 
$user_role = strtolower($_SESSION['ADMIN_ROLE']);

// 3. Role Authorization Check
if (!in_array($user_role, $allowed_roles)) {
    // If the role is not allowed, send them to their main dashboard.
    switch ($user_role) {
        case 'staff':
            header("Location: admin-dashboard.php");
            break;
        default:
            // Redirect unauthorized users to the admin dashboard (or login)
            header("Location: admin-dashboard.php"); 
            break;
    }
    exit();
}
// --- END: SECURITY & ROLE CHECK FIX ---

$message = "";

// If redirected after POST with a message
if(isset($_GET['msg'])) {
    $message = htmlspecialchars($_GET['msg']);
}

// Handle form submission
if($_SERVER['REQUEST_METHOD'] == 'POST'){
    $student_id = intval($_POST['student_id']);
    $room_id = intval($_POST['room_id']);
    $bed_no = intval($_POST['bed_no']);
    $agreed_fee = floatval($_POST['monthly_fee'] ?? 0);

    // Basic validation
    if($student_id <= 0 || $room_id <= 0 || $bed_no <= 0){
        $message = "❌ Invalid form submission. Please choose valid student, room and bed.";
    } else {
        // Prepared check: student already allocated?
        $stmt = $conn->prepare("SELECT id FROM room_allotments WHERE student_id = ? AND status='allocated' LIMIT 1");
        if($stmt){
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $stmt->store_result();
            if($stmt->num_rows > 0){
                $message = "❌ This student is already allocated a room!";
                $stmt->close();
            } else {
                $stmt->close();

                // Get room info (prepared)
                $rstmt = $conn->prepare("SELECT room_no, name, capacity, monthly_fee FROM rooms WHERE id = ? LIMIT 1");
                if(!$rstmt){
                    $message = "❌ Database error: " . $conn->error;
                } else {
                    $rstmt->bind_param("i", $room_id);
                    $rstmt->execute();
                    $rstmt->store_result();
                    if($rstmt->num_rows == 0){
                        $message = "❌ Invalid room selected.";
                        $rstmt->close();
                    } else {
                        $rstmt->bind_result($room_no, $room_name, $capacity, $room_monthly_fee);
                        $rstmt->fetch();
                        $rstmt->close();

                        if ($agreed_fee <= 0) {
                            $agreed_fee = floatval($room_monthly_fee);
                        }

                        // Occupied count (prepared)
                        $cstmt = $conn->prepare("SELECT COUNT(*) AS total FROM room_allotments WHERE room_id = ? AND status='allocated'");
                        if($cstmt){
                            $cstmt->bind_param("i", $room_id);
                            $cstmt->execute();
                            $cstmt->bind_result($occupied);
                            $cstmt->fetch();
                            $cstmt->close();

                            if($occupied >= $capacity){
                                $message = "⚠️ Room is full. Please select another.";
                            } else {
                                // Check if same bed taken in room_allotments (prepared)
                                $bstmt = $conn->prepare("SELECT id FROM room_allotments WHERE room_id = ? AND bed_no = ? AND status='allocated' LIMIT 1");
                                if($bstmt){
                                    $bstmt->bind_param("ii", $room_id, $bed_no);
                                    $bstmt->execute();
                                    $bstmt->store_result();
                                    if($bstmt->num_rows > 0){
                                        $message = "⚠️ Bed No $bed_no already occupied! Please choose another bed.";
                                        $bstmt->close();
                                    } else {
                                        $bstmt->close();

                                        // Also verify bed is not reserved by pending admission application
                                        $rchk = $conn->prepare("SELECT id, application_no FROM admission_applications WHERE allocated_room_id = ? AND allocated_bed_no = ? AND status = 'pending' LIMIT 1");
                                        if ($rchk) {
                                            $rchk->bind_param("ii", $room_id, $bed_no);
                                            $rchk->execute();
                                            $rchk->store_result();
                                            if ($rchk->num_rows > 0) {
                                                $message = "⚠️ Bed No $bed_no is currently reserved by a pending admission application! Please choose another bed.";
                                                $rchk->close();
                                                goto allocation_end;
                                            }
                                            $rchk->close();
                                        }

                                        $conn->begin_transaction();
                                        try {
                                            // Insert allocation (prepared)
                                            $istmt = $conn->prepare("INSERT INTO room_allotments (student_id, room_id, bed_no, monthly_fee, allot_date, status) VALUES (?, ?, ?, ?, NOW(), 'allocated')");
                                            if(!$istmt){
                                                throw new Exception("Allocation prepare failed: " . $conn->error);
                                            }
                                            $istmt->bind_param("iiid", $student_id, $room_id, $bed_no, $agreed_fee);
                                            if(!$istmt->execute()){
                                                throw new Exception("Allocation execute failed: " . $istmt->error);
                                            }
                                            $istmt->close();

                                            // Update room status if now full (prepared)
                                            if($occupied + 1 >= $capacity){
                                                $ustmt = $conn->prepare("UPDATE rooms SET status='full' WHERE id = ?");
                                                if($ustmt){
                                                    $ustmt->bind_param("i", $room_id);
                                                    $ustmt->execute();
                                                    $ustmt->close();
                                                }
                                            }

                                            // Update student table with room, bed, and monthly fee snapshot
                                            $sustmt = $conn->prepare("UPDATE students SET room_no = ?, bed_no = ?, monthly_fee = ? WHERE id = ?");
                                            if($sustmt){
                                                $sustmt->bind_param("sidi", $room_no, $bed_no, $agreed_fee, $student_id);
                                                $sustmt->execute();
                                                $sustmt->close();
                                            }

                                            // Check if student has initial fee record, if not generate one
                                            $check_fee = $conn->query("SELECT id FROM fees WHERE student_id = $student_id LIMIT 1");
                                            if ($check_fee && $check_fee->num_rows === 0) {
                                                include_once 'includes/functions.php';
                                                $stu_info = $conn->query("SELECT admission_date, billing_anchor_day FROM students WHERE id = $student_id")->fetch_assoc();
                                                $admDate = $stu_info['admission_date'] ?: date('Y-m-d');
                                                $anchorDay = $stu_info['billing_anchor_day'] ?: (int)date('j', strtotime($admDate));
                                                $cycle = calculateBillingCycleDates($admDate, 1, $anchorDay);
                                                $admin_id = intval($_SESSION['ADMIN_ID'] ?? 1);
                                                $admin_name = $_SESSION['ADMIN_NAME'] ?? 'Admin';
                                                $total_fee = $agreed_fee * 12.0;

                                                $fstmt = $conn->prepare("INSERT INTO fees (student_id, admin_id, admin_name, paid_amount, payment_method, fee_amount_total, yearly_due, payment_status, total_fee, fee_plan, fee_type, monthly_rate, admission_date, cycle_start_date, cycle_end_date, due_date, description, created_at, updated_at) VALUES (?, ?, ?, 0.00, 'Other', ?, ?, 'pending', ?, 'Monthly', 'Hostel', ?, ?, ?, ?, ?, 'Initial Room Allocation Fee', NOW(), NOW())");
                                                if ($fstmt) {
                                                    $fstmt->bind_param("iisddddssss", $student_id, $admin_id, $admin_name, $agreed_fee, $agreed_fee, $total_fee, $agreed_fee, $admDate, $cycle['cycle_start_date'], $cycle['cycle_end_date'], $cycle['next_due_date']);
                                                    $fstmt->execute();
                                                    $fstmt->close();
                                                }
                                            }

                                            // Generate 12-Month Individual Fee Schedule
                                            include_once 'includes/functions.php';
                                            $stu_info = $conn->query("SELECT admission_date, billing_anchor_day FROM students WHERE id = $student_id")->fetch_assoc();
                                            $admDate = $stu_info['admission_date'] ?: date('Y-m-d');
                                            $anchorDay = $stu_info['billing_anchor_day'] ?: (int)date('j', strtotime($admDate));
                                            generateStudent12MonthSchedule($conn, $student_id, $admDate, $agreed_fee, $anchorDay);

                                            $conn->commit();
                                            $message = "✅ Successfully allocated Room $room_no ($room_name), Bed $bed_no at agreed monthly fee ₹" . number_format($agreed_fee, 2);

                                            // Post-Redirect-Get to avoid form resubmission and refresh lists
                                            header("Location: allocate-room.php?msg=" . urlencode($message));
                                            exit();
                                        } catch (Throwable $e) {
                                            $conn->rollback();
                                            $message = "❌ Allocation failed: " . $e->getMessage();
                                        }
                                    }
                                } else {
                                    $message = "❌ Database error: " . $conn->error;
                                }
                            }
                        } else {
                            $message = "❌ Database error: " . $conn->error;
                        }
                    }
                }
            }
        } else {
            $message = "❌ Database error: " . $conn->error;
        }
    }
    allocation_end:
}

// Fetch students not allocated
$students = $conn->query("
    SELECT id, full_name 
    FROM students 
    WHERE id NOT IN (SELECT student_id FROM room_allotments WHERE status='allocated')
    ORDER BY full_name
");

// Fetch all rooms
$rooms_data = [];
$roomsResult = $conn->query("SELECT * FROM rooms ORDER BY floor, room_no");
while($r = $roomsResult->fetch_assoc()){
    $rooms_data[] = $r;
}

// Build mapping for JS using unified availability and status
$availableBedsMapping = [];
$roomBedStatusMapping = [];
foreach($rooms_data as $r){
    $r_status = getRoomBedAvailabilityStatus($conn, $r['id'], $r['capacity']);
    $availableBedsMapping[$r['id']] = $r_status['available_beds'];
    $roomBedStatusMapping[$r['id']] = $r_status['beds'];
}

include 'includes/header.php';
?>

<style>
/* Responsive tweaks for allocate-room page */
.main-wrapper {min-height:100vh; display:flex; flex-direction:column;}
.main-container {margin-top:10px; margin-bottom:60px; padding:16px;}
.card-responsive {width:100%; max-width:750px; border-radius:12px; margin:auto;}
.alert-info {word-break:break-word; white-space:pre-wrap;}
.bed-card-btn {
    border: 2px solid;
    border-radius: 10px;
    padding: 8px 10px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s;
    user-select: none;
    min-width: 80px;
}
.bed-card-btn.available {
    background: #e8f5e9;
    border-color: #198754;
    color: #155724;
}
.bed-card-btn.available:hover {
    background: #c8e6c9;
    transform: translateY(-2px);
}
.bed-card-btn.selected {
    background: #0d6efd !important;
    border-color: #0b5ed7 !important;
    color: #fff !important;
    box-shadow: 0 0 0 4px rgba(13, 110, 253, 0.35) !important;
}
.bed-card-btn.selected .badge {
    background: #fff !important;
    color: #0d6efd !important;
}
.bed-card-btn.occupied {
    background: #ffebee;
    border-color: #dc3545;
    color: #721c24;
    cursor: not-allowed;
    opacity: 0.75;
}
/* Reduce margins and scale typography on smaller screens */
@media (max-width: 768px) {
    .main-container {margin-top:28px; margin-bottom:28px; padding:12px;}
    .card-responsive {max-width:680px; border-radius:10px;}
    .card-title {font-size:1.25rem;}
    .form-select, .btn {font-size:0.95rem;}
}
@media (max-width: 480px) {
    .main-container {margin-top:16px; margin-bottom:18px; padding:8px;}
    .card-responsive {max-width:100%; box-shadow:none;}
    .card-body {padding:16px;}
    .card-title {font-size:1.1rem;}
}
</style>

<div class="main-wrapper">
    <div class="container-fluid main-container flex-grow-1 d-flex align-items-start justify-content-center">
        <div class="card shadow-lg card-responsive">
            <div class="card-body">
                <h3 class="card-title text-center mb-4">🏠 Allocate Room & Bed</h3>

                <?php if($message): ?>
                    <div class="alert alert-info alert-dismissible"><?= $message ?></div>
                <?php endif; ?>

                <form method="post">
                    <div class="mb-3">
                        <label class="form-label">Select Student</label>
                        <select name="student_id" class="form-select" required>
                            <option value="">-- Select Student --</option>
                            <?php while($s = $students->fetch_assoc()): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?> (ID: <?= $s['id'] ?>)</option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Select Room</label>
                        <select name="room_id" id="roomSelect" class="form-select" required onchange="showBeds(this.value)">
                            <option value="">-- Select Room --</option>
                            <?php foreach($rooms_data as $r): ?>
                                <?php if($r['status'] != 'full'): ?>
                                    <option value="<?= $r['id'] ?>" data-capacity="<?= $r['capacity'] ?>" data-fee="<?= $r['monthly_fee'] ?>" data-name="<?= htmlspecialchars($r['name']) ?>" data-roomno="<?= htmlspecialchars($r['room_no']) ?>">
                                        Room <?= htmlspecialchars($r['room_no']) ?> - <?= htmlspecialchars($r['name']) ?> (Floor <?= $r['floor'] ?>) - ₹<?= number_format($r['monthly_fee'], 2) ?>/mo
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3" id="feeInfoBlock" style="display:none;">
                        <div class="p-3 bg-light rounded border">
                            <div class="row g-2 align-items-center">
                                <div class="col-sm-6">
                                    <span class="text-muted small">Standard Room Monthly Fee:</span>
                                    <div class="fw-bold text-primary" id="stdFeeDisplay">₹0.00</div>
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label small fw-semibold text-dark mb-1">Agreed Monthly Fee for Student (₹)</label>
                                    <input type="number" step="0.01" min="0" name="monthly_fee" id="agreedFeeInput" class="form-control" required>
                                    <div class="form-text small">Admin can override this fee snapshot for this student.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold mb-0">Select Bed No</label>
                            <div class="small">
                                <span class="badge bg-success me-1">&nbsp;</span> Available (Green)
                                <span class="badge bg-danger ms-2 me-1">&nbsp;</span> Occupied (Red)
                            </div>
                        </div>

                        <select name="bed_no" id="bedSelect" class="form-select mb-2" required aria-live="polite" onchange="highlightSelectedBedCard(this.value)">
                            <option value="">-- Select Room First --</option>
                        </select>

                        <!-- Visual Bed Availability Grid -->
                        <div class="d-flex gap-2 flex-wrap p-2 border rounded-3 bg-light" id="bedsGridContainer" style="min-height: 60px;">
                            <span class="text-muted small m-auto">Select a room to view and choose available beds.</span>
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-success btn-lg w-100">Allocate</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<script>
const availableBeds = <?php echo json_encode($availableBedsMapping, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
const roomBedStatus = <?php echo json_encode($roomBedStatusMapping, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

function showBeds(roomId) {
    const bedSelect = document.getElementById('bedSelect');
    const roomSelect = document.getElementById('roomSelect');
    const feeInfoBlock = document.getElementById('feeInfoBlock');
    const stdFeeDisplay = document.getElementById('stdFeeDisplay');
    const agreedFeeInput = document.getElementById('agreedFeeInput');
    const gridContainer = document.getElementById('bedsGridContainer');

    bedSelect.innerHTML = '<option>Loading...</option>';
    gridContainer.innerHTML = '';

    if(!roomId) {
        bedSelect.innerHTML = '<option value="">-- Select Room First --</option>';
        bedSelect.disabled = true;
        if(feeInfoBlock) feeInfoBlock.style.display = 'none';
        gridContainer.innerHTML = '<span class="text-muted small m-auto">Select a room to view and choose available beds.</span>';
        return;
    }

    // Show fee information
    const selectedOpt = roomSelect.options[roomSelect.selectedIndex];
    const fee = selectedOpt ? parseFloat(selectedOpt.getAttribute('data-fee') || '0') : 0;
    if(feeInfoBlock) {
        feeInfoBlock.style.display = 'block';
        stdFeeDisplay.textContent = '₹' + fee.toFixed(2);
        agreedFeeInput.value = fee.toFixed(2);
    }

    const beds = availableBeds[roomId] || availableBeds[parseInt(roomId)] || [];
    const allBeds = roomBedStatus[roomId] || roomBedStatus[parseInt(roomId)] || [];

    bedSelect.innerHTML = '';

    if(!beds.length) {
        bedSelect.innerHTML = '<option value="">No beds available</option>';
        bedSelect.disabled = true;
    } else {
        bedSelect.innerHTML = '<option value="">-- Select Bed --</option>';
        beds.forEach(b => {
            const opt = document.createElement('option');
            opt.value = b;
            opt.textContent = 'Bed ' + b;
            bedSelect.appendChild(opt);
        });
        bedSelect.disabled = false;
    }

    // Populate Visual Grid
    if (allBeds.length > 0) {
        allBeds.forEach(b => {
            const btn = document.createElement('div');
            btn.className = 'bed-card-btn ' + (b.is_available ? 'available' : 'occupied');
            btn.id = 'allocBedBtn_' + b.bed_no;

            let badgeHtml = b.is_available 
                ? '<span class="badge bg-success" style="font-size:0.65rem;">Available</span>'
                : '<span class="badge bg-danger" style="font-size:0.65rem;">Occupied</span>';

            btn.innerHTML = `
                <div style="font-size:1.1rem;"><i class="bi ${b.is_available ? 'bi-check-circle-fill' : 'bi-lock-fill'}"></i></div>
                <strong style="font-size:0.85rem;">${b.label}</strong>
                <div>${badgeHtml}</div>
            `;

            if (b.is_available) {
                btn.onclick = () => {
                    bedSelect.value = b.bed_no;
                    highlightSelectedBedCard(b.bed_no);
                };
            } else {
                btn.title = 'Bed is already occupied / reserved';
            }

            gridContainer.appendChild(btn);
        });
    }
}

function highlightSelectedBedCard(bedNo) {
    document.querySelectorAll('#bedsGridContainer .bed-card-btn').forEach(el => el.classList.remove('selected'));
    if (bedNo) {
        const target = document.getElementById('allocBedBtn_' + bedNo);
        if (target) target.classList.add('selected');
    }
}

// Initialize bed selection on page load if needed (e.g., if sticky form)
document.addEventListener('DOMContentLoaded', () => {
    showBeds(document.getElementById('roomSelect').value);
});
</script>

<?php include 'includes/footer.php'; ?>