<?php
session_start();
include 'includes/config.php';

// --- Role-Based Access Control ---
if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

// Allowed roles for this page
$allowed_roles = ['admin', 'superadmin', 'warden'];

if (!in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Room & Bed Wise Student Report | Dnyanashree Girls Hostel";
include 'includes/header.php';

// Fetch room data
$rooms_res = $conn->query("
    SELECT 
        r.id AS room_id, r.room_no, r.name AS room_name, r.capacity, r.floor,
        (SELECT COUNT(*) FROM room_allotments ra WHERE ra.room_id = r.id AND ra.status = 'allocated') AS occupied_beds
    FROM rooms r
    ORDER BY r.floor, r.room_no
");

if ($rooms_res === false) {
    die('Database error: ' . $conn->error);
}

// Fetch all students
$students_query = $conn->query("
    SELECT s.full_name, s.application_no, s.photo, s.guardian_name, s.guardian_contact, 
           s.college, s.field, s.years, ra.bed_no, ra.room_id
    FROM students s
    JOIN room_allotments ra ON s.id = ra.student_id
    WHERE ra.status = 'allocated'
    ORDER BY ra.room_id, ra.bed_no ASC
");

$students_by_room = [];
if ($students_query) {
    while ($s = $students_query->fetch_assoc()) {
        $students_by_room[$s['room_id']][] = $s;
    }
    // Free the result set immediately
    $students_query->free();
}

// Prepare lists for filters (to free results immediately)
$floors_res = $conn->query("SELECT DISTINCT floor FROM rooms ORDER BY floor");
$roomList_res = $conn->query("SELECT room_no, name, floor FROM rooms ORDER BY floor, room_no");

?>

<style>
/* ======== Global & Layout ======== */
html, body {
    height: 100%;
    background-color: #f8f9fa;
    font-family: 'Segoe UI', sans-serif;
    display: flex;
    flex-direction: column;
}

.main-content {
    flex: 1 0 auto;
    margin-top: 5rem;
    margin-left: 260px; /* Adjust for sidebar */
    padding: 0 1rem 3rem 1rem;
}

@media (max-width: 992px) {
    .main-content {
        margin-left: 0;
        padding: 0 1rem 3rem 1rem;
    }
}

footer {
    flex-shrink: 0;
    background: #0d6efd;
    color: #fff;
    text-align: center;
    padding: 10px 0;
    font-size: 0.9rem;
}

/* ======== Typography & Filters ======== */
.page-title {
    font-weight: 700;
    color: #0d6efd;
    letter-spacing: 0.5px;
}

.filter-bar {
    background: #ffffff;
    padding: 1rem 1.5rem;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    margin-bottom: 2rem;
}

.filter-bar select {
    border-radius: 8px;
    font-size: 0.9rem;
}

/* ======== Cards ======== */
.card {
    border: none;
    border-radius: 16px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    margin-bottom: 2rem;
    transition: all 0.2s ease-in-out;
}
.card:hover { transform: translateY(-2px); }

.card-header {
    background: linear-gradient(90deg, #0d6efd, #0b5ed7);
    color: #fff;
    font-weight: 600;
    border-radius: 16px 16px 0 0;
    padding: 1rem 1.25rem;
}

.room-info {
    background: #f1f5ff;
    border-bottom: 1px solid #dee2e6;
    padding: 0.8rem 1.25rem;
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
}
.room-info span { margin: 4px 12px; font-size: 0.95rem; color: #333; }

.table thead th {
    background: #0d6efd;
    color: #fff;
    text-align: center;
    font-size: 0.9rem;
}
.table tbody td { text-align: center; vertical-align: middle; font-size: 0.9rem; }
.table tbody tr:hover { background-color: #f0f5ff; }
.table img { height:50px; border-radius:5px; object-fit: cover; }

.card-footer {
    background: #f8f9fa;
    border-top: 1px solid #dee2e6;
    border-radius: 0 0 16px 16px;
    padding: 0.8rem 1.25rem;
}

.btn { border-radius: 8px; padding: 6px 14px; font-size: 0.9rem; }

/* Hide on print */
@media print {
    .filter-bar, footer, .btn-success { display: none !important; }
    .main-content { margin-left: 0; margin-top: 0; padding: 0; }
    .card { page-break-inside: avoid; }
    .room-card { margin-bottom: 1rem; }
}

/* ======== Responsive ======== */
@media (max-width: 768px) {
    .room-info { display: block; text-align: left; }
    .room-info span { display: block; margin: 3px 0; }
    .filter-bar { padding: 1rem; }
    .card-header, .card-footer { text-align: center; }
}
</style>

<div class="main-content">
    <div class="container-fluid">
        <div class="text-center mb-4">
            <h4 class="page-title"><i class="bi bi-people-fill me-2"></i>Room & Bed Wise Student Report</h4>
            <p class="text-muted mb-0">Filter and view students allocated room-wise.</p>
        </div>

        <div class="filter-bar">
            <div class="row g-3 align-items-end">
                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-semibold text-secondary">Floor</label>
                    <select id="filterFloor" class="form-select">
                        <option value="">All Floors</option>
                        <?php
                        if ($floors_res) {
                            while($f = $floors_res->fetch_assoc()){
                                echo '<option value="'.htmlspecialchars($f['floor']).'">Floor '.$f['floor'].'</option>';
                            }
                            $floors_res->free();
                        }
                        ?>
                    </select>
                </div>

                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-semibold text-secondary">Room Name/No.</label>
                    <select id="filterRoom" class="form-select">
                        <option value="">All Rooms</option>
                        <?php
                        if ($roomList_res) {
                            while($r = $roomList_res->fetch_assoc()){
                                // Store room_no and room_name concatenated for JS comparison
                                $value = strtolower(trim($r['name'].' '.$r['room_no']));
                                echo '<option value="'.htmlspecialchars($value).'">'.$r['room_no'].' - '.htmlspecialchars($r['name']).' (Floor '.$r['floor'].')</option>';
                            }
                            $roomList_res->free();
                        }
                        ?>
                    </select>
                </div>

                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-semibold text-secondary">Availability</label>
                    <select id="filterAvailability" class="form-select">
                        <option value="">All</option>
                        <option value="Available">Available</option>
                        <option value="Full">Full</option>
                    </select>
                </div>

                <div class="col-md-3 col-sm-6">
                    <label class="form-label fw-semibold text-secondary">Occupancy</label>
                    <select id="filterOccupancy" class="form-select">
                        <option value="">All</option>
                        <option value="occupied">Occupied (Has students)</option>
                        <option value="empty">Empty (No students)</option>
                    </select>
                </div>
            </div>
        </div>

        <div id="roomContainer">
            <?php while($room = $rooms_res->fetch_assoc()):
                $available = $room['capacity'] - $room['occupied_beds'];
                $status = ($available > 0) ? "Available" : "Full";
                $students = $students_by_room[$room['room_id']] ?? [];
            ?>
            <div class="card shadow-sm room-card" 
                data-floor="<?= htmlspecialchars($room['floor']); ?>"
                data-room="<?= htmlspecialchars(strtolower(trim($room['room_name'].' '.$room['room_no']))); ?>"
                data-status="<?= $status; ?>"
                data-occupancy="<?= (!empty($students) ? 'occupied' : 'empty'); ?>">
                
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                    <span><i class="bi bi-building me-1"></i><strong>Room <?= htmlspecialchars($room['room_no']); ?> - <?= htmlspecialchars($room['room_name']); ?></strong></span>
                    <span class="small fst-italic">Floor: <?= htmlspecialchars($room['floor']); ?></span>
                </div>

                <div class="room-info">
                    <span><strong>Capacity:</strong> <?= $room['capacity']; ?></span>
                    <span><strong>Occupied:</strong> <span class="badge bg-info"><?= $room['occupied_beds']; ?></span></span>
                    <span><strong>Available:</strong> <span class="badge bg-success"><?= $available; ?></span></span>
                    <span><strong>Status:</strong> <span class="badge bg-<?= ($status=='Available'?'success':'danger') ?>"><?= $status; ?></span></span>
                </div>

                <div class="card-body table-responsive" id="roomSection<?= $room['room_id'] ?>">
                    <?php if(!empty($students)): ?>
                    <table class="table table-bordered align-middle">
                        <thead>
                            <tr>
                                <th>Bed No</th>
                                <th>Photo</th>
                                <th>Student Name</th>
                                <th>Application No</th>
                                <th>Guardian Name</th>
                                <th>Guardian Contact</th>
                                <th>College</th>
                                <th>Field</th>
                                <th>Year</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($students as $s): ?>
                            <tr>
                                <td><?= htmlspecialchars($s['bed_no']); ?></td>
                                <td>
                                    <?php 
                                    $photoPath = $s['photo'];
                                    // Remove '../' or other relative pathing if necessary for URL access
                                    $photoUrl = str_replace('../', '', $photoPath); 
                                    if(!empty($photoUrl) && file_exists($photoUrl)): ?>
                                        <img src="<?= htmlspecialchars($photoUrl); ?>" alt="Photo" style="height:50px;">
                                    <?php else: ?>
                                        <span class="text-muted">No Photo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-start"><?= htmlspecialchars($s['full_name']); ?></td>
                                <td><?= htmlspecialchars($s['application_no']); ?></td>
                                <td><?= htmlspecialchars($s['guardian_name'] ?: '—'); ?></td>
                                <td><?= htmlspecialchars($s['guardian_contact'] ?: '—'); ?></td>
                                <td class="text-start"><?= htmlspecialchars($s['college']); ?></td>
                                <td class="text-start"><?= htmlspecialchars($s['field']); ?></td>
                                <td><?= htmlspecialchars($s['years']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                        <div class="text-center text-muted py-3">No students allocated to this room.</div>
                    <?php endif; ?>
                </div>

                <div class="card-footer text-end">
                    <button class="btn btn-success btn-sm" onclick="printRoom('<?= $room['room_id'] ?>')">
                        <i class="bi bi-printer"></i> Print Report
                    </button>
                </div>
            </div>
            <?php endwhile; 
            // Free the last result set
            $rooms_res->free();
            ?>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
const filterFloor = document.getElementById('filterFloor');
const filterRoom = document.getElementById('filterRoom');
const filterAvailability = document.getElementById('filterAvailability');
const filterOccupancy = document.getElementById('filterOccupancy');
const roomCards = document.querySelectorAll('.room-card');

function applyFilters() {
    const floor = filterFloor.value.toLowerCase();
    const room = filterRoom.value.toLowerCase();
    const status = filterAvailability.value;
    const occupancy = filterOccupancy.value;

    let anyVisible = false;
    // Remove "No Results" message before checking
    document.querySelectorAll('#noResults').forEach(e => e.remove());

    roomCards.forEach(card => {
        // Data attributes are already lowercased for floor and room (where needed)
        const matchesFloor = !floor || card.dataset.floor.toLowerCase() === floor;
        const matchesRoom = !room || card.dataset.room === room;
        const matchesStatus = !status || card.dataset.status === status;
        const matchesOccupancy = !occupancy || card.dataset.occupancy === occupancy;

        if (matchesFloor && matchesRoom && matchesStatus && matchesOccupancy) {
            card.style.display = ''; // Show the card
            anyVisible = true;
        } else {
            card.style.display = 'none'; // Hide the card
        }
    });

    if (!anyVisible) {
        document.getElementById('roomContainer').insertAdjacentHTML('beforeend', 
            '<div id="noResults" class="text-center text-muted py-4"><i class="bi bi-exclamation-circle me-1"></i>No matching rooms found based on the selected filters.</div>'
        );
    }
}

[filterFloor, filterRoom, filterAvailability, filterOccupancy].forEach(el => {
    el.addEventListener('change', applyFilters);
});

// Run filters on page load to display all cards initially (since they start hidden with style="display:none;")
document.addEventListener('DOMContentLoaded', function() {
    applyFilters();
});


function printRoom(roomId) {
    const card = document.querySelector(`#roomSection${roomId}`).closest('.card');
    const header = card.querySelector('.card-header').outerHTML;
    const info = card.querySelector('.room-info').outerHTML;
    const table = card.querySelector('.card-body').innerHTML;
    const roomTitle = card.querySelector('.card-header strong').textContent;

    // Create a new window for printing
    const win = window.open('', '_blank', 'height=700,width=1000');
    win.document.write('<html><head><title>Hostel Room Report: ' + roomTitle + '</title>');
    
    // Add Bootstrap and custom print styles
    win.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css">');
    win.document.write('<style>body{padding:1rem;} .card-header{background:#0d6efd;color:#fff;padding:10px;border-radius:6px;margin-bottom:10px;} .room-info{border:1px solid #ddd; padding:8px;} table{width:100%;border-collapse:collapse;margin-top:15px;} th,td{border:1px solid #dee2e6;text-align:center;padding:6px;font-size:10pt;} .text-start{text-align:left !important;} img{height:50px;border-radius:4px; object-fit: cover;} @media print { .badge{border: 1px solid #000;}}</style>');
    
    win.document.write('</head><body>');
    win.document.write(header + info + table);
    win.document.write('</body></html>');
    
    win.document.close();
    win.focus();
    
    // Use a small delay for print readiness
    setTimeout(() => {
        win.print();
        win.close();
    }, 500);
}
</script>

<?php 
include 'includes/footer.php'; 
// The initial query result needs to be freed if it wasn't done inside the loop
// Since the loop uses fetch_assoc, the $rooms_res will have been fully consumed.
// No explicit free is necessary here, but keeping $rooms_res->free() after the loop is good practice.
?>