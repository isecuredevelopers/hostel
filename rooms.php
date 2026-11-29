<?php
session_start();

// --- Role-Based Access Control ---
if (!isset($_SESSION['user_role']) && !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$user_role = strtolower($_SESSION['user_role'] ?? $_SESSION['ADMIN_ROLE'] ?? '');
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!in_array($user_role, $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Room & Bed Management | Dnyanashree Girls Hostel";
include 'includes/config.php';
include_once 'includes/functions.php';

$message = '';
$is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_POST['ajax']) || isset($_GET['ajax']);

// ----------------------------------------------------
// AJAX / POST HANDLERS
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Action 1: Create New Room
    if ($action === 'create_room' || isset($_POST['add_room'])) {
        $data = [
            'room_no' => trim($_POST['room_no'] ?? ''),
            'name' => trim($_POST['name'] ?? ''),
            'type' => trim($_POST['type'] ?? 'Girls'),
            'capacity' => intval($_POST['capacity'] ?? 1),
            'monthly_fee' => floatval($_POST['monthly_fee'] ?? 0),
            'floor' => intval($_POST['floor'] ?? 1),
            'description' => trim($_POST['description'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? intval($_POST['is_active']) : 1
        ];

        $err = null;
        $new_room_id = createHostelRoom($conn, $data, $err);

        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            if ($new_room_id) {
                echo json_encode(['success' => true, 'message' => "Room {$data['room_no']} created successfully with {$data['capacity']} beds.", 'room_id' => $new_room_id]);
            } else {
                echo json_encode(['success' => false, 'message' => $err ?: 'Failed to create room.']);
            }
            exit();
        } else {
            if ($new_room_id) {
                $message = "<div class='alert alert-success alert-dismissible fade show'><strong>Success!</strong> Room {$data['room_no']} created successfully with {$data['capacity']} beds.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            } else {
                $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Error:</strong> " . htmlspecialchars($err ?: 'Failed to create room.') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            }
        }
    }

    // Action 2: Update Room Details & Capacity
    if ($action === 'update_room' || isset($_POST['update_room'])) {
        $room_id = intval($_POST['room_id'] ?? 0);
        $data = [
            'room_no' => trim($_POST['room_no'] ?? ''),
            'name' => trim($_POST['name'] ?? ''),
            'type' => trim($_POST['type'] ?? 'Girls'),
            'capacity' => intval($_POST['capacity'] ?? 1),
            'monthly_fee' => floatval($_POST['monthly_fee'] ?? 0),
            'floor' => intval($_POST['floor'] ?? 1),
            'description' => trim($_POST['description'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? intval($_POST['is_active']) : 1,
            'fee_apply_mode' => trim($_POST['fee_apply_mode'] ?? 'available_beds')
        ];

        $err = null;
        $res = updateHostelRoom($conn, $room_id, $data, $err);

        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            if ($res) {
                echo json_encode(['success' => true, 'message' => "Room {$data['room_no']} updated successfully."]);
            } else {
                echo json_encode(['success' => false, 'message' => $err ?: 'Failed to update room.']);
            }
            exit();
        } else {
            if ($res) {
                $message = "<div class='alert alert-success alert-dismissible fade show'><strong>Success!</strong> Room {$data['room_no']} updated successfully.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            } else {
                $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Error:</strong> " . htmlspecialchars($err ?: 'Failed to update room.') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            }
        }
    }

    // Action 3: Edit Individual Bed Fee Override
    if ($action === 'update_bed_fee') {
        $room_id = intval($_POST['room_id'] ?? 0);
        $bed_no = intval($_POST['bed_no'] ?? 0);
        $custom_fee_raw = trim($_POST['custom_monthly_fee'] ?? '');
        $reset_default = !empty($_POST['reset_default']);

        $custom_fee = ($reset_default || $custom_fee_raw === '') ? null : floatval($custom_fee_raw);
        $err = null;
        $res = updateIndividualBedFee($conn, $room_id, $bed_no, $custom_fee, $err);

        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            if ($res) {
                $feeText = ($custom_fee !== null) ? ("₹" . number_format($custom_fee, 2)) : "Room Default";
                echo json_encode(['success' => true, 'message' => "Bed {$bed_no} charge updated to {$feeText}."]);
            } else {
                echo json_encode(['success' => false, 'message' => $err ?: 'Failed to update bed charge.']);
            }
            exit();
        } else {
            if ($res) {
                $message = "<div class='alert alert-success alert-dismissible fade show'>Bed {$bed_no} charge updated.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            } else {
                $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Error:</strong> " . htmlspecialchars($err ?: 'Failed to update bed charge.') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            }
        }
    }

    // Action 4: Add Bed to Room
    if ($action === 'add_bed') {
        $room_id = intval($_POST['room_id'] ?? 0);
        $err = null;
        $res = addBedsToRoom($conn, $room_id, 1, $err);

        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            if ($res) {
                echo json_encode(['success' => true, 'message' => "New bed added successfully."]);
            } else {
                echo json_encode(['success' => false, 'message' => $err ?: 'Failed to add bed.']);
            }
            exit();
        } else {
            if ($res) {
                $message = "<div class='alert alert-success alert-dismissible fade show'>Bed added successfully.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            } else {
                $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Error:</strong> " . htmlspecialchars($err ?: 'Failed to add bed.') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            }
        }
    }

    // Action 5: Remove Bed from Room
    if ($action === 'remove_bed') {
        $room_id = intval($_POST['room_id'] ?? 0);
        $bed_no = intval($_POST['bed_no'] ?? 0);
        $err = null;
        $res = removeBedFromRoom($conn, $room_id, $bed_no, $err);

        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            if ($res) {
                echo json_encode(['success' => true, 'message' => "Bed {$bed_no} removed successfully."]);
            } else {
                echo json_encode(['success' => false, 'message' => $err ?: 'Failed to remove bed.']);
            }
            exit();
        } else {
            if ($res) {
                $message = "<div class='alert alert-success alert-dismissible fade show'>Bed {$bed_no} removed successfully.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            } else {
                $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Error:</strong> " . htmlspecialchars($err ?: 'Failed to remove bed.') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            }
        }
    }

    // Action 6: Delete Room
    if ($action === 'delete_room') {
        $room_id = intval($_POST['room_id'] ?? 0);
        $err = null;
        $res = deleteHostelRoom($conn, $room_id, $err);

        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            if ($res) {
                echo json_encode(['success' => true, 'message' => "Room deleted successfully."]);
            } else {
                echo json_encode(['success' => false, 'message' => $err ?: 'Failed to delete room.']);
            }
            exit();
        } else {
            if ($res) {
                $message = "<div class='alert alert-success alert-dismissible fade show'>Room deleted successfully.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            } else {
                $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Error:</strong> " . htmlspecialchars($err ?: 'Failed to delete room.') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
            }
        }
    }
}

// GET Action: Delete room via query string
if (isset($_GET['delete'])) {
    $del_id = intval($_GET['delete']);
    $err = null;
    if (deleteHostelRoom($conn, $del_id, $err)) {
        $message = "<div class='alert alert-success alert-dismissible fade show'>Room deleted successfully.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } else {
        $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Cannot Delete Room:</strong> " . htmlspecialchars($err ?: 'Error deleting room.') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

// GET Action: JSON API for room beds
if (isset($_GET['action']) && $_GET['action'] === 'get_room_beds') {
    header('Content-Type: application/json; charset=utf-8');
    $room_id = intval($_GET['room_id'] ?? 0);
    $data = getRoomBedAvailabilityStatus($conn, $room_id);
    echo json_encode(array_merge(['success' => true], $data));
    exit();
}

// ----------------------------------------------------
// FETCH STATS & ROOMS
// ----------------------------------------------------
$total_rooms_q = $conn->query("SELECT COUNT(*) AS total FROM rooms");
$total_rooms = $total_rooms_q ? (int)$total_rooms_q->fetch_assoc()['total'] : 0;

$occ_rooms_q = $conn->query("SELECT COUNT(DISTINCT room_id) AS total FROM room_allotments WHERE status='allocated'");
$occupied_rooms = $occ_rooms_q ? (int)$occ_rooms_q->fetch_assoc()['total'] : 0;
$vacant_rooms = max(0, $total_rooms - $occupied_rooms);

$total_beds_q = $conn->query("SELECT SUM(capacity) AS total FROM rooms");
$total_beds = $total_beds_q ? (int)$total_beds_q->fetch_assoc()['total'] : 0;

$occ_beds_q = $conn->query("SELECT COUNT(*) AS total FROM room_allotments WHERE status='allocated'");
$occupied_beds = $occ_beds_q ? (int)$occ_beds_q->fetch_assoc()['total'] : 0;
$available_beds = max(0, $total_beds - $occupied_beds);

$rooms_res = $conn->query("SELECT * FROM rooms ORDER BY floor ASC, room_no ASC");
$all_rooms = [];
if ($rooms_res) {
    while ($r = $rooms_res->fetch_assoc()) {
        $all_rooms[] = $r;
    }
}

include 'includes/header.php';
?>

<style>
body { background: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
.main-top-margin { margin-top: clamp(3.5rem, 5.5rem, 6.5rem); padding-bottom: 2rem; }

/* Stat Cards */
.card-stats { border: none; border-radius: 12px; transition: transform 0.2s, box-shadow 0.2s; }
.card-stats:hover { transform: translateY(-3px); box-shadow: 0 8px 24px rgba(0,0,0,0.08); }
.card-stats .icon { font-size: 2rem; margin-bottom: 0.25rem; }

/* Room Container Cards */
.room-card {
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 2px 10px rgba(0,0,0,0.03);
    margin-bottom: 1.5rem;
    overflow: hidden;
    transition: box-shadow 0.2s;
}
.room-card:hover {
    box-shadow: 0 6px 20px rgba(0,0,0,0.07);
}
.room-card-header {
    background: linear-gradient(90deg, #f8fafc 0%, #f1f5f9 100%);
    border-bottom: 1px solid #e2e8f0;
    padding: 1rem 1.25rem;
}

/* Beds Wrap Grid */
.beds-wrap {
    display: flex;
    gap: 0.75rem;
    flex-wrap: wrap;
    align-items: stretch;
}

/* Bed Card */
.card-bed {
    flex: 0 0 calc(20% - 0.6rem);
    min-width: 135px;
    max-width: 200px;
    border-radius: 10px;
    padding: 0.75rem 0.6rem;
    text-align: center;
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: all 0.2s ease;
}
.card-bed:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 14px rgba(0,0,0,0.08);
}
.card-bed.available {
    background: #e8f5e9;
    border: 1.5px solid #198754;
    color: #0f5132;
}
.card-bed.occupied {
    background: #ffebee;
    border: 1.5px solid #dc3545;
    color: #842029;
}
.card-bed.reserved {
    background: #fff3cd;
    border: 1.5px solid #ffc107;
    color: #664d03;
}

.bed-icon {
    font-size: 1.4rem;
    margin-bottom: 0.2rem;
}
.bed-title {
    font-weight: 700;
    font-size: 0.95rem;
}
.bed-fee-display {
    font-weight: 700;
    font-size: 0.9rem;
    margin-top: 0.25rem;
}
.bed-action-btns {
    display: flex;
    gap: 4px;
    justify-content: center;
    margin-top: 0.5rem;
}
.bed-action-btns .btn {
    padding: 2px 6px;
    font-size: 0.72rem;
    border-radius: 5px;
}

/* Quick Filter Bar */
.filter-bar-card {
    background: #ffffff;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    padding: 1rem;
    margin-bottom: 1.5rem;
}

@media (max-width: 768px) {
    .card-bed { flex: 0 0 calc(50% - 0.4rem); min-width: 120px; }
    .room-card-header { flex-direction: column; align-items: flex-start !important; gap: 0.75rem; }
}
</style>

<div class="container-fluid main-top-margin">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4">
            
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <div>
                    <h3 class="fw-bold text-primary mb-1">
                        <i class="bi bi-door-open-fill me-2"></i>Room & Bed Management
                    </h3>
                    <p class="text-muted small mb-0">Create rooms, manage capacity, assign individual bed rates, and track bed availability.</p>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#createRoomModal">
                        <i class="bi bi-plus-circle-fill me-1"></i> Create New Room
                    </button>
                    <a href="rooms-master.php" class="btn btn-outline-secondary shadow-sm">
                        <i class="bi bi-table me-1"></i> Rooms Master Table
                    </a>
                </div>
            </div>

            <?php if (!empty($message)) echo $message; ?>

            <!-- Quick Stats -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-2">
                    <div class="card card-stats p-3 text-center shadow-sm bg-white">
                        <div class="icon text-primary"><i class="bi bi-door-open"></i></div>
                        <span class="text-muted small">Total Rooms</span>
                        <h4 class="fw-bold text-primary mb-0"><?= $total_rooms ?></h4>
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="card card-stats p-3 text-center shadow-sm bg-white">
                        <div class="icon text-danger"><i class="bi bi-house-door-fill"></i></div>
                        <span class="text-muted small">Occupied Rooms</span>
                        <h4 class="fw-bold text-danger mb-0"><?= $occupied_rooms ?></h4>
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="card card-stats p-3 text-center shadow-sm bg-white">
                        <div class="icon text-success"><i class="bi bi-door-closed"></i></div>
                        <span class="text-muted small">Vacant Rooms</span>
                        <h4 class="fw-bold text-success mb-0"><?= $vacant_rooms ?></h4>
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="card card-stats p-3 text-center shadow-sm bg-white">
                        <div class="icon text-primary"><i class="bi bi-grid-3x3-gap-fill"></i></div>
                        <span class="text-muted small">Total Beds</span>
                        <h4 class="fw-bold text-primary mb-0"><?= $total_beds ?></h4>
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="card card-stats p-3 text-center shadow-sm bg-white">
                        <div class="icon text-danger"><i class="bi bi-person-fill-lock"></i></div>
                        <span class="text-muted small">Occupied Beds</span>
                        <h4 class="fw-bold text-danger mb-0"><?= $occupied_beds ?></h4>
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="card card-stats p-3 text-center shadow-sm bg-white">
                        <div class="icon text-success"><i class="bi bi-check-circle-fill"></i></div>
                        <span class="text-muted small">Available Beds</span>
                        <h4 class="fw-bold text-success mb-0"><?= $available_beds ?></h4>
                    </div>
                </div>
            </div>

            <!-- Filter & Search Bar -->
            <div class="filter-bar-card shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2 flex-grow-1" style="max-width: 400px;">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" id="roomSearchInput" class="form-control" placeholder="Search Room No, Name, Floor...">
                    </div>
                </div>
                <div class="d-flex align-items-center gap-3 small flex-wrap">
                    <span><span class="badge bg-success me-1">&nbsp;</span> <strong>Green:</strong> Available</span>
                    <span><span class="badge bg-danger me-1">&nbsp;</span> <strong>Red:</strong> Booked / Occupied</span>
                    <span><span class="badge bg-warning text-dark me-1">&nbsp;</span> <strong>Orange:</strong> Pending Reservation</span>
                </div>
            </div>

            <!-- Room Cards Container -->
            <div id="roomsContainer">
                <?php if (empty($all_rooms)): ?>
                    <div class="alert alert-info p-4 text-center">
                        <h5>No rooms found.</h5>
                        <p class="mb-2">Click below to create your first hostel room.</p>
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createRoomModal">
                            <i class="bi bi-plus-circle-fill me-1"></i> Create Room
                        </button>
                    </div>
                <?php else: ?>
                    <?php foreach ($all_rooms as $room): 
                        $room_id = (int)$room['id'];
                        $bed_data = getRoomBedAvailabilityStatus($conn, $room_id, (int)$room['capacity']);
                        $occupied_cnt = count($bed_data['occupied_beds']);
                        $avail_cnt = count($bed_data['available_beds']);
                        $is_full = ($occupied_cnt >= (int)$room['capacity']);
                        $room_default_fee = (float)$room['monthly_fee'];
                        $room_active = (int)($room['is_active'] ?? 1);
                    ?>
                        <div class="room-card" id="roomCard_<?= $room_id ?>" data-roomno="<?= htmlspecialchars($room['room_no']) ?>" data-roomname="<?= htmlspecialchars($room['name']) ?>" data-floor="<?= htmlspecialchars($room['floor']) ?>">
                            <div class="room-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <span class="badge bg-primary fs-6 px-3 py-2">
                                        <i class="bi bi-door-open me-1"></i> Room <?= htmlspecialchars($room['room_no']) ?>
                                    </span>
                                    <h5 class="mb-0 fw-bold text-dark"><?= htmlspecialchars($room['name'] ?: 'Room ' . $room['room_no']) ?></h5>
                                    <span class="badge bg-light text-dark border">Floor: <?= htmlspecialchars($room['floor']) ?></span>
                                    <span class="badge bg-light text-dark border">Type: <?= htmlspecialchars($room['type']) ?></span>
                                    
                                    <span class="badge bg-<?= $room_active ? 'success-subtle text-success border border-success-subtle' : 'secondary-subtle text-secondary border border-secondary-subtle' ?>">
                                        <?= $room_active ? 'Active' : 'Inactive' ?>
                                    </span>

                                    <span class="badge bg-<?= $is_full ? 'danger' : 'success' ?>">
                                        <?= $is_full ? 'Full' : 'Available' ?> (<?= $occupied_cnt ?>/<?= (int)$room['capacity'] ?> Beds)
                                    </span>

                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                        <i class="bi bi-currency-rupee"></i> Default Rent: ₹<?= number_format($room_default_fee, 2) ?>/mo
                                    </span>
                                </div>

                                <!-- Action Buttons on Room -->
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-outline-success btn-sm" onclick="addBedToRoom(<?= $room_id ?>, '<?= htmlspecialchars($room['room_no']) ?>')" title="Add Bed N+1 to this room">
                                        <i class="bi bi-plus-lg me-1"></i> Add Bed
                                    </button>

                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="openEditRoomModal(<?= htmlspecialchars(json_encode([
                                        'id' => $room_id,
                                        'room_no' => $room['room_no'],
                                        'name' => $room['name'],
                                        'type' => $room['type'],
                                        'capacity' => (int)$room['capacity'],
                                        'monthly_fee' => $room_default_fee,
                                        'floor' => (int)$room['floor'],
                                        'description' => $room['description'] ?? '',
                                        'is_active' => $room_active,
                                        'occupied_count' => $occupied_cnt
                                    ]), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="bi bi-pencil me-1"></i> Edit Room
                                    </button>

                                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="confirmDeleteRoom(<?= $room_id ?>, '<?= htmlspecialchars($room['room_no']) ?>', <?= $occupied_cnt ?>)" title="Delete this room">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="card-body p-3">
                                <?php if (!empty($room['description'])): ?>
                                    <p class="text-muted small mb-2"><i class="bi bi-info-circle me-1"></i> <?= htmlspecialchars($room['description']) ?></p>
                                <?php endif; ?>

                                <!-- Visual Beds Grid -->
                                <div class="beds-wrap">
                                    <?php foreach ($bed_data['beds'] as $bed): 
                                        $b_no = (int)$bed['bed_no'];
                                        $b_label = $bed['label'] ?? ('Bed ' . $b_no);
                                        $eff_fee = (float)($bed['effective_monthly_fee'] ?? $room_default_fee);
                                        $has_ovr = !empty($bed['has_override']);
                                        $custom_val = $bed['custom_monthly_fee'];
                                        $is_avail = !empty($bed['is_available']);
                                        $is_res = !empty($bed['is_reserved']);
                                        $occ = $bed['occupant'];
                                        $occ_name = $occ ? ($occ['full_name'] ?? 'Occupant') : 'Vacant';
                                        $occ_contact = $occ ? ($occ['contact'] ?? '') : '';
                                        $occ_date = $occ ? formatUIDate($occ['allot_date'] ?? $occ['joining_date'] ?? '') : '';
                                        
                                        $card_cls = $is_avail ? 'available' : ($is_res ? 'reserved' : 'occupied');
                                        $badge_cls = $is_avail ? 'bg-success' : ($is_res ? 'bg-warning text-dark' : 'bg-danger');
                                        $badge_txt = $is_avail ? 'Available' : ($is_res ? 'Reserved' : 'Occupied');
                                    ?>
                                        <div class="card-bed <?= $card_cls ?>" id="bedCard_<?= $room_id ?>_<?= $b_no ?>">
                                            <div>
                                                <div class="bed-icon">
                                                    <i class="bi <?= $is_avail ? 'bi-check-circle-fill' : ($is_res ? 'bi-hourglass-split' : 'bi-person-fill-lock') ?>"></i>
                                                </div>
                                                <div class="bed-title"><?= htmlspecialchars($b_label) ?></div>
                                                <span class="badge <?= $badge_cls ?> px-2 py-1" style="font-size: 0.7rem;"><?= $badge_txt ?></span>
                                                
                                                <?php if (!$is_avail): ?>
                                                    <div class="small fw-bold text-truncate mt-1" style="cursor: pointer;" title="Click to view details" onclick="openStudentModalFromBed(<?= htmlspecialchars(json_encode([
                                                        'name' => $occ_name,
                                                        'contact' => $occ_contact,
                                                        'allotDate' => $occ_date,
                                                        'fee' => $eff_fee,
                                                        'room' => $room['room_no'],
                                                        'bed' => $b_no,
                                                        'status' => $badge_txt
                                                    ]), ENT_QUOTES, 'UTF-8') ?>)">
                                                        <?= htmlspecialchars($occ_name) ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="small text-success mt-1">Vacant</div>
                                                <?php endif; ?>
                                            </div>

                                            <div class="mt-2">
                                                <div class="bed-fee-display">
                                                    ₹<?= number_format($eff_fee, 2) ?>
                                                </div>
                                                <?php if ($has_ovr): ?>
                                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size: 0.65rem;" title="Individual Bed Charge Override">
                                                        Override
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted" style="font-size: 0.68rem;">(Room Default)</span>
                                                <?php endif; ?>

                                                <div class="bed-action-btns">
                                                    <button type="button" class="btn btn-sm btn-outline-primary" title="Edit individual bed charge" onclick="openBedFeeModal(<?= $room_id ?>, '<?= htmlspecialchars($room['room_no']) ?>', <?= $b_no ?>, '<?= htmlspecialchars($b_label) ?>', <?= $room_default_fee ?>, <?= $has_ovr ? $eff_fee : 'null' ?>)">
                                                        <i class="bi bi-currency-rupee"></i> Rent
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Remove this bed" onclick="handleRemoveBed(<?= $room_id ?>, <?= $b_no ?>, '<?= htmlspecialchars($b_label) ?>', <?= $is_avail ? 'true' : 'false' ?>, '<?= htmlspecialchars($occ_name, ENT_QUOTES) ?>')">
                                                        <i class="bi bi-trash3"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

        </main>
    </div>
</div>

<!-- ==================================================== -->
<!-- MODAL 1: CREATE NEW ROOM (MODULE 1)                  -->
<!-- ==================================================== -->
<div class="modal fade" id="createRoomModal" tabindex="-1" aria-labelledby="createRoomModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content shadow-lg border-0 rounded-4" id="createRoomForm">
            <input type="hidden" name="action" value="create_room">
            <div class="modal-header bg-primary text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="createRoomModalLabel">
                    <i class="bi bi-plus-circle-fill me-2"></i>Create New Room
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Room Number / Identifier <span class="text-danger">*</span></label>
                        <input type="text" name="room_no" class="form-control" placeholder="e.g. 101, 102, 201" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Room Name (Optional)</label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Raigad, Shivneri">
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Floor</label>
                        <input type="number" name="floor" class="form-control" value="1" min="0" max="20" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Room Type</label>
                        <select name="type" class="form-select" required>
                            <option value="Girls" selected>Girls</option>
                            <option value="Boys">Boys</option>
                            <option value="Staff">Staff</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Total Beds / Capacity <span class="text-danger">*</span></label>
                        <input type="number" name="capacity" class="form-control" value="4" min="1" max="20" required>
                        <span class="text-muted small">Will auto-create Bed 1 to Bed N.</span>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Default Monthly Bed Charge (₹)</label>
                        <input type="number" step="0.01" min="0" name="monthly_fee" class="form-control" placeholder="e.g. 2400.00" value="0.00" required>
                        <span class="text-muted small">All beds inherit this default charge.</span>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Room Description (Optional)</label>
                        <textarea name="description" class="form-control" rows="2" placeholder="e.g. Attached washroom, balcony view, east facing..."></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Status</label>
                        <select name="is_active" class="form-select">
                            <option value="1" selected>Active (Available for admission)</option>
                            <option value="0">Inactive (Under maintenance)</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light rounded-bottom-4">
                <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4 fw-semibold" id="btnSubmitCreateRoom">
                    <i class="bi bi-check-circle-fill me-1"></i> Create Room
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==================================================== -->
<!-- MODAL 2: EDIT ROOM DETAILS & CAPACITY (MODULE 2, 3, 6) -->
<!-- ==================================================== -->
<div class="modal fade" id="editRoomModal" tabindex="-1" aria-labelledby="editRoomModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content shadow-lg border-0 rounded-4" id="editRoomForm">
            <input type="hidden" name="action" value="update_room">
            <input type="hidden" name="room_id" id="editRoomId">
            <div class="modal-header bg-primary text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="editRoomModalLabel">
                    <i class="bi bi-pencil-square me-2"></i>Edit Room Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Room Number <span class="text-danger">*</span></label>
                        <input type="text" name="room_no" id="editRoomNo" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Room Name</label>
                        <input type="text" name="name" id="editRoomName" class="form-control">
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Floor</label>
                        <input type="number" name="floor" id="editRoomFloor" class="form-control" min="0" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Type</label>
                        <select name="type" id="editRoomType" class="form-select">
                            <option value="Girls">Girls</option>
                            <option value="Boys">Boys</option>
                            <option value="Staff">Staff</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Total Beds / Capacity <span class="text-danger">*</span></label>
                        <input type="number" name="capacity" id="editRoomCapacity" class="form-control" min="1" max="20" required>
                        <span class="text-muted small" id="editCapacityNotice"></span>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Default Monthly Charge (₹) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" name="monthly_fee" id="editRoomFee" class="form-control" required>
                    </div>

                    <!-- Module 6: Fee Apply Mode Options -->
                    <div class="col-12 p-3 bg-light rounded-3 border" id="feeApplyModeContainer">
                        <label class="form-label fw-bold text-dark mb-2">
                            <i class="bi bi-gear-fill text-primary me-1"></i>If Changing Default Charge, Apply As:
                        </label>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="fee_apply_mode" id="modeA" value="available_beds" checked>
                            <label class="form-check-label small" for="modeA">
                                <strong>Option A (Default):</strong> Apply to all available beds without individual override.
                            </label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="fee_apply_mode" id="modeB" value="all_beds">
                            <label class="form-check-label small" for="modeB">
                                <strong>Option B:</strong> Apply to all beds without override (student rent snapshots remain protected).
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="fee_apply_mode" id="modeC" value="future_only">
                            <label class="form-check-label small" for="modeC">
                                <strong>Option C:</strong> Save as new default for future beds only (freeze existing beds at old rate).
                            </label>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Room Description</label>
                        <textarea name="description" id="editRoomDesc" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Room Status</label>
                        <select name="is_active" id="editRoomIsActive" class="form-select">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light rounded-bottom-4">
                <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4 fw-semibold" id="btnSubmitEditRoom">
                    <i class="bi bi-check-circle-fill me-1"></i> Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==================================================== -->
<!-- MODAL 3: EDIT INDIVIDUAL BED CHARGE (MODULE 4, 5)    -->
<!-- ==================================================== -->
<div class="modal fade" id="editBedRentModal" tabindex="-1" aria-labelledby="editBedRentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content shadow-lg border-0 rounded-4" id="editBedRentForm">
            <input type="hidden" name="action" value="update_bed_fee">
            <input type="hidden" name="room_id" id="feeModalRoomId">
            <input type="hidden" name="bed_no" id="feeModalBedNo">
            <div class="modal-header bg-primary text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="editBedRentModalLabel">
                    <i class="bi bi-currency-rupee me-1"></i>Edit Bed Charge — <span id="feeModalBedLabel">Bed</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded-3 border mb-3">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted small">Room Default Monthly Charge:</span>
                        <strong class="text-primary" id="feeModalRoomDefault">₹0.00</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted small">Current Bed Effective Charge:</span>
                        <strong class="text-success" id="feeModalCurrentEffective">₹0.00</strong>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Custom Monthly Charge for this Bed (₹):</label>
                    <input type="number" step="0.01" min="0" name="custom_monthly_fee" id="feeModalCustomInput" class="form-control form-control-lg fw-bold text-primary" placeholder="Enter custom monthly fee (e.g. 2700)">
                    <span class="text-muted small">Set a specific rent override for this bed (e.g. window bed, AC bed, extra space).</span>
                </div>

                <div class="form-check p-3 bg-white rounded border">
                    <input class="form-check-input ms-0 me-2" type="checkbox" name="reset_default" id="feeModalResetCheck" value="1" onchange="toggleResetDefault(this)">
                    <label class="form-check-label fw-semibold text-secondary" for="feeModalResetCheck">
                        Reset to Room Default Rent (Remove custom override)
                    </label>
                </div>
            </div>
            <div class="modal-footer bg-light rounded-bottom-4">
                <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4 fw-semibold" id="btnSubmitBedFee">
                    <i class="bi bi-check-circle-fill me-1"></i> Save Bed Charge
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==================================================== -->
<!-- MODAL 4: OCCUPIED BED DELETION WARNING MODAL (MODULE 3) -->
<!-- ==================================================== -->
<div class="modal fade" id="bedWarningModal" tabindex="-1" aria-labelledby="bedWarningModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-danger rounded-4">
            <div class="modal-header bg-danger text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="bedWarningModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Bed Cannot Be Removed
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="display-4 text-danger mb-3"><i class="bi bi-shield-lock-fill"></i></div>
                <h5 class="fw-bold text-dark mb-3" id="bedWarningTitle">Bed is Currently Occupied</h5>
                <p class="text-secondary mb-0" id="bedWarningMessage" style="font-size: 1.05rem; line-height: 1.6;"></p>
            </div>
            <div class="modal-footer bg-light rounded-bottom-4">
                <button type="button" class="btn btn-danger px-4" data-bs-dismiss="modal">I Understand</button>
            </div>
        </div>
    </div>
</div>

<!-- ==================================================== -->
<!-- MODAL 5: STUDENT ALLOTMENT DETAILS MODAL              -->
<!-- ==================================================== -->
<div class="modal fade" id="bedStudentModal" tabindex="-1" aria-labelledby="bedStudentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 shadow">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title fw-bold" id="bedStudentModalLabel"><i class="bi bi-person-badge me-2"></i>Bed Allotment Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="text-center mb-3">
                    <div class="display-6 text-success"><i class="bi bi-person-check-fill"></i></div>
                    <h5 class="fw-bold mb-0 text-dark" id="modalStudentName">-</h5>
                    <span class="badge bg-primary mt-1" id="modalRoomBed">-</span>
                </div>
                <ul class="list-group list-group-flush border rounded-3">
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-muted"><i class="bi bi-telephone me-2"></i>Contact</span>
                        <strong id="modalStudentContact">-</strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-muted"><i class="bi bi-calendar-check me-2"></i>Allocation Date</span>
                        <strong id="modalAllotDate">-</strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-muted"><i class="bi bi-currency-rupee me-2"></i>Agreed Monthly Fee</span>
                        <strong class="text-success" id="modalMonthlyFee">-</strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-muted"><i class="bi bi-circle-fill text-success me-2" style="font-size:0.6rem;"></i>Status</span>
                        <span class="badge bg-success" id="modalStatusBadge">Active / Occupied</span>
                    </li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Live Search Filtering for Room Cards
document.getElementById('roomSearchInput').addEventListener('input', function() {
    const q = this.value.toLowerCase().trim();
    document.querySelectorAll('.room-card').forEach(card => {
        const no = (card.getAttribute('data-roomno') || '').toLowerCase();
        const name = (card.getAttribute('data-roomname') || '').toLowerCase();
        const fl = (card.getAttribute('data-floor') || '').toLowerCase();
        if (no.includes(q) || name.includes(q) || fl.includes(q)) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
});

// Edit Room Modal Opener
function openEditRoomModal(room) {
    document.getElementById('editRoomId').value = room.id;
    document.getElementById('editRoomNo').value = room.room_no;
    document.getElementById('editRoomName').value = room.name || '';
    document.getElementById('editRoomFloor').value = room.floor;
    document.getElementById('editRoomType').value = room.type;
    document.getElementById('editRoomCapacity').value = room.capacity;
    document.getElementById('editRoomFee').value = parseFloat(room.monthly_fee || 0).toFixed(2);
    document.getElementById('editRoomDesc').value = room.description || '';
    document.getElementById('editRoomIsActive').value = room.is_active;

    const notice = document.getElementById('editCapacityNotice');
    if (room.occupied_count > 0) {
        notice.textContent = `Warning: ${room.occupied_count} bed(s) currently occupied. Capacity cannot be reduced below ${room.occupied_count}.`;
        notice.className = 'text-warning small d-block';
        document.getElementById('editRoomCapacity').min = room.occupied_count;
    } else {
        notice.textContent = 'Min capacity is 1.';
        notice.className = 'text-muted small d-block';
        document.getElementById('editRoomCapacity').min = 1;
    }

    const modal = new bootstrap.Modal(document.getElementById('editRoomModal'));
    modal.show();
}

// Add Bed To Room
function addBedToRoom(roomId, roomNo) {
    if (!confirm(`Are you sure you want to add an additional bed to Room ${roomNo}?`)) return;
    
    const formData = new FormData();
    formData.append('action', 'add_bed');
    formData.append('room_id', roomId);
    formData.append('ajax', '1');

    fetch('rooms.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                location.reload();
            } else {
                alert('Error adding bed: ' + res.message);
            }
        })
        .catch(err => alert('Request failed: ' + err));
}

// Handle Remove Bed (With Occupied Bed Check!)
function handleRemoveBed(roomId, bedNo, bedLabel, isAvailable, occupantName) {
    if (!isAvailable) {
        // MODULE 3 REQUIREMENT: Show clear warning and block deletion
        document.getElementById('bedWarningTitle').textContent = `Cannot Remove ${bedLabel}`;
        document.getElementById('bedWarningMessage').innerHTML = 
            `Cannot remove <strong>${bedLabel}</strong>. Bed is currently occupied by student <strong>${occupantName}</strong>.<br><br>Please reallocate or vacate the student before removing this bed.`;
        const warnModal = new bootstrap.Modal(document.getElementById('bedWarningModal'));
        warnModal.show();
        return;
    }

    if (!confirm(`Are you sure you want to remove ${bedLabel}? This will reduce the room's total capacity.`)) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'remove_bed');
    formData.append('room_id', roomId);
    formData.append('bed_no', bedNo);
    formData.append('ajax', '1');

    fetch('rooms.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                location.reload();
            } else {
                alert('Error removing bed: ' + res.message);
            }
        })
        .catch(err => alert('Request failed: ' + err));
}

// Open Bed Fee Override Modal
function openBedFeeModal(roomId, roomNo, bedNo, bedLabel, roomDefaultFee, customFee) {
    document.getElementById('feeModalRoomId').value = roomId;
    document.getElementById('feeModalBedNo').value = bedNo;
    document.getElementById('feeModalBedLabel').textContent = `Room ${roomNo} • ${bedLabel}`;
    document.getElementById('feeModalRoomDefault').textContent = '₹' + parseFloat(roomDefaultFee).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    
    const effFee = (customFee !== null && customFee !== undefined) ? customFee : roomDefaultFee;
    document.getElementById('feeModalCurrentEffective').textContent = '₹' + parseFloat(effFee).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    
    const customInput = document.getElementById('feeModalCustomInput');
    const resetCheck = document.getElementById('feeModalResetCheck');
    
    if (customFee !== null && customFee !== undefined) {
        customInput.value = parseFloat(customFee).toFixed(2);
        customInput.disabled = false;
        resetCheck.checked = false;
    } else {
        customInput.value = '';
        customInput.placeholder = `Inherits default: ₹${parseFloat(roomDefaultFee).toFixed(2)}`;
        customInput.disabled = false;
        resetCheck.checked = true;
    }

    const modal = new bootstrap.Modal(document.getElementById('editBedRentModal'));
    modal.show();
}

function toggleResetDefault(checkbox) {
    const customInput = document.getElementById('feeModalCustomInput');
    if (checkbox.checked) {
        customInput.value = '';
        customInput.disabled = true;
    } else {
        customInput.disabled = false;
        customInput.focus();
    }
}

// Confirm Delete Room
function confirmDeleteRoom(roomId, roomNo, occupiedCount) {
    if (occupiedCount > 0) {
        alert(`Cannot delete Room ${roomNo}. This room currently has ${occupiedCount} occupied bed(s). You must vacate or transfer all students before deleting this room.`);
        return;
    }
    if (!confirm(`Are you sure you want to permanently delete Room ${roomNo} and all its beds? This action cannot be undone.`)) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'delete_room');
    formData.append('room_id', roomId);
    formData.append('ajax', '1');

    fetch('rooms.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                location.reload();
            } else {
                alert('Cannot delete room: ' + res.message);
            }
        })
        .catch(err => alert('Request failed: ' + err));
}

// Student Allotment Details Modal
function openStudentModalFromBed(data) {
    if (!data) return;
    document.getElementById('modalStudentName').textContent = data.name || 'N/A';
    document.getElementById('modalRoomBed').textContent = 'Room ' + data.room + ' • Bed ' + data.bed;
    document.getElementById('modalStudentContact').textContent = data.contact || 'Not Provided';
    document.getElementById('modalAllotDate').textContent = data.allotDate || '-';
    document.getElementById('modalMonthlyFee').textContent = '₹' + parseFloat(data.fee || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('modalStatusBadge').textContent = data.status || 'Occupied';
    const modalEl = document.getElementById('bedStudentModal');
    if (modalEl) {
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
    }
}
</script>

<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<?php include 'includes/footer.php'; ?>
