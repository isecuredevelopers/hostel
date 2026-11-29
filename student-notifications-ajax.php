<?php
session_start();
header('Content-Type: application/json');

include 'includes/config.php';
include_once 'includes/functions.php';

// Ensure user is authenticated as student
if (!isset($_SESSION['STUDENT_ID']) || ($_SESSION['STUDENT_ROLE'] ?? null) !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = (int)$_SESSION['STUDENT_ID'];

// Resolve student profile ID (students.id)
$stu_q = $conn->prepare("SELECT id FROM students WHERE user_id = ? LIMIT 1");
$stu_q->bind_param("i", $user_id);
$stu_q->execute();
$stu_res = $stu_q->get_result()->fetch_assoc();
$stu_q->close();

if (!$stu_res) {
    echo json_encode(['success' => false, 'message' => 'Student record not found']);
    exit();
}

$student_id = (int)$stu_res['id'];
$action = trim($_GET['action'] ?? $_POST['action'] ?? '');

switch ($action) {
    case 'get_unread':
        // 1. Run 7-day fee due scanner
        checkAndGenerateFeeDueNotifications($conn, $student_id);

        // 2. Fetch unread notifications
        $q = $conn->prepare("
            SELECT id, type, title, message, link_url, related_id, month_key, is_read, browser_notified, created_at
            FROM student_notifications
            WHERE student_id = ? AND is_read = 0
            ORDER BY id DESC
            LIMIT 10
        ");
        $q->bind_param("i", $student_id);
        $q->execute();
        $res = $q->get_result();
        $notifications = [];
        while ($r = $res->fetch_assoc()) {
            $r['created_fmt'] = formatUIDate($r['created_at']);
            $notifications[] = $r;
        }
        $q->close();

        $unread_count = getStudentUnreadNotificationCount($conn, $student_id);

        echo json_encode([
            'success' => true,
            'unread_count' => $unread_count,
            'notifications' => $notifications
        ]);
        break;

    case 'mark_read':
        $notif_id = intval($_POST['id'] ?? $_GET['id'] ?? 0);
        $ok = markStudentNotificationRead($conn, $notif_id, $student_id);
        echo json_encode(['success' => (bool)$ok]);
        break;

    case 'mark_all_read':
        $ok = markAllStudentNotificationsRead($conn, $student_id);
        echo json_encode(['success' => (bool)$ok]);
        break;

    case 'mark_browser_notified':
        $notif_id = intval($_POST['id'] ?? 0);
        if ($notif_id > 0) {
            $stmt = $conn->prepare("UPDATE student_notifications SET browser_notified = 1 WHERE id = ? AND student_id = ?");
            $stmt->bind_param("ii", $notif_id, $student_id);
            $stmt->execute();
            $stmt->close();
        }
        echo json_encode(['success' => true]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}
