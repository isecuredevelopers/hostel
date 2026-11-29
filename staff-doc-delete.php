<?php
session_start();
include 'includes/config.php';

if (!isset($_SESSION['ADMIN_ROLE'])) die("Access denied");

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die("Invalid ID");

$res = $conn->query("SELECT file_name FROM staff_documents WHERE id=$id");
if ($r = $res->fetch_assoc()) {
    $file = __DIR__ . "/uploads/staff_docs/" . $r['file_name'];
    if (file_exists($file)) unlink($file);
}
$conn->query("DELETE FROM staff_documents WHERE id=$id");
header("Location: staff-documents.php");
exit();
