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

$page_title = "Rooms Master | Dnyanashree Girls Hostel";
include 'includes/header.php';
include 'includes/config.php';
include_once 'includes/functions.php';

$message = '';

// --- ADD NEW ROOM ---
if (isset($_POST['add_room'])) {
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
    $new_id = createHostelRoom($conn, $data, $err);
    if ($new_id) {
        $message = "<div class='alert alert-success alert-dismissible fade show'><strong>Success!</strong> Room {$data['room_no']} created successfully with {$data['capacity']} beds.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } else {
        $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Error adding room:</strong> " . htmlspecialchars($err ?: 'Unknown error') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

// --- UPDATE ROOM ---
if (isset($_POST['update_room'])) {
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
    if ($res) {
        $message = "<div class='alert alert-success alert-dismissible fade show'><strong>Success!</strong> Room updated successfully.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } else {
        $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Error updating room:</strong> " . htmlspecialchars($err ?: 'Unknown error') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

// --- DELETE ROOM ---
if (isset($_GET['delete'])) {
    $room_id = intval($_GET['delete']);
    $err = null;
    if (deleteHostelRoom($conn, $room_id, $err)) {
        $message = "<div class='alert alert-success alert-dismissible fade show'>Room deleted successfully.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    } else {
        $message = "<div class='alert alert-danger alert-dismissible fade show'><strong>Cannot Delete Room:</strong> " . htmlspecialchars($err ?: 'Error deleting room') . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
    }
}

// --- FETCH ROOMS ---
$rooms = $conn->query("
    SELECT r.*, 
           (SELECT COUNT(*) FROM room_allotments WHERE room_id = r.id AND status = 'allocated') AS occupied_count,
           (SELECT COUNT(*) FROM admission_applications WHERE allocated_room_id = r.id AND status = 'pending' AND allocated_bed_no > 0) AS reserved_count
    FROM rooms r 
    ORDER BY r.floor ASC, r.room_no ASC
");
?>

<style>
body { background:#f8fafc; }
.main-top-margin { margin-top: clamp(3.5rem, 5.5rem, 6.5rem); padding-bottom:1rem; }
.card { border:none; border-radius:12px; }
.table thead th { background:#0d6efd; color:#fff; text-align:center; }
.table td, .table th { text-align:center; vertical-align:middle; }
.form-control, .form-select { border-radius:8px; }
.btn-primary { background:#0d6efd; border:none; border-radius:6px; }
.btn-warning, .btn-danger { border-radius:6px; }
.btn:hover { opacity:0.9; }

/* Modal Design */
.modal { z-index: 99999 !important; background: rgba(0,0,0,0.45); }
.modal-dialog { max-width: 720px; margin: 6vh auto; }
.modal-content { border-radius: 12px; box-shadow: 0 8px 32px rgba(13,110,253,0.12); border: none; overflow: hidden; }
.modal-header { background: linear-gradient(90deg,#0d6efd 0%, #2563eb 100%); color: #fff; border-bottom: none; padding: 1rem 1.25rem; }
.modal-title { font-weight:600; }
.modal-body { padding: 1.25rem; background: #fff; }
.modal-footer { border-top: none; padding: 0.9rem 1.25rem; background: #fafbfd; }

@media (max-width: 768px) {
    .table thead { display: none; }
    .table, .table tbody, .table tr, .table td { display: block; width: 100%; }
    .table tr { margin-bottom: 0.85rem; border: 1px solid #e9ecef; border-radius: 8px; padding: 0.6rem; background: #fff; }
    .table td { padding: 0.35rem 0.6rem; text-align: left; border: none; display: flex; justify-content: space-between; align-items: center; }
    .table td[data-label]::before { content: attr(data-label) ": "; font-weight: 600; color: #495057; margin-right: 0.5rem; width: 40%; display: inline-block; }
    .table td[data-label="#"]::before { width: auto; }
    .table td[data-label="Action"] { padding-top: 0.4rem; }
    .table td .btn { margin-left: 0.35rem; }
}
</style>

<div class="container-fluid main-top-margin">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h4 class="text-primary fw-bold mb-0"><i class="bi bi-building"></i> Rooms Master</h4>
                <a href="rooms.php" class="btn btn-primary btn-sm shadow-sm">
                    <i class="bi bi-grid-3x3-gap-fill me-1"></i> Visual Bed Management Grid
                </a>
            </div>

            <?php if(!empty($message)) echo $message; ?>

            <!-- Add New Room Form -->
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-primary text-white fw-semibold">
                    <i class="bi bi-plus-circle-fill me-1"></i> Add New Room
                </div>
                <div class="card-body">
                    <form method="POST" class="row g-3">
                        <div class="col-6 col-md-2">
                            <label class="form-label fw-semibold">Room No <span class="text-danger">*</span></label>
                            <input type="text" name="room_no" class="form-control" placeholder="e.g. 101" required>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label fw-semibold">Room Name</label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. Raigad">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label fw-semibold">Type</label>
                            <select name="type" class="form-select" required>
                                <option value="Girls">Girls</option>
                                <option value="Boys">Boys</option>
                                <option value="Staff">Staff</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label fw-semibold">Capacity <span class="text-danger">*</span></label>
                            <input type="number" name="capacity" min="1" max="20" value="4" class="form-control" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label fw-semibold">Monthly Fee (₹)</label>
                            <input type="number" step="0.01" min="0" name="monthly_fee" class="form-control" placeholder="e.g. 2400.00" value="0.00">
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label fw-semibold">Floor</label>
                            <input type="number" name="floor" class="form-control" value="1" min="0" required>
                        </div>
                        <div class="col-6 col-md-1">
                            <label class="form-label fw-semibold">Status</label>
                            <select name="is_active" class="form-select">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-10">
                            <label class="form-label fw-semibold">Description (Optional)</label>
                            <input type="text" name="description" class="form-control" placeholder="e.g. Balcony view, attached bath...">
                        </div>
                        <div class="col-12 col-md-2 d-flex align-items-end">
                            <button type="submit" name="add_room" class="btn btn-primary w-100 fw-semibold">
                                <i class="bi bi-plus-lg me-1"></i> Add Room
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Rooms Table -->
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white fw-semibold">Rooms List</div>
                <div class="card-body table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Room No</th>
                                <th>Name</th>
                                <th>Type</th>
                                <th>Floor</th>
                                <th>Capacity</th>
                                <th>Monthly Fee (₹)</th>
                                <th>Occupancy</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $i = 1;
                            $modals = '';
                            while($row = $rooms->fetch_assoc()): 
                                $occupied = (int)$row['occupied_count'];
                                $capacity = (int)$row['capacity'];
                                $is_active = (int)($row['is_active'] ?? 1);
                            ?>
                            <tr>
                                <td data-label="#"><?= $i++; ?></td>
                                <td data-label="Room No"><span class="fw-bold"><?= htmlspecialchars($row['room_no']); ?></span></td>
                                <td data-label="Name"><?= htmlspecialchars($row['name'] ?: '-'); ?></td>
                                <td data-label="Type"><?= htmlspecialchars($row['type']); ?></td>
                                <td data-label="Floor"><?= htmlspecialchars($row['floor']); ?></td>
                                <td data-label="Capacity"><?= $capacity; ?> Beds</td>
                                <td data-label="Monthly Fee" class="fw-bold text-success">₹<?= number_format($row['monthly_fee'], 2); ?></td>
                                <td data-label="Occupancy">
                                    <span class="badge bg-<?= ($occupied >= $capacity) ? 'danger' : 'info text-dark' ?>">
                                        <?= $occupied ?> / <?= $capacity ?> Occupied
                                    </span>
                                </td>
                                <td data-label="Status">
                                    <span class="badge bg-<?= $is_active ? 'success' : 'secondary' ?>">
                                        <?= $is_active ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                                <td data-label="Action">
                                    <div class="d-flex justify-content-center gap-1 flex-wrap">
                                        <a href="rooms.php#roomCard_<?= $row['id'] ?>" class="btn btn-outline-primary btn-sm" title="View Bed Grid">
                                            <i class="bi bi-grid-3x3-gap-fill"></i> Beds
                                        </a>
                                        <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#editRoom<?= $row['id'] ?>" title="Edit Room">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <a href="?delete=<?= $row['id'] ?>" onclick="return confirm('Are you sure you want to delete Room <?= htmlspecialchars($row['room_no']) ?>? Note: Rooms with active students cannot be deleted.')" class="btn btn-danger btn-sm" title="Delete Room">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <?php 
                            ob_start(); ?>
                            <!-- Edit Room Modal -->
                            <div class="modal fade" id="editRoom<?= $row['id'] ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                                    <form method="POST" class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i> Edit Room - <?= htmlspecialchars($row['room_no']) ?></h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <input type="hidden" name="room_id" value="<?= $row['id'] ?>">
                                            
                                            <div class="row g-3 text-start">
                                                <div class="col-12 col-md-6">
                                                    <label class="form-label fw-semibold">Room No <span class="text-danger">*</span></label>
                                                    <input type="text" name="room_no" class="form-control" value="<?= htmlspecialchars($row['room_no']) ?>" required>
                                                </div>
                                                <div class="col-12 col-md-6">
                                                    <label class="form-label fw-semibold">Room Name</label>
                                                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($row['name']) ?>">
                                                </div>
                                                <div class="col-12 col-md-6">
                                                    <label class="form-label fw-semibold">Type</label>
                                                    <select name="type" class="form-select">
                                                        <option <?= ($row['type']=='Girls'?'selected':'') ?>>Girls</option>
                                                        <option <?= ($row['type']=='Boys'?'selected':'') ?>>Boys</option>
                                                        <option <?= ($row['type']=='Staff'?'selected':'') ?>>Staff</option>
                                                        <option <?= ($row['type']=='Other'?'selected':'') ?>>Other</option>
                                                    </select>
                                                </div>
                                                <div class="col-12 col-md-6">
                                                    <label class="form-label fw-semibold">Capacity <span class="text-danger">*</span></label>
                                                    <input type="number" name="capacity" min="<?= max(1, $occupied) ?>" max="20" class="form-control" value="<?= htmlspecialchars($row['capacity']) ?>" required>
                                                    <?php if ($occupied > 0): ?>
                                                        <small class="text-warning d-block">Note: Min capacity is <?= $occupied ?> (currently occupied beds).</small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="col-12 col-md-6">
                                                    <label class="form-label fw-semibold">Monthly Fee (₹)</label>
                                                    <input type="number" step="0.01" min="0" name="monthly_fee" class="form-control" value="<?= htmlspecialchars($row['monthly_fee']) ?>" required>
                                                </div>
                                                <div class="col-12 col-md-6">
                                                    <label class="form-label fw-semibold">Floor</label>
                                                    <input type="number" name="floor" class="form-control" value="<?= htmlspecialchars($row['floor']) ?>" min="0" required>
                                                </div>
                                                <div class="col-12 col-md-12">
                                                    <label class="form-label fw-semibold">Status</label>
                                                    <select name="is_active" class="form-select">
                                                        <option value="1" <?= ($is_active ? 'selected' : '') ?>>Active</option>
                                                        <option value="0" <?= (!$is_active ? 'selected' : '') ?>>Inactive</option>
                                                    </select>
                                                </div>

                                                <!-- Fee Apply Mode Options -->
                                                <div class="col-12 p-3 bg-light rounded border">
                                                    <label class="form-label fw-bold text-dark mb-2">
                                                        <i class="bi bi-gear-fill text-primary me-1"></i>If Changing Default Charge, Apply As:
                                                    </label>
                                                    <div class="form-check mb-1">
                                                        <input class="form-check-input" type="radio" name="fee_apply_mode" id="masterModeA_<?= $row['id'] ?>" value="available_beds" checked>
                                                        <label class="form-check-label small" for="masterModeA_<?= $row['id'] ?>">
                                                            <strong>Option A:</strong> Apply to all available beds without override.
                                                        </label>
                                                    </div>
                                                    <div class="form-check mb-1">
                                                        <input class="form-check-input" type="radio" name="fee_apply_mode" id="masterModeB_<?= $row['id'] ?>" value="all_beds">
                                                        <label class="form-check-label small" for="masterModeB_<?= $row['id'] ?>">
                                                            <strong>Option B:</strong> Apply to all beds without override (student snapshots protected).
                                                        </label>
                                                    </div>
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="radio" name="fee_apply_mode" id="masterModeC_<?= $row['id'] ?>" value="future_only">
                                                        <label class="form-check-label small" for="masterModeC_<?= $row['id'] ?>">
                                                            <strong>Option C:</strong> Save as new default for future beds only.
                                                        </label>
                                                    </div>
                                                </div>

                                                <div class="col-12">
                                                    <label class="form-label fw-semibold">Description</label>
                                                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($row['description'] ?? '') ?></textarea>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="submit" name="update_room" class="btn btn-primary px-4 fw-semibold">Save Changes</button>
                                            <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            <?php
                            $modals .= ob_get_clean();
                            endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Render modals -->
<?php echo $modals; ?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<?php include 'includes/footer.php'; ?>
