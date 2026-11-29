<?php
session_start();
include 'includes/config.php'; 
header('Content-Type: application/json');

// Optional admin authentication
if(!isset($_SESSION['ADMIN_ID'])){
    echo json_encode(['error' => 'Authentication failed.']);
    exit();
}

$student_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$response = [];

if ($student_id) {
    // ✅ Include all fields you need in the update form
    $sql = "SELECT 
                id, full_name, contact, email, address, guardian_name, guardian_contact, 
                college, field, 
                photo, guardian_photo, father_photo, aadhar_front, aadhar_back, signature, admission_pdf,
                visitor1_name, visitor1_relation, visitor1_address,
                visitor2_name, visitor2_relation, visitor2_address,
                visitor3_name, visitor3_relation, visitor3_address
            FROM students 
            WHERE id = ?";
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $student_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                // 🧹 Clean up file paths to ensure correct relative URLs
                $file_fields = [
                    'photo', 'guardian_photo', 'father_photo',
                    'aadhar_front', 'aadhar_back', 'signature', 'admission_pdf'
                ];
                foreach ($file_fields as $f) {
                    if (!empty($row[$f])) {
                        $row[$f] = str_replace('../', '', $row[$f]);
                    }
                }
                $response = $row;
            } else {
                $response['error'] = 'Student not found.';
            }
            $result->free();
        } else {
            $response['error'] = 'Database execution failed: ' . $stmt->error;
        }
        $stmt->close();
    } else {
        $response['error'] = 'Statement preparation failed: ' . $conn->error;
    }
} else {
    $response['error'] = 'Invalid student ID.';
}

echo json_encode($response);
exit();
?>
