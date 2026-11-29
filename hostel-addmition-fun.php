include 'includes/functions.php';

// Get all submitted form data in one array (you already have these variables)
$formData = [
    'student_id' => $student_id, // from DB insert ID or custom logic
    'student_name' => $_POST['student_name'],
    'father_mobile' => $_POST['father_mobile'],
    'student_mobile' => $_POST['student_mobile'],
];

// Capture the printable HTML (use your same print layout)
ob_start();
include 'admission-print-template.php'; // replicate your existing print page layout
$htmlContent = ob_get_clean();

// Generate PDF
$pdfPath = generateAdmissionPDF($formData, $htmlContent);

// Send WhatsApp + SMS
sendWhatsAppMessage($formData['student_mobile'], $formData['father_mobile'], $pdfPath);
sendAdmissionSMS($formData['student_mobile'], $formData['father_mobile'], $formData['student_name']);
