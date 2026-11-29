<?php
// staff-roster-events.php
// Fetches duty roster events for FullCalendar

session_start();
include 'includes/config.php';
header('Content-Type: application/json');

// 🔒 Security check
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized access']);
    exit();
}

// 📅 Get calendar date range (from FullCalendar)
$start_date = $_GET['start'] ?? date('Y-m-01');
$end_date = $_GET['end'] ?? date('Y-m-t');

// 🌙 Shift & Block Mappings
$shift_map = [
    1 => 'Day Shift',
    2 => 'Night Shift'
];

$block_map = [
    1 => 'Block A',
    2 => 'Block B',
    3 => 'Main Entrance',
    4 => 'Kitchen',
    5 => 'Garden'
];

// 🎨 Shift Colors
$colors = [
    'Day Shift' => '#28a745',  // Green
    'Night Shift' => '#dc3545' // Red
];

$events = [];

// 🧾 Fetch data from DB
$sql = "
    SELECT 
        hs.name, hs.designation, 
        srs.roster_date, srs.duty_shift, srs.assigned_block
    FROM staff_roster_schedule srs
    JOIN hostel_staff hs ON hs.id = srs.staff_id
    WHERE hs.status='Active' 
      AND srs.roster_date BETWEEN ? AND ?
    ORDER BY srs.roster_date ASC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();

// 🧩 Process each record
while ($row = $result->fetch_assoc()) {
    $shift_id = intval($row['duty_shift']);
    $block_id = intval($row['assigned_block']);

    $shift_text = $shift_map[$shift_id] ?? "Unknown Shift ($shift_id)";
    $block_text = $block_map[$block_id] ?? "Block #$block_id";
    $color = $colors[$shift_text] ?? '#6c757d'; // Default gray

    $events[] = [
        'title' => "{$row['name']} ({$row['designation']}) - $shift_text - $block_text",
        'start' => $row['roster_date'],
        'allDay' => true,
        'backgroundColor' => $color,
        'borderColor' => $color,
    ];
}

$stmt->close();
echo json_encode($events);
?>
