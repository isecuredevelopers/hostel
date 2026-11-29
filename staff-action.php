<?php
// staff-action.php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');

include 'includes/config.php';
$allowed_roles = ['admin', 'superadmin'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), array_map('strtolower', $allowed_roles))) {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Basic input helper
$input = $_POST;

// CSRF check
if (empty($input['csrf_token']) || $input['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit();
}

$action = $input['action'] ?? '';

if ($action === 'delete_staff') {
    $staff_id = intval($input['staff_id'] ?? 0);
    if ($staff_id <= 0) {
        echo json_encode(['error' => 'Invalid staff id']);
        exit();
    }

    // Optional: check foreign key constraints / related tables (attendance, payroll) before delete.
    // Safer approach: soft-delete using status field instead of hard delete.
    // Here we soft-delete by setting status='Inactive' and adding remark.

    $stmt = $conn->prepare("UPDATE hostel_staff SET status = 'Inactive', updated_at = NOW(), remarks = CONCAT(IFNULL(remarks,''), ?) WHERE id = ?");
    $remark = "[Deleted by user_id:" . intval($_SESSION['ADMIN_ID'] ?? 0) . " on " . date('Y-m-d H:i:s') . "] ";
    $stmt->bind_param('si', $remark, $staff_id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'DB error: ' . $stmt->error]);
    }
    $stmt->close();
    exit();
}

// Unknown action
echo json_encode(['error' => 'Invalid action']);
exit();
