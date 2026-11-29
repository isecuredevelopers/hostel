<?php
// Load composer autoload (if available) so third-party classes like Dompdf are available.
$composerAutoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
}

// Note: Dompdf classes are referenced dynamically to avoid static analysis issues
require_once __DIR__ . '/notification_engine.php';

function generateAdmissionPDF($formData, $htmlContent) {
    $uploadDir = __DIR__ . '/../uploads/admission_forms/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $fileName = "admission_form_{$formData['student_id']}.pdf";
    $filePath = $uploadDir . $fileName;
    // Try to use Dompdf if available via Composer autoload
    $options = null;
    $dompdf = null;
    $optionsClass = '\\Dompdf\\Options';
    $dompdfClass = '\\Dompdf\\Dompdf';

    if (class_exists($dompdfClass)) {
        // If Options class exists, create and configure it, otherwise instantiate Dompdf without options
        if (class_exists($optionsClass)) {
            $options = new $optionsClass();
            if (method_exists($options, 'set')) {
                $options->set('isRemoteEnabled', true);
            }
            $dompdf = new $dompdfClass($options);
        } else {
            $dompdf = new $dompdfClass();
        }
    } else {
        error_log('Dompdf not available. Install dompdf/dompdf via Composer to enable PDF generation.');
        return false;
    }
    $dompdf->loadHtml($htmlContent);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    file_put_contents($filePath, $dompdf->output());

    return $filePath;
}

// Helper function to send a WhatsApp text message via Meta API
function sendWhatsAppText($recipient, $message) {
    // Load configuration from file if present, otherwise from environment variables
    $apiConfigPath = __DIR__ . '/whatsapp_api_config.php';
    $whatsappApiUrl = getenv('WHATSAPP_API_URL') ?: null;
    $whatsappApiKey = getenv('WHATSAPP_API_KEY') ?: null;
    if (file_exists($apiConfigPath)) {
        /**
         * whatsapp_api_config.php is expected to set $whatsappApiUrl and $whatsappApiKey.
         * Using require instead of require_once so that missing file is simply ignored
         * when using environment variables instead.
         */
        /** @noinspection PhpIncludeInspection */
        require $apiConfigPath;
    }

    // Basic validation
    if (empty($recipient) || empty($message) || empty($whatsappApiUrl) || empty($whatsappApiKey)) {
        error_log("WhatsApp: missing recipient, message or API configuration.");
        return false;
    }

    // Data for Meta's WhatsApp Business API
    $data = [
        'messaging_product' => 'whatsapp',
        'to' => $recipient,
        'type' => 'text',
        'text' => [
            'preview_url' => true, // Allow preview for the PDF link
            'body' => $message
        ]
    ];

    $headers = [
        "Authorization: Bearer {$whatsappApiKey}",
        'Content-Type: application/json'
    ];

    $ch = curl_init($whatsappApiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $response = curl_exec($ch);
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    if (function_exists('curl_close')) {
        curl_close($ch);
    }

    // Consider any 2xx response as success
    if ($httpcode < 200 || $httpcode >= 300) {
        $logMessage = date('Y-m-d H:i:s') . " - WhatsApp API Error: HTTP {$httpcode} - CURL Error: {$curlError} - Response: {$response}\n";
        // Ensure logs directory exists
        $logDir = __DIR__ . '/../logs/';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        file_put_contents($logDir . 'whatsapp_error.log', $logMessage, FILE_APPEND);
        return false;
    }

    return true;
}


// Original function now uses the helper to send messages
function sendWhatsAppMessage($student_mobile, $father_mobile, $pdfPath) {
    // We need a publicly accessible URL for the PDF, not a local file path.
    // This assumes the 'uploads' directory is accessible from the web root.
    $projectRootPath = realpath(__DIR__ . '/..');
    $fileWebPath = str_replace($projectRootPath, '', $pdfPath);
    $fileWebPath = str_replace('\\', '/', $fileWebPath); // Normalize slashes for web

    // Construct the full URL
    $siteUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $projectWebPath = str_replace(realpath($_SERVER['DOCUMENT_ROOT']), '', $projectRootPath);
    $projectWebPath = str_replace('\\', '/', $projectWebPath);
    
    $fullPdfUrl = $siteUrl . $projectWebPath . $fileWebPath;
    $message = "Your admission form has been successfully submitted. You can view your form here: {$fullPdfUrl}";
    
    $student_sent = false;
    if (!empty($student_mobile)) {
        $student_sent = sendWhatsAppText($student_mobile, $message);
    }

    $father_sent = false;
    if (!empty($father_mobile)) {
        $father_sent = sendWhatsAppText($father_mobile, $message);
    }

    // Returning true if at least one was successful, for simplicity.
    return $student_sent || $father_sent;
}


function sendAdmissionSMS($student_mobile, $father_mobile, $student_name) {
    // Replace this with MSG91 / Fast2SMS / Twilio later
    $message = "Dear {$student_name}, your admission has been successfully completed.";
    error_log("SMS sent to {$student_mobile} & {$father_mobile}: {$message}");
    return true;
}

/**
 * Get ordinal representation of a day (e.g. 1st, 2nd, 3rd, 4th, 21st, 31st).
 */
function getDayOrdinal($day) {
    $day = (int)$day;
    if ($day >= 11 && $day <= 13) {
        return $day . 'th';
    }
    switch ($day % 10) {
        case 1:  return $day . 'st';
        case 2:  return $day . 'nd';
        case 3:  return $day . 'rd';
        default: return $day . 'th';
    }
}

/**
 * Format any date or datetime into user-facing DD/MM/YYYY format.
 * Examples: 05/01/2026, 15/11/2026, 24/11/2026.
 */
function formatUIDate($dateStr, $default = '-') {
    if (empty($dateStr) || $dateStr === '0000-00-00' || $dateStr === '0000-00-00 00:00:00') {
        return $default;
    }
    $dateStr = trim((string)$dateStr);
    
    // Check if already in DD/MM/YYYY or DD-MM-YYYY
    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $dateStr, $m)) {
        return sprintf('%02d/%02d/%04d', (int)$m[1], (int)$m[2], (int)$m[3]);
    }
    
    // Check if standard MySQL YYYY-MM-DD
    if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/', $dateStr, $m)) {
        return sprintf('%02d/%02d/%04d', (int)$m[3], (int)$m[2], (int)$m[1]);
    }
    
    $ts = strtotime($dateStr);
    if ($ts === false || $ts < 0) {
        return $default;
    }
    return date('d/m/Y', $ts);
}

/**
 * Format date + time in DD/MM/YYYY hh:mm A.
 */
function formatUIDateTime($dateStr, $default = '-') {
    if (empty($dateStr) || $dateStr === '0000-00-00 00:00:00' || $dateStr === '0000-00-00') {
        return $default;
    }
    $dateStr = trim((string)$dateStr);
    
    // Check if standard MySQL YYYY-MM-DD HH:MM[:SS]
    if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})\s+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?/', $dateStr, $m)) {
        $hour = (int)$m[4];
        $ampm = ($hour >= 12) ? 'PM' : 'AM';
        $displayHour = $hour % 12;
        if ($displayHour === 0) $displayHour = 12;
        return sprintf('%02d/%02d/%04d %02d:%02d %s', (int)$m[3], (int)$m[2], (int)$m[1], $displayHour, (int)$m[5], $ampm);
    }
    
    // Check if DD/MM/YYYY HH:MM
    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})\s+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?/', $dateStr, $m)) {
        $hour = (int)$m[4];
        $ampm = ($hour >= 12) ? 'PM' : 'AM';
        $displayHour = $hour % 12;
        if ($displayHour === 0) $displayHour = 12;
        return sprintf('%02d/%02d/%04d %02d:%02d %s', (int)$m[1], (int)$m[2], (int)$m[3], $displayHour, (int)$m[5], $ampm);
    }
    
    $ts = strtotime($dateStr);
    if ($ts === false || $ts < 0) {
        return $default;
    }
    return date('d/m/Y h:i A', $ts);
}

/**
 * Parse user input date (which may be DD/MM/YYYY or YYYY-MM-DD) into standard MySQL YYYY-MM-DD.
 * Strictly checks for day, month, leap year validity.
 */
function parseUIDateToDB($inputDate) {
    if (empty($inputDate)) return null;
    $inputDate = trim((string)$inputDate);
    
    // Check if DD/MM/YYYY or DD-MM-YYYY format
    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $inputDate, $m)) {
        $day = (int)$m[1];
        $month = (int)$m[2];
        $year = (int)$m[3];
        if (checkdate($month, $day, $year)) {
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }
    }
    
    // Check if YYYY-MM-DD format
    if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $inputDate, $m)) {
        $year = (int)$m[1];
        $month = (int)$m[2];
        $day = (int)$m[3];
        if (checkdate($month, $day, $year)) {
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }
    }
    
    $ts = strtotime($inputDate);
    if ($ts !== false && $ts > 0) {
        return date('Y-m-d', $ts);
    }
    return null;
}

/**
 * Calculates a future or past billing date safely avoiding month-end drift.
 * E.g., for an anchor date of Jan 31:
 * Month 1 (Feb) -> Feb 28 (or Feb 29 in leap year)
 * Month 2 (Mar) -> Mar 31 (reverts to 31st, no drift)
 * Month 3 (Apr) -> Apr 30
 */
function calculateBillingDate($anchorDateStr, $monthsOffset = 1, $customAnchorDay = null) {
    $d = new DateTime($anchorDateStr);
    $anchorDay = $customAnchorDay !== null ? (int)$customAnchorDay : (int)$d->format('j');
    $anchorYear = (int)$d->format('Y');
    $anchorMonth = (int)$d->format('n');
    
    $totalMonths = ($anchorYear * 12 + $anchorMonth - 1) + (int)$monthsOffset;
    $targetYear = intdiv($totalMonths, 12);
    $targetMonth = ($totalMonths % 12) + 1;
    
    $daysInTargetMonth = (int)cal_days_in_month(CAL_GREGORIAN, $targetMonth, $targetYear);
    $targetDay = min($anchorDay, $daysInTargetMonth);
    
    return sprintf('%04d-%02d-%02d', $targetYear, $targetMonth, $targetDay);
}

/**
 * Calculates comprehensive billing cycle dates given an admission date and optional anchor day.
 */
function calculateBillingCycleDates($admissionDate, $monthsOffset = 1, $customAnchorDay = null) {
    if (empty($admissionDate) || strtotime($admissionDate) === false) {
        $admissionDate = date('Y-m-d');
    }
    
    $monthsOffset = max(1, (int)$monthsOffset);
    $time = strtotime($admissionDate);
    $anchorDay = (!empty($customAnchorDay) && (int)$customAnchorDay > 0) ? (int)$customAnchorDay : (int)date('j', $time);
    
    $cycleStartDate = $admissionDate;
    $nextDueDate = calculateBillingDate($admissionDate, $monthsOffset, $anchorDay);
    
    // Cycle ends the day before the next cycle starts
    $cycleEndDate = date('Y-m-d', strtotime('-1 day', strtotime($nextDueDate)));
    
    // First due date is on admission date
    $firstDueDate = $admissionDate;
    
    return [
        'anchor_day'          => $anchorDay,
        'cycle_start_date'    => $cycleStartDate,
        'cycle_end_date'      => $cycleEndDate,
        'due_date'            => $firstDueDate,
        'first_due_date'      => $firstDueDate,
        'next_due_date'       => $nextDueDate,
        'cycle_label'         => date('d/m/Y', strtotime($cycleStartDate)) . ' - ' . date('d/m/Y', strtotime($cycleEndDate)),
        'billing_cycle_label' => getDayOrdinal($anchorDay) . ' of every month'
    ];
}

/**
 * Calculate optional prorated fee for remaining days of month.
 */
function calculateProratedFee($monthlyFee, $admissionDate) {
    $monthlyFee = floatval($monthlyFee);
    if ($monthlyFee <= 0 || empty($admissionDate)) return 0.00;
    $time = strtotime($admissionDate);
    if (!$time) return $monthlyFee;
    
    $year = (int)date('Y', $time);
    $month = (int)date('m', $time);
    $day = (int)date('j', $time);
    
    $daysInMonth = (int)cal_days_in_month(CAL_GREGORIAN, $month, $year);
    $remainingDays = max(1, $daysInMonth - $day + 1);
    
    return round(($monthlyFee / $daysInMonth) * $remainingDays, 2);
}

/**
 * Low-level socket SMTP client with zero external dependencies.
 */
function sendSocketSMTP($to, $subject, $headers, $body, $smtpHost, $smtpPort, $smtpUser, $smtpPass, $smtpSecure = 'tls', &$error = null) {
    $timeout = 15;
    $protocol = ($smtpSecure === 'ssl') ? 'ssl://' : '';
    $socket = @fsockopen($protocol . $smtpHost, (int)$smtpPort, $errno, $errstr, $timeout);
    
    if (!$socket) {
        $error = "SMTP Connection Failed ($errno): $errstr";
        return false;
    }
    
    $getResponse = function($sock) {
        $res = '';
        while ($line = fgets($sock, 515)) {
            $res .= $line;
            if (substr($line, 3, 1) === ' ') break;
        }
        return $res;
    };
    
    $sendCommand = function($sock, $cmd) use ($getResponse) {
        fputs($sock, $cmd . "\r\n");
        return $getResponse($sock);
    };
    
    $res = $getResponse($socket);
    if (substr($res, 0, 3) !== '220') {
        $error = "SMTP Server greeting failed: $res";
        fclose($socket);
        return false;
    }
    
    $serverHost = php_uname('n') ?: 'localhost';
    $res = $sendCommand($socket, "EHLO $serverHost");
    
    if ($smtpSecure === 'tls') {
        $res = $sendCommand($socket, "STARTTLS");
        if (substr($res, 0, 3) === '220') {
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                $error = "SMTP TLS encryption handshake failed.";
                fclose($socket);
                return false;
            }
            $res = $sendCommand($socket, "EHLO $serverHost");
        }
    }
    
    if (!empty($smtpUser) && !empty($smtpPass)) {
        $res = $sendCommand($socket, "AUTH LOGIN");
        if (substr($res, 0, 3) === '334') {
            $res = $sendCommand($socket, base64_encode($smtpUser));
            if (substr($res, 0, 3) === '334') {
                $res = $sendCommand($socket, base64_encode($smtpPass));
                if (substr($res, 0, 3) !== '235') {
                    $error = "SMTP Authentication failed: $res";
                    fclose($socket);
                    return false;
                }
            } else {
                $error = "SMTP Username rejected: $res";
                fclose($socket);
                return false;
            }
        }
    }
    
    $from = $smtpUser ?: 'admin@hostel.com';
    $res = $sendCommand($socket, "MAIL FROM: <$from>");
    if (substr($res, 0, 3) !== '250') {
        $error = "MAIL FROM command rejected: $res";
        fclose($socket);
        return false;
    }
    
    $res = $sendCommand($socket, "RCPT TO: <$to>");
    if (substr($res, 0, 3) !== '250') {
        $error = "RCPT TO command rejected: $res";
        fclose($socket);
        return false;
    }
    
    $res = $sendCommand($socket, "DATA");
    if (substr($res, 0, 3) !== '354') {
        $error = "DATA command rejected: $res";
        fclose($socket);
        return false;
    }
    
    $emailData = "To: $to\r\nSubject: $subject\r\n$headers\r\n\r\n$body\r\n.\r\n";
    fputs($socket, $emailData);
    $res = $getResponse($socket);
    
    $sendCommand($socket, "QUIT");
    fclose($socket);
    
    if (substr($res, 0, 3) === '250') {
        return true;
    } else {
        $error = "Email delivery failed on message transfer: $res";
        return false;
    }
}

/**
 * Universal email sender with multipart HTML + plain-text fallback.
 * Uses SMTP if enabled; otherwise falls back to standard PHP mail().
 */
function sendEmailNotification($to, $toName, $subject, $htmlBody, $textBody, $app_settings = [], &$error = null) {
    if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid recipient email address: '{$to}'";
        return false;
    }
    
    $fromEmail = !empty($app_settings['smtp_from_email']) ? $app_settings['smtp_from_email'] : (!empty($app_settings['site_contact_email']) ? $app_settings['site_contact_email'] : 'contact@hostel.com');
    $fromName = !empty($app_settings['smtp_from_name']) ? $app_settings['smtp_from_name'] : (!empty($app_settings['site_name']) ? $app_settings['site_name'] : 'Hostel Administration');
    
    $boundary = "----=_Part_" . md5(uniqid(time(), true));
    
    $headers  = "From: {$fromName} <{$fromEmail}>\r\n";
    $headers .= "Reply-To: {$fromEmail}\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();
    
    $body  = "--{$boundary}\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $body .= $textBody . "\r\n\r\n";
    
    $body .= "--{$boundary}\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $body .= $htmlBody . "\r\n\r\n";
    
    $body .= "--{$boundary}--";
    
    $logDir = __DIR__ . '/../logs/';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }
    
    // Check if SMTP is enabled
    $smtpEnabled = isset($app_settings['smtp_enabled']) && (string)$app_settings['smtp_enabled'] === '1';
    $smtpHost = $app_settings['smtp_host'] ?? '';
    
    if ($smtpEnabled && !empty($smtpHost)) {
        $smtpPort = $app_settings['smtp_port'] ?? 587;
        $smtpUser = $app_settings['smtp_user'] ?? '';
        $smtpPass = $app_settings['smtp_pass'] ?? '';
        $smtpSecure = strtolower($app_settings['smtp_secure'] ?? 'tls');
        
        $sent = sendSocketSMTP($to, $subject, $headers, $body, $smtpHost, $smtpPort, $smtpUser, $smtpPass, $smtpSecure, $error);
        if ($sent) {
            @file_put_contents($logDir . 'email.log', date('Y-m-d H:i:s') . " - [SMTP SUCCESS] To: $to, Subject: $subject\n", FILE_APPEND);
            return true;
        } else {
            @file_put_contents($logDir . 'email_error.log', date('Y-m-d H:i:s') . " - [SMTP ERROR] To: $to, Error: $error\n", FILE_APPEND);
            return false;
        }
    }
    
    // Fallback to PHP mail()
    $sent = @mail($to, $subject, $body, $headers);
    if ($sent) {
        @file_put_contents($logDir . 'email.log', date('Y-m-d H:i:s') . " - [PHP mail SUCCESS] To: $to, Subject: $subject\n", FILE_APPEND);
        return true;
    } else {
        $lastErr = error_get_last();
        $error = "mail() function failed: " . ($lastErr['message'] ?? 'Unable to send email via server mail transport');
        @file_put_contents($logDir . 'email_error.log', date('Y-m-d H:i:s') . " - [PHP mail ERROR] To: $to, Error: $error\n", FILE_APPEND);
        return false;
    }
}

/**
 * Builds HTML and plain-text template and delivers admission confirmation email.
 */
function sendAdmissionConfirmationEmail($conn, $student_id, &$error = null) {
    $student_id = (int)$student_id;
    if ($student_id <= 0) {
        $error = "Invalid student ID";
        return false;
    }
    
    // Fetch student
    $stmt = $conn->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
    if (!$stmt) {
        $error = "DB error: " . $conn->error;
        return false;
    }
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$student) {
        $error = "Student not found with ID {$student_id}";
        return false;
    }
    
    if (empty($student['email'])) {
        $error = "Email Not Provided";
        $conn->query("UPDATE students SET email_sent = 0, email_error = 'Email Not Provided' WHERE id = {$student_id}");
        return false;
    }
    
    // Fetch room details
    $room_name = 'Hostel Room';
    if (!empty($student['room_no'])) {
        $rstmt = $conn->prepare("SELECT name FROM rooms WHERE room_no = ? LIMIT 1");
        if ($rstmt) {
            $rstmt->bind_param("s", $student['room_no']);
            $rstmt->execute();
            $rres = $rstmt->get_result()->fetch_assoc();
            if ($rres && !empty($rres['name'])) {
                $room_name = $rres['name'];
            }
            $rstmt->close();
        }
    }
    
    // Fetch fee record
    $fee = null;
    $fstmt = $conn->prepare("SELECT * FROM fees WHERE student_id = ? ORDER BY id DESC LIMIT 1");
    if ($fstmt) {
        $fstmt->bind_param("i", $student_id);
        $fstmt->execute();
        $fee = $fstmt->get_result()->fetch_assoc();
        $fstmt->close();
    }
    
    // Fetch app_settings
    $app_settings = [];
    $sres = $conn->query("SELECT setting_key, setting_value FROM app_settings");
    if ($sres) {
        while ($row = $sres->fetch_assoc()) {
            $app_settings[$row['setting_key']] = $row['setting_value'];
        }
    }
    
    $siteName    = $app_settings['site_name'] ?? 'Dnyanashree Girls Hostel & Academics';
    $siteAddress = $app_settings['site_address'] ?? 'Plot No - 04 N S 1 Sector F Shivajinagar, Garkheda Parisar, Chatrapati Sambhaji Nagar - 431009';
    $sitePhone   = $app_settings['site_contact_phone'] ?? '9876543210';
    $siteEmail   = $app_settings['site_contact_email'] ?? 'contact@hostel.com';
    $payInst     = $app_settings['payment_instructions'] ?? 'Fees can be paid by UPI, Net Banking, or Cash at the Hostel Administrative Office.';
    
    $studentName   = $student['full_name'];
    $applicationNo = $student['application_no'] ?: ('D-' . $student['id']);
    $admissionDate = !empty($student['admission_date']) ? formatUIDate($student['admission_date']) : date('d/m/Y');
    $roomNo        = $student['room_no'] ?: 'N/A';
    $bedNo         = $student['bed_no'] ?: 'N/A';
    $monthlyFee    = floatval($student['monthly_fee'] ?: ($fee['monthly_rate'] ?? 0));
    $monthlyFeeFmt = number_format($monthlyFee, 2);
    
    $anchorDay = !empty($student['billing_anchor_day']) ? (int)$student['billing_anchor_day'] : (int)date('j', strtotime($student['admission_date'] ?: 'now'));
    $billingCycleLabel = getDayOrdinal($anchorDay) . ' of every month';
    
    $firstDueDate = !empty($fee['cycle_start_date']) ? formatUIDate($fee['cycle_start_date']) : $admissionDate;
    $nextDueDate  = !empty($fee['due_date']) ? formatUIDate($fee['due_date']) : formatUIDate(calculateBillingDate($student['admission_date'] ?: date('Y-m-d'), 1, $anchorDay));
    $nextDueFmt   = $nextDueDate;
    
    $paidAmount   = floatval($fee['paid_amount'] ?? 0);
    $paidAmountFmt= number_format($paidAmount, 2);
    $pendingDue   = max(0.0, $monthlyFee - $paidAmount);
    $pendingDueFmt= number_format($pendingDue, 2);
    $paymentStatus= strtoupper($fee['payment_status'] ?? ($paidAmount >= $monthlyFee ? 'PAID' : ($paidAmount > 0 ? 'PARTIAL' : 'PENDING')));
    
    $subject = "Hostel Admission Confirmed – {$studentName}";
    
    // HTML email template
    $htmlBody = "
    <!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>{$subject}</title>
        <style>
            body { font-family: 'Segoe UI', Arial, sans-serif; background-color: #f4f6f9; margin: 0; padding: 20px; color: #2d3748; }
            .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 18px rgba(0,0,0,0.08); border: 1px solid #e2e8f0; }
            .header { background: linear-gradient(135deg, #0d6efd 0%, #2563eb 100%); color: #ffffff; padding: 28px 24px; text-align: center; }
            .header h1 { margin: 0; font-size: 22px; font-weight: 700; letter-spacing: 0.5px; }
            .header p { margin: 6px 0 0; opacity: 0.9; font-size: 14px; }
            .badge-confirmed { display: inline-block; background-color: #10b981; color: white; padding: 6px 16px; border-radius: 20px; font-weight: 600; font-size: 13px; margin-top: 14px; text-transform: uppercase; letter-spacing: 1px; }
            .content { padding: 28px 24px; }
            .greeting { font-size: 16px; font-weight: 600; color: #1e293b; margin-bottom: 12px; }
            .intro { font-size: 14px; line-height: 1.6; color: #475569; margin-bottom: 22px; }
            .card-grid { background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 20px; }
            .info-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #edf2f7; font-size: 14px; }
            .info-row:last-child { border-bottom: none; }
            .info-label { color: #64748b; font-weight: 500; }
            .info-value { color: #0f172a; font-weight: 600; text-align: right; }
            .highlight-box { background: #eff6ff; border-left: 4px solid #0d6efd; padding: 14px 16px; border-radius: 0 8px 8px 0; margin-bottom: 20px; }
            .highlight-box h3 { margin: 0 0 6px 0; color: #1d4ed8; font-size: 15px; }
            .highlight-box p { margin: 0; font-size: 13px; color: #1e40af; line-height: 1.5; }
            .payment-card { background: #fdf6ec; border: 1px solid #faecc5; border-radius: 8px; padding: 14px 16px; margin-bottom: 20px; }
            .payment-card h4 { margin: 0 0 6px 0; color: #b45309; font-size: 14px; }
            .payment-card p { margin: 0; font-size: 13px; color: #92400e; line-height: 1.5; }
            .footer { background-color: #f1f5f9; padding: 20px 24px; text-align: center; font-size: 12px; color: #64748b; border-top: 1px solid #e2e8f0; }
            .footer p { margin: 4px 0; }
            .status-badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 12px; font-weight: 700; }
            .status-paid { background: #dcfce7; color: #166534; }
            .status-partial { background: #fef9c3; color: #854d0e; }
            .status-pending { background: #fee2e2; color: #991b1b; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>" . htmlspecialchars($siteName) . "</h1>
                <p>Official Admission & Accommodation Confirmation</p>
                <div class='badge-confirmed'>Admission Confirmed</div>
            </div>
            <div class='content'>
                <div class='greeting'>Dear " . htmlspecialchars($studentName) . ",</div>
                <div class='intro'>
                    We are pleased to inform you that your admission to <strong>" . htmlspecialchars($siteName) . "</strong> has been successfully confirmed. Below are your admission details, room allocation, and individual fee billing schedule:
                </div>

                <div class='card-grid'>
                    <div class='info-row'><span class='info-label'>Application / Reg No</span><span class='info-value'>" . htmlspecialchars($applicationNo) . "</span></div>
                    <div class='info-row'><span class='info-label'>Student Name</span><span class='info-value'>" . htmlspecialchars($studentName) . "</span></div>
                    <div class='info-row'><span class='info-label'>Admission Date</span><span class='info-value'>" . htmlspecialchars($admissionDate) . "</span></div>
                    <div class='info-row'><span class='info-label'>Room Number & Name</span><span class='info-value'>Room " . htmlspecialchars($roomNo) . " (" . htmlspecialchars($room_name) . ")</span></div>
                    <div class='info-row'><span class='info-label'>Allocated Bed Number</span><span class='info-value'>Bed " . htmlspecialchars($bedNo) . "</span></div>
                </div>

                <div class='highlight-box'>
                    <h3>Monthly Fee & Individual Billing Cycle</h3>
                    <div class='info-row' style='border:none; padding: 4px 0;'><span class='info-label'>Agreed Monthly Hostel Fee</span><span class='info-value' style='color:#0d6efd; font-size:16px;'>₹" . $monthlyFeeFmt . "</span></div>
                    <div class='info-row' style='border:none; padding: 4px 0;'><span class='info-label'>Billing Cycle Anchor</span><span class='info-value'>" . htmlspecialchars($billingCycleLabel) . "</span></div>
                    <div class='info-row' style='border:none; padding: 4px 0;'><span class='info-label'>First Fee Due Date</span><span class='info-value'>" . htmlspecialchars($firstDueDate) . "</span></div>
                    <div class='info-row' style='border:none; padding: 4px 0;'><span class='info-label'>Next Payment Due Date</span><span class='info-value' style='font-weight:700; color:#b45309;'>" . htmlspecialchars($nextDueFmt) . "</span></div>
                    <div class='info-row' style='border:none; padding: 4px 0;'><span class='info-label'>Initial Payment Recorded</span><span class='info-value'>₹" . $paidAmountFmt . " (" . $paymentStatus . ")</span></div>
                </div>

                <div class='payment-card'>
                    <h4>Fee Payment Instructions</h4>
                    <p>" . nl2br(htmlspecialchars($payInst)) . "</p>
                </div>

                <div style='font-size:13px; color:#475569; line-height:1.6;'>
                    <strong>Hostel Contact & Support:</strong><br>
                    <strong>Address:</strong> " . htmlspecialchars($siteAddress) . "<br>
                    <strong>Phone:</strong> " . htmlspecialchars($sitePhone) . " | <strong>Email:</strong> " . htmlspecialchars($siteEmail) . "
                </div>
            </div>
            <div class='footer'>
                <p>This is an automated official confirmation from " . htmlspecialchars($siteName) . ".</p>
                <p>&copy; " . date('Y') . " " . htmlspecialchars($siteName) . ". All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>";

    // Plain text fallback
    $textBody = "
============================================================
ADMISSION CONFIRMATION - " . strtoupper($siteName) . "
============================================================

Dear {$studentName},

We are pleased to inform you that your admission has been successfully confirmed.

--- ADMISSION DETAILS ---
Application No: {$applicationNo}
Student Name: {$studentName}
Admission Date: {$admissionDate}
Allocated Room: Room {$roomNo} ({$room_name})
Bed Number: Bed {$bedNo}

--- FEE & BILLING CYCLE DETAILS ---
Agreed Monthly Hostel Fee: ₹{$monthlyFeeFmt}
Billing Cycle: {$billingCycleLabel}
First Due Date: {$firstDueDate}
Next Payment Due Date: {$nextDueFmt}
Initial Payment Recorded: ₹{$paidAmountFmt} ({$paymentStatus})

--- PAYMENT INSTRUCTIONS ---
{$payInst}

--- HOSTEL CONTACT DETAILS ---
Address: {$siteAddress}
Phone: {$sitePhone}
Email: {$siteEmail}

Thank you for choosing {$siteName}!
";

    $sent = sendEmailNotification($student['email'], $studentName, $subject, $htmlBody, $textBody, $app_settings, $error);
    
    if ($sent) {
        $conn->query("UPDATE students SET email_sent = 1, email_sent_at = NOW(), email_error = NULL WHERE id = {$student_id}");
        return true;
    } else {
        $escapedError = $conn->real_escape_string($error ?: 'Unknown error');
        $conn->query("UPDATE students SET email_sent = 0, email_error = '{$escapedError}' WHERE id = {$student_id}");
        return false;
    }
}

/**
 * Resends admission confirmation email for an existing student safely without altering admission/fee records.
 */
function resendAdmissionNotification($conn, $student_id, &$error = null) {
    return sendAdmissionConfirmationEmail($conn, $student_id, $error);
}

/**
 * Generates a 12-month billing schedule for a student anchored on admission date / billing anchor day.
 */
function generateStudent12MonthSchedule($conn, $student_id, $admission_date, $monthly_fee, $anchor_day = null, $initial_paid = 0) {
    $student_id = intval($student_id);
    $monthly_fee = floatval($monthly_fee);
    if ($student_id <= 0) return false;
    
    if (empty($admission_date) || strtotime($admission_date) === false) {
        $admission_date = date('Y-m-d');
    }
    
    $anchor_day = (!empty($anchor_day) && (int)$anchor_day > 0) ? (int)$anchor_day : (int)date('j', strtotime($admission_date));

    // Check existing count
    $chk = $conn->query("SELECT COUNT(*) AS cnt FROM student_fee_schedules WHERE student_id = {$student_id}");
    if ($chk && ($c = $chk->fetch_assoc()) && (int)$c['cnt'] >= 12) {
        return true; // Already generated
    }

    $stmt = $conn->prepare("INSERT INTO student_fee_schedules (student_id, month_number, cycle_label, cycle_start_date, cycle_end_date, due_date, fee_amount, paid_amount, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
    if (!$stmt) return false;

    for ($m = 1; $m <= 12; $m++) {
        if ($m === 1) {
            $cycleStart = $admission_date;
        } else {
            $cycleStart = calculateBillingDate($admission_date, $m - 1, $anchor_day);
        }
        $nextDue = calculateBillingDate($admission_date, $m, $anchor_day);
        $cycleEnd = date('Y-m-d', strtotime('-1 day', strtotime($nextDue)));
        $dueDate = $cycleStart;
        
        $monthNameYear = date('F Y', strtotime($cycleStart));
        $label = "{$monthNameYear} (" . formatUIDate($cycleStart) . " - " . formatUIDate($cycleEnd) . ")";
        
        // Initial paid handling for Month 1 if initial_paid >= monthly_fee
        $status = 'unpaid';
        $paidAmt = 0.00;
        if ($m === 1 && $initial_paid >= $monthly_fee && $monthly_fee > 0) {
            $status = 'paid';
            $paidAmt = $monthly_fee;
        }

        $stmt->bind_param("iissssdds", $student_id, $m, $label, $cycleStart, $cycleEnd, $dueDate, $monthly_fee, $paidAmt, $status);
        $stmt->execute();
    }
    $stmt->close();
    return true;
}

/**
 * Fetch 12-month fee schedule for a student, always sorted January to December
 */
function getStudent12MonthSchedule($conn, $student_id, $year = null) {
    $student_id = intval($student_id);
    if ($student_id <= 0) return [];

    // If year is not explicitly provided, check if student has records spanning multiple separate years (> 12 rows)
    if (empty($year)) {
        $cnt_res = $conn->query("SELECT COUNT(*) as cnt, COUNT(DISTINCT YEAR(cycle_start_date)) as yr_cnt FROM student_fee_schedules WHERE student_id = {$student_id}");
        $c_info = $cnt_res ? $cnt_res->fetch_assoc() : null;
        if ($c_info && (int)$c_info['cnt'] > 12 && (int)$c_info['yr_cnt'] > 1) {
            $current_yr = (int)date('Y');
            $has_cur = $conn->query("SELECT id FROM student_fee_schedules WHERE student_id = {$student_id} AND YEAR(cycle_start_date) = {$current_yr} LIMIT 1");
            if ($has_cur && $has_cur->num_rows > 0) {
                $year = $current_yr;
            } else {
                $latest_yr = $conn->query("SELECT MAX(YEAR(cycle_start_date)) as lyr FROM student_fee_schedules WHERE student_id = {$student_id}")->fetch_assoc();
                $year = (int)($latest_yr['lyr'] ?? $current_yr);
            }
        }
    }

    $sql = "SELECT * FROM student_fee_schedules WHERE student_id = {$student_id}";
    if (!empty($year) && (int)$year > 0) {
        $year = (int)$year;
        $sql .= " AND YEAR(cycle_start_date) = {$year}";
    }
    // ALWAYS start the display from January (Month 1) to December (Month 12)
    $sql .= " ORDER BY MONTH(cycle_start_date) ASC, cycle_start_date ASC";

    $res = $conn->query($sql);
    $schedule = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['calendar_month'] = (int)date('n', strtotime($row['cycle_start_date']));
            $row['month_name_year'] = date('F Y', strtotime($row['cycle_start_date']));
            $schedule[] = $row;
        }
    }
    return $schedule;
}

/**
 * Record a fee payment submission for 1 or more billing cycle months
 */
/**
 * Helper to convert numerical amount to Indian English currency words
 */
if (!function_exists('amountInWords')) {
function amountInWords($amount) {
    $amount = (float)$amount;
    if ($amount <= 0) return 'Rupees Zero only';

    $number = floor($amount);
    $paise = round(($amount - $number) * 100);

    $units = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
              'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    $convertBelowThousand = function($n) use ($units, $tens) {
        $res = '';
        if ($n >= 100) {
            $res .= $units[floor($n / 100)] . ' Hundred ';
            $n %= 100;
        }
        if ($n >= 20) {
            $res .= $tens[floor($n / 10)] . ' ';
            $n %= 10;
        }
        if ($n > 0) {
            $res .= $units[$n] . ' ';
        }
        return trim($res);
    };

    $crore = floor($number / 10000000);
    $number %= 10000000;
    $lakh = floor($number / 100000);
    $number %= 100000;
    $thousand = floor($number / 1000);
    $number %= 1000;
    $remainder = $number;

    $words = [];
    if ($crore > 0) $words[] = $convertBelowThousand($crore) . ' Crore';
    if ($lakh > 0) $words[] = $convertBelowThousand($lakh) . ' Lakh';
    if ($thousand > 0) $words[] = $convertBelowThousand($thousand) . ' Thousand';
    if ($remainder > 0) $words[] = $convertBelowThousand($remainder);

    $words_str = trim(implode(' ', $words));
    if (empty($words_str)) $words_str = 'Zero';

    $result = 'Rupees ' . $words_str;
    if ($paise > 0) {
        $result .= ' and ' . $convertBelowThousand($paise) . ' Paise';
    }
    return $result . ' only';
}
}

/**
 * Generate a unique sequential receipt number
 * Format: HST-REC-YYYY-XXXXX
 */
if (!function_exists('generateUniqueReceiptNumber')) {
function generateUniqueReceiptNumber($conn) {
    $year = date('Y');
    // Lock / check MAX id in fee_receipts
    $res = $conn->query("SELECT MAX(id) as max_id FROM fee_receipts");
    $max_id = ($res && $r = $res->fetch_assoc()) ? (int)$r['max_id'] : 0;
    $next_seq = $max_id + 1;
    $receipt_no = sprintf("HST-REC-%s-%05d", $year, $next_seq);

    $chk = $conn->prepare("SELECT id FROM fee_receipts WHERE receipt_no = ? LIMIT 1");
    while (true) {
        $chk->bind_param("s", $receipt_no);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows == 0) {
            $chk->close();
            break;
        }
        $next_seq++;
        $receipt_no = sprintf("HST-REC-%s-%05d", $year, $next_seq);
    }
    return $receipt_no;
}
}

/**
 * Record a student fee payment submission for Admin approval
 */
function recordFeePaymentSubmission($conn, $data, &$error = null) {
    $student_id = intval($data['student_id'] ?? 0);
    $amount = floatval($data['amount_submitted'] ?? 0);
    $pay_date = parseUIDateToDB($data['payment_date'] ?? date('Y-m-d')) ?: date('Y-m-d');
    $mode = trim($data['payment_mode'] ?? 'Other');
    $ref = trim($data['transaction_reference'] ?? '');
    $proof = trim($data['proof_path'] ?? '');
    $submitted_by = trim($data['submitted_by'] ?? 'Student');
    $months = $data['months'] ?? []; // array of schedule IDs

    if ($student_id <= 0) {
        $error = "Invalid student ID.";
        return false;
    }
    if ($amount <= 0) {
        $error = "Submitted amount must be greater than zero.";
        return false;
    }
    if (empty($months) || !is_array($months)) {
        $error = "Please select at least one billing month to pay.";
        return false;
    }

    // Clean schedule IDs
    $clean_ids = array_map('intval', $months);
    $ids_str = implode(',', $clean_ids);

    // Verify all selected schedules belong to student and are unpaid or rejected
    $chk = $conn->query("SELECT id, month_number, cycle_start_date, fee_amount, status FROM student_fee_schedules WHERE student_id = {$student_id} AND id IN ({$ids_str})");
    $found = [];
    $total_expected = 0;
    $month_names_list = [];
    if ($chk) {
        while ($r = $chk->fetch_assoc()) {
            $mLabel = date('F Y', strtotime($r['cycle_start_date']));
            $month_names_list[] = $mLabel;
            if ($r['status'] === 'paid') {
                $error = "{$mLabel} is already paid.";
                return false;
            }
            if ($r['status'] === 'submitted') {
                $error = "{$mLabel} already has a pending payment submitted awaiting Admin approval.";
                return false;
            }
            $found[] = (int)$r['id'];
            $total_expected += (float)$r['fee_amount'];
        }
    }
    if (count($found) !== count($clean_ids)) {
        $error = "One or more selected billing months are invalid.";
        return false;
    }

    // Fetch room and bed (with room_allotments fallback)
    $stu = $conn->query("SELECT room_no, bed_no, full_name FROM students WHERE id = {$student_id}")->fetch_assoc();
    $room_no = $stu['room_no'] ?? '';
    $bed_no = $stu['bed_no'] ?? '';
    if (empty($room_no) || empty($bed_no)) {
        $ra_chk = $conn->query("SELECT r.room_no, ra.bed_no FROM room_allotments ra JOIN rooms r ON ra.room_id = r.id WHERE ra.student_id = {$student_id} AND ra.status = 'allocated' ORDER BY ra.id DESC LIMIT 1")->fetch_assoc();
        if ($ra_chk) {
            if (empty($room_no)) $room_no = $ra_chk['room_no'];
            if (empty($bed_no)) $bed_no = $ra_chk['bed_no'];
        }
    }

    $months_json = json_encode($clean_ids);

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO fee_payment_submissions (student_id, room_no, bed_no, amount_submitted, payment_date, payment_mode, transaction_reference, proof_path, billing_months_json, submitted_by, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', NOW(), NOW())");
        if (!$stmt) throw new Exception("Prepare failed: " . $conn->error);
        $stmt->bind_param("isdsssssss", $student_id, $room_no, $bed_no, $amount, $pay_date, $mode, $ref, $proof, $months_json, $submitted_by);
        if (!$stmt->execute()) throw new Exception("Execute failed: " . $stmt->error);
        $sub_id = $conn->insert_id;
        $stmt->close();

        // Update schedule rows to 'submitted'
        $u_stmt = $conn->prepare("UPDATE student_fee_schedules SET status = 'submitted', payment_submission_id = ?, updated_at = NOW() WHERE id = ?");
        if (!$u_stmt) throw new Exception("Schedule update prepare failed: " . $conn->error);
        foreach ($clean_ids as $sid) {
            $u_stmt->bind_param("ii", $sub_id, $sid);
            $u_stmt->execute();
        }
        $u_stmt->close();

        // Record student in-app notification
        $m_str = implode(', ', $month_names_list);
        $n_title = "Fee Payment Submitted";
        $n_msg = "Your payment of ₹" . number_format($amount, 2) . " for {$m_str} has been submitted and is awaiting Admin approval.";
        $n_url = "student-invoices.php";
        $n_stmt = $conn->prepare("INSERT INTO student_notifications (student_id, type, title, message, link_url, related_id, is_read, browser_notified, created_at) VALUES (?, 'payment_submitted', ?, ?, ?, ?, 0, 0, NOW())");
        if ($n_stmt) {
            $n_stmt->bind_param("isssi", $student_id, $n_title, $n_msg, $n_url, $sub_id);
            $n_stmt->execute();
            $n_stmt->close();
        }

        $conn->commit();
        return $sub_id;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * Drop-in alias for submitFeePayment
 */
function submitFeePayment($conn, $student_id, $months, $amount, $pay_date, $mode, $ref, $proof = '', $submitted_by = 'Student', &$error = null) {
    return recordFeePaymentSubmission($conn, [
        'student_id' => $student_id,
        'months' => $months,
        'amount_submitted' => $amount,
        'payment_date' => $pay_date,
        'payment_mode' => $mode,
        'transaction_reference' => $ref,
        'proof_path' => $proof,
        'submitted_by' => $submitted_by
    ], $error);
}

/**
 * Admin approval of a fee payment submission
 * Automatically generates unique official receipt with exact billing months breakdown table
 */
function approveFeePaymentSubmission($conn, $submission_id, $admin_id, $admin_name, $remarks = '', &$error = null) {
    $submission_id = intval($submission_id);
    if ($submission_id <= 0) {
        $error = "Invalid submission ID.";
        return false;
    }

    $conn->begin_transaction();
    try {
        // Lock and verify payment submission
        $sub_res = $conn->query("SELECT * FROM fee_payment_submissions WHERE id = {$submission_id} FOR UPDATE");
        $sub = $sub_res ? $sub_res->fetch_assoc() : null;
        if (!$sub) {
            $conn->rollback();
            $error = "Payment submission record not found.";
            return false;
        }
        if ($sub['status'] !== 'submitted' || !empty($sub['receipt_no']) || !empty($sub['receipt_id'])) {
            $conn->rollback();
            $error = "Payment submission is already " . strtoupper($sub['status']) . " and cannot be approved again.";
            return false;
        }

        // Check if receipt already exists for this submission to strictly prevent duplicate receipts
        $chk_dup = $conn->query("SELECT receipt_no FROM fee_receipts WHERE payment_submission_id = {$submission_id} LIMIT 1");
        if ($chk_dup && $cdr = $chk_dup->fetch_assoc()) {
            $conn->rollback();
            $error = "Receipt already generated for this payment (#{$cdr['receipt_no']}). Duplicate receipt generation prevented.";
            return false;
        }

        $month_ids = json_decode($sub['billing_months_json'], true) ?: [];
        if (empty($month_ids)) {
            $conn->rollback();
            $error = "No billing months linked to this submission.";
            return false;
        }

        $stu_id = (int)$sub['student_id'];
        $stu_res = $conn->query("SELECT full_name, room_no, bed_no, monthly_fee, admission_date, contact, email FROM students WHERE id = {$stu_id} LIMIT 1");
        $stu = $stu_res ? $stu_res->fetch_assoc() : null;
        $student_name = $stu ? ($stu['full_name'] ?: 'Student #' . $stu_id) : 'Student #' . $stu_id;
        
        // Resolve current active room & bed allocation
        $room_no = '';
        $bed_no = '';
        $ra_chk = $conn->query("SELECT r.room_no, ra.bed_no FROM room_allotments ra JOIN rooms r ON ra.room_id = r.id WHERE ra.student_id = {$stu_id} AND ra.status = 'allocated' ORDER BY ra.id DESC LIMIT 1")->fetch_assoc();
        if ($ra_chk) {
            $room_no = $ra_chk['room_no'];
            $bed_no = (string)$ra_chk['bed_no'];
        } else {
            $room_no = $sub['room_no'] ?: ($stu['room_no'] ?? '');
            $bed_no = $sub['bed_no'] ?: ($stu['bed_no'] ?? '');
        }

        $monthly_rate = (float)($stu['monthly_fee'] ?? 0);
        $amt = (float)$sub['amount_submitted'];
        $mode = $sub['payment_mode'];
        $ref = $sub['transaction_reference'] ?: '';
        $pay_date = $sub['payment_date'];

        // 1. Generate unique sequential receipt number
        $receipt_no = generateUniqueReceiptNumber($conn);
        $amount_words = amountInWords($amt);

        // 2. Build detailed billing months table for receipt
        $billing_months_table = [];
        $month_labels = [];
        $start_date = null;
        $end_date = null;

        $u_sched = $conn->prepare("UPDATE student_fee_schedules SET status = 'paid', paid_amount = fee_amount, notes = ?, updated_at = NOW() WHERE id = ?");
        $notes = "Approved Receipt: " . $receipt_no . " (" . $admin_name . ")";

        foreach ($month_ids as $sid) {
            $u_sched->bind_param("si", $notes, $sid);
            $u_sched->execute();

            $s_info = $conn->query("SELECT id, month_number, cycle_label, cycle_start_date, cycle_end_date, fee_amount FROM student_fee_schedules WHERE id = {$sid}")->fetch_assoc();
            if ($s_info) {
                $m_name = date('F Y', strtotime($s_info['cycle_start_date']));
                $month_labels[] = $m_name;
                $period_str = formatUIDate($s_info['cycle_start_date']) . ' – ' . formatUIDate($s_info['cycle_end_date']);
                
                $billing_months_table[] = [
                    'schedule_id' => (int)$s_info['id'],
                    'month_number' => (int)$s_info['month_number'],
                    'month_name' => $m_name,
                    'period' => $period_str,
                    'fee_amount' => (float)$s_info['fee_amount'],
                    'status' => 'PAID'
                ];

                if (!$start_date || $s_info['cycle_start_date'] < $start_date) $start_date = $s_info['cycle_start_date'];
                if (!$end_date || $s_info['cycle_end_date'] > $end_date) $end_date = $s_info['cycle_end_date'];
            }
        }
        $u_sched->close();

        $billing_months_json = json_encode($billing_months_table, JSON_UNESCAPED_UNICODE);

        // 3. Insert official receipt record
        $r_stmt = $conn->prepare("
            INSERT INTO fee_receipts (
                receipt_no, payment_submission_id, student_id, student_name, room_no, bed_no,
                monthly_rate, total_amount, amount_in_words, payment_mode, transaction_reference,
                payment_date, approval_date, approved_by, approved_by_name, billing_months_json, notes, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, NOW())
        ");
        if (!$r_stmt) throw new Exception("Receipt prepare failed: " . $conn->error);
        $r_stmt->bind_param(
            "siisssddssssisss",
            $receipt_no, $submission_id, $stu_id, $student_name, $room_no, $bed_no,
            $monthly_rate, $amt, $amount_words, $mode, $ref,
            $pay_date, $admin_id, $admin_name, $billing_months_json, $remarks
        );
        if (!$r_stmt->execute()) throw new Exception("Receipt execute failed: " . $r_stmt->error);
        $receipt_id = $conn->insert_id;
        $r_stmt->close();

        // 4. Update submission status to approved and link receipt
        $stmt = $conn->prepare("UPDATE fee_payment_submissions SET status = 'approved', receipt_no = ?, receipt_id = ?, approved_by = ?, approved_by_name = ?, approved_at = NOW(), admin_remarks = ?, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("siissi", $receipt_no, $receipt_id, $admin_id, $admin_name, $remarks, $submission_id);
        $stmt->execute();
        $stmt->close();

        // 5. Insert confirmed payment ledger entry in `fees` table
        $desc = "Approved Payment (" . implode(', ', $month_labels) . ") - Receipt #" . $receipt_no;
        if (!empty($remarks)) $desc .= " - " . $remarks;
        $adm_date = $stu['admission_date'] ?? $pay_date;

        $f_stmt = $conn->prepare("INSERT INTO fees (student_id, admin_id, admin_name, paid_amount, payment_method, transaction_reference, fee_amount_total, yearly_due, payment_status, total_fee, fee_plan, fee_type, monthly_rate, admission_date, cycle_start_date, cycle_end_date, due_date, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0.00, 'paid', ?, 'Monthly', 'Hostel', ?, ?, ?, ?, ?, ?, NOW(), NOW())");
        $f_stmt->bind_param("iisdssdddsssss", $stu_id, $admin_id, $admin_name, $amt, $mode, $ref, $amt, $amt, $monthly_rate, $adm_date, $start_date, $end_date, $start_date, $desc);
        $f_stmt->execute();
        $f_stmt->close();

        // 6. Update student yearly dues
        $conn->query("UPDATE fees SET yearly_due = GREATEST(0, yearly_due - {$amt}), updated_at = NOW() WHERE student_id = {$stu_id} AND payment_status != 'paid' ORDER BY id ASC LIMIT 1");

        // 7. Create in-app & browser notification for student
        $months_text = implode(' and ', $month_labels);
        $notif_title = "Hostel Fee Payment Approved";
        $notif_msg = "Your payment of ₹" . number_format($amt, 2) . " has been approved for {$months_text}. Receipt No: {$receipt_no}.";
        $notif_url = "view-receipt.php?receipt_no=" . urlencode($receipt_no);

        $n_stmt = $conn->prepare("INSERT INTO student_notifications (student_id, type, title, message, link_url, related_id, is_read, browser_notified, created_at) VALUES (?, 'payment_approved', ?, ?, ?, ?, 0, 0, NOW())");
        if ($n_stmt) {
            $n_stmt->bind_param("isssi", $stu_id, $notif_title, $notif_msg, $notif_url, $receipt_id);
            $n_stmt->execute();
            $n_stmt->close();
        }

        $conn->commit();

        // Optional external triggers
        try {
            if (function_exists('triggerPaymentApprovalNotifications')) {
                triggerPaymentApprovalNotifications($conn, $submission_id);
            }
        } catch (Throwable $notifEx) {
            error_log("Payment confirmation notification error: " . $notifEx->getMessage());
        }

        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * Admin rejection of a fee payment submission
 */
function rejectFeePaymentSubmission($conn, $submission_id, $admin_id, $admin_name, $rejection_reason, &$error = null) {
    $submission_id = intval($submission_id);
    $rejection_reason = trim($rejection_reason);
    if ($submission_id <= 0) {
        $error = "Invalid submission ID.";
        return false;
    }
    if (empty($rejection_reason)) {
        $error = "Rejection reason is required.";
        return false;
    }

    $sub_res = $conn->query("SELECT * FROM fee_payment_submissions WHERE id = {$submission_id} FOR UPDATE");
    $sub = $sub_res ? $sub_res->fetch_assoc() : null;
    if (!$sub) {
        $error = "Payment submission record not found.";
        return false;
    }
    if ($sub['status'] !== 'submitted') {
        $error = "Payment submission is already " . strtoupper($sub['status']) . " and cannot be rejected.";
        return false;
    }

    $month_ids = json_decode($sub['billing_months_json'], true) ?: [];
    $stu_id = (int)$sub['student_id'];
    $amt = (float)$sub['amount_submitted'];

    $conn->begin_transaction();
    try {
        // 1. Update submission status to rejected
        $stmt = $conn->prepare("UPDATE fee_payment_submissions SET status = 'rejected', rejection_reason = ?, admin_remarks = ?, approved_by = ?, approved_by_name = ?, approved_at = NOW(), updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("ssisi", $rejection_reason, $rejection_reason, $admin_id, $admin_name, $submission_id);
        $stmt->execute();
        $stmt->close();

        // 2. Revert schedule rows to 'rejected' so they stay red with note and allow resubmission
        $u_sched = $conn->prepare("UPDATE student_fee_schedules SET status = 'rejected', payment_submission_id = NULL, notes = ?, updated_at = NOW() WHERE id = ?");
        $note = "Payment Rejected: " . $rejection_reason;
        $month_labels = [];
        foreach ($month_ids as $sid) {
            $u_sched->bind_param("si", $note, $sid);
            $u_sched->execute();

            $s_info = $conn->query("SELECT cycle_start_date FROM student_fee_schedules WHERE id = {$sid}")->fetch_assoc();
            if ($s_info) {
                $month_labels[] = date('F Y', strtotime($s_info['cycle_start_date']));
            }
        }
        $u_sched->close();

        // 3. Insert student notification
        $months_text = implode(', ', $month_labels);
        $notif_title = "Fee Payment Submission Rejected";
        $notif_msg = "Your payment submission of ₹" . number_format($amt, 2) . " for {$months_text} was rejected by admin. Reason: {$rejection_reason}. You can resubmit payment.";
        $notif_url = "student-fee-payment.php";

        $n_stmt = $conn->prepare("INSERT INTO student_notifications (student_id, type, title, message, link_url, related_id, is_read, browser_notified, created_at) VALUES (?, 'payment_rejected', ?, ?, ?, ?, 0, 0, NOW())");
        if ($n_stmt) {
            $n_stmt->bind_param("isssi", $stu_id, $notif_title, $notif_msg, $notif_url, $submission_id);
            $n_stmt->execute();
            $n_stmt->close();
        }

        $conn->commit();

        try {
            if (function_exists('triggerPaymentApprovalNotifications')) {
                triggerPaymentApprovalNotifications($conn, $submission_id);
            }
        } catch (Throwable $notifEx) {
            error_log("Payment rejection notification error: " . $notifEx->getMessage());
        }

        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * Scan and generate Fee Due In 7 Days notifications for a student
 * Prevents duplicates by tracking student_id and month_key
 */
function checkAndGenerateFeeDueNotifications($conn, $student_id) {
    $student_id = intval($student_id);
    if ($student_id <= 0) return 0;

    $today = date('Y-m-d');
    $seven_days_later = date('Y-m-d', strtotime('+7 days'));

    $q = $conn->prepare("
        SELECT id, month_number, cycle_label, cycle_start_date, cycle_end_date, due_date, fee_amount, status
        FROM student_fee_schedules
        WHERE student_id = ? 
          AND status IN ('unpaid', 'rejected')
          AND due_date IS NOT NULL
          AND due_date BETWEEN ? AND ?
    ");
    $q->bind_param("iss", $student_id, $today, $seven_days_later);
    $q->execute();
    $res = $q->get_result();
    $count = 0;

    while ($row = $res->fetch_assoc()) {
        $month_key = date('Y-m', strtotime($row['cycle_start_date']));
        $month_name = date('F Y', strtotime($row['cycle_start_date']));
        $fee_fmt = number_format((float)$row['fee_amount'], 2);
        $due_fmt = formatUIDate($row['due_date']);

        // Check if reminder already generated for this student and month_key
        $chk = $conn->prepare("SELECT id FROM student_notifications WHERE student_id = ? AND type = 'fee_due_7days' AND month_key = ? LIMIT 1");
        $chk->bind_param("is", $student_id, $month_key);
        $chk->execute();
        $chk->store_result();

        if ($chk->num_rows == 0) {
            $title = "Hostel Fee Due Reminder";
            $message = "Your hostel fee of ₹{$fee_fmt} for {$month_name} is due on {$due_fmt}.";
            $link = "student-fee-payment.php";
            $sched_id = (int)$row['id'];

            $ins = $conn->prepare("
                INSERT INTO student_notifications (student_id, type, title, message, link_url, related_id, month_key, is_read, browser_notified, created_at)
                VALUES (?, 'fee_due_7days', ?, ?, ?, ?, ?, 0, 0, NOW())
            ");
            $ins->bind_param("isssis", $student_id, $title, $message, $link, $sched_id, $month_key);
            if ($ins->execute()) {
                $count++;
            }
            $ins->close();
        }
        $chk->close();
    }
    $q->close();
    return $count;
}

/**
 * Get unread notification count for a student
 */
function getStudentUnreadNotificationCount($conn, $student_id) {
    $student_id = intval($student_id);
    if ($student_id <= 0) return 0;
    $res = $conn->query("SELECT COUNT(*) AS total FROM student_notifications WHERE student_id = {$student_id} AND is_read = 0");
    return ($res && $r = $res->fetch_assoc()) ? (int)$r['total'] : 0;
}

/**
 * Mark a single student notification as read
 */
function markStudentNotificationRead($conn, $notif_id, $student_id) {
    $notif_id = intval($notif_id);
    $student_id = intval($student_id);
    $stmt = $conn->prepare("UPDATE student_notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND student_id = ?");
    $stmt->bind_param("ii", $notif_id, $student_id);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Mark all notifications for a student as read
 */
function markAllStudentNotificationsRead($conn, $student_id) {
    $student_id = intval($student_id);
    $stmt = $conn->prepare("UPDATE student_notifications SET is_read = 1, read_at = NOW() WHERE student_id = ? AND is_read = 0");
    $stmt->bind_param("i", $student_id);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}


/**
 * Normalize mobile numbers to 10 digits
 */
function normalizeMobileNumber($mobile) {
    if (empty($mobile)) return '';
    $clean = preg_replace('/\D+/', '', trim($mobile));
    if (strlen($clean) === 12 && substr($clean, 0, 2) === '91') {
        $clean = substr($clean, 2);
    } elseif (strlen($clean) === 11 && substr($clean, 0, 1) === '0') {
        $clean = substr($clean, 1);
    }
    return $clean;
}

/**
 * Check duplicate mobile status across students and admission applications
 */
function checkMobileDuplicateStatus($conn, $mobile, $exclude_student_id = null, $exclude_app_id = null) {
    $norm = normalizeMobileNumber($mobile);
    if (empty($norm) || strlen($norm) < 10) {
        return ['status' => 'invalid', 'message' => 'Please enter a valid 10-digit mobile number.'];
    }

    $search = "%" . $norm;

    // 1. Check existing active students
    $sql_stu = "SELECT id, full_name, contact, room_no, bed_no, admission_date FROM students WHERE contact LIKE ?";
    if ($exclude_student_id) {
        $sql_stu .= " AND id != " . intval($exclude_student_id);
    }
    $sql_stu .= " LIMIT 1";
    $stmt = $conn->prepare($sql_stu);
    if ($stmt) {
        $stmt->bind_param("s", $search);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            $stmt->close();
            return [
                'status' => 'registered_student',
                'message' => 'This mobile number is already registered with an active student. Please contact hostel administration.',
                'student_id' => $row['id'],
                'student_name' => $row['full_name'],
                'room_no' => $row['room_no'],
                'bed_no' => $row['bed_no']
            ];
        }
        $stmt->close();
    }

    // 2. Check pending / approved / rejected applications
    $sql_app = "SELECT id, application_no, full_name, contact, status, created_at FROM admission_applications WHERE contact LIKE ?";
    if ($exclude_app_id) {
        $sql_app .= " AND id != " . intval($exclude_app_id);
    }
    $sql_app .= " ORDER BY id DESC LIMIT 1";
    $stmt2 = $conn->prepare($sql_app);
    if ($stmt2) {
        $stmt2->bind_param("s", $search);
        $stmt2->execute();
        $res2 = $stmt2->get_result();
        if ($res2 && $row2 = $res2->fetch_assoc()) {
            $stmt2->close();
            $appStatus = strtolower($row2['status']);
            if ($appStatus === 'pending') {
                return [
                    'status' => 'pending_application',
                    'message' => "An admission application with this mobile number is already pending approval (Application ID: {$row2['application_no']}).",
                    'application_no' => $row2['application_no'],
                    'application_id' => $row2['id']
                ];
            } elseif ($appStatus === 'approved') {
                return [
                    'status' => 'approved_application',
                    'message' => "An application with this mobile number has already been approved. Please contact hostel administration.",
                    'application_no' => $row2['application_no'],
                    'application_id' => $row2['id']
                ];
            } elseif ($appStatus === 'rejected') {
                return [
                    'status' => 'rejected_application',
                    'message' => "An application with this mobile number was previously rejected. Contact administration or request an update.",
                    'application_no' => $row2['application_no'],
                    'application_id' => $row2['id']
                ];
            }
        }
        $stmt2->close();
    }

    return ['status' => 'available', 'message' => 'Mobile number is available.'];
}

/**
 * Standardized Bed Availability and Color Mapping:
 * GREEN = AVAILABLE
 * RED = BOOKED / RESERVED / OCCUPIED
 */
function getRoomBedAvailabilityStatus($conn, $room_id, $capacity = null, $exclude_student_id = 0) {
    $room_id = intval($room_id);
    $exclude_student_id = intval($exclude_student_id);
    if ($room_id <= 0) return ['available_beds' => [], 'occupied_beds' => [], 'beds' => [], 'capacity' => 0];

    // Fetch room details including monthly_fee
    $room_info = null;
    $rq = $conn->query("SELECT id, room_no, name, type, capacity, monthly_fee, floor, description, status, is_active FROM rooms WHERE id = {$room_id} LIMIT 1");
    if ($rq && $r = $rq->fetch_assoc()) {
        $room_info = $r;
        if ($capacity === null || (int)$capacity <= 0) {
            $capacity = (int)$r['capacity'];
        }
    }
    $room_default_fee = $room_info ? (float)$room_info['monthly_fee'] : 0.0;
    if ($capacity === null || (int)$capacity <= 0) {
        $capacity = 10;
    }
    $capacity = max(1, (int)$capacity);

    // Fetch beds from room_beds table
    $bed_rows = [];
    $bq = $conn->query("SELECT bed_no, bed_label, custom_monthly_fee, is_active FROM room_beds WHERE room_id = {$room_id} ORDER BY bed_no ASC");
    if ($bq && $bq->num_rows > 0) {
        while ($brow = $bq->fetch_assoc()) {
            $bed_rows[(int)$brow['bed_no']] = $brow;
        }
    }
    // Fallback if room_beds is empty
    if (empty($bed_rows)) {
        for ($i = 1; $i <= $capacity; $i++) {
            $bed_rows[$i] = [
                'bed_no' => $i,
                'bed_label' => 'Bed ' . $i,
                'custom_monthly_fee' => null,
                'is_active' => 1
            ];
        }
    }

    // 1. Fetch occupied beds from room_allotments (status='allocated')
    $occupied_map = [];
    $stmt_occ = $conn->prepare("
        SELECT ra.bed_no, ra.allot_date, ra.monthly_fee, s.id as student_id, s.full_name, s.contact
        FROM room_allotments ra
        LEFT JOIN students s ON ra.student_id = s.id
        WHERE ra.room_id = ? AND ra.status = 'allocated'
    ");
    if ($stmt_occ) {
        $stmt_occ->bind_param("i", $room_id);
        $stmt_occ->execute();
        $res_occ = $stmt_occ->get_result();
        while ($row = $res_occ->fetch_assoc()) {
            $occupied_map[(int)$row['bed_no']] = [
                'type' => 'occupied',
                'student_id' => $row['student_id'],
                'full_name' => $row['full_name'] ?: 'Student #' . $row['student_id'],
                'contact' => $row['contact'],
                'allot_date' => $row['allot_date'],
                'monthly_fee' => $row['monthly_fee']
            ];
        }
        $stmt_occ->close();
    }

    // 2. Fetch reserved beds from pending admission applications
    $reserved_map = [];
    $stmt_res = $conn->prepare("
        SELECT allocated_bed_no, application_no, full_name, contact, joining_date, student_id
        FROM admission_applications
        WHERE allocated_room_id = ? AND status = 'pending' AND allocated_bed_no IS NOT NULL AND allocated_bed_no > 0
    ");
    if ($stmt_res) {
        $stmt_res->bind_param("i", $room_id);
        $stmt_res->execute();
        $res_res = $stmt_res->get_result();
        while ($row = $res_res->fetch_assoc()) {
            $reserved_map[(int)$row['allocated_bed_no']] = [
                'type' => 'reserved',
                'application_no' => $row['application_no'],
                'full_name' => $row['full_name'],
                'contact' => $row['contact'],
                'joining_date' => $row['joining_date'],
                'student_id' => $row['student_id'] ?? null
            ];
        }
        $stmt_res->close();
    }

    $available_beds = [];
    $occupied_beds = [];
    $beds = [];

    foreach ($bed_rows as $i => $b_meta) {
        $custom_fee = ($b_meta['custom_monthly_fee'] !== null) ? (float)$b_meta['custom_monthly_fee'] : null;
        $has_override = ($custom_fee !== null);
        $effective_fee = $has_override ? $custom_fee : $room_default_fee;
        $b_label = !empty($b_meta['bed_label']) ? $b_meta['bed_label'] : ('Bed ' . $i);

        if (isset($occupied_map[$i])) {
            $isCurrentStudent = ($exclude_student_id > 0 && isset($occupied_map[$i]['student_id']) && (int)$occupied_map[$i]['student_id'] === $exclude_student_id);
            if ($isCurrentStudent) {
                $available_beds[] = $i;
                $beds[] = [
                    'bed_no' => $i,
                    'bed_label' => $b_label,
                    'label' => $b_label,
                    'room_default_fee' => $room_default_fee,
                    'custom_monthly_fee' => $custom_fee,
                    'effective_monthly_fee' => $effective_fee,
                    'monthly_fee' => $effective_fee,
                    'has_override' => $has_override,
                    'is_available' => true,
                    'is_current' => true,
                    'status' => 'current',
                    'color' => 'blue',
                    'badge_class' => 'bg-primary',
                    'border_class' => 'border-primary',
                    'card_bg' => '#cfe2ff',
                    'badge_text' => 'Current Bed',
                    'occupant' => $occupied_map[$i],
                    'details' => $occupied_map[$i]
                ];
            } else {
                $occupied_beds[] = $i;
                $beds[] = [
                    'bed_no' => $i,
                    'bed_label' => $b_label,
                    'label' => $b_label,
                    'room_default_fee' => $room_default_fee,
                    'custom_monthly_fee' => $custom_fee,
                    'effective_monthly_fee' => $effective_fee,
                    'monthly_fee' => $effective_fee,
                    'has_override' => $has_override,
                    'is_available' => false,
                    'is_current' => false,
                    'status' => 'occupied',
                    'color' => 'red',
                    'badge_class' => 'bg-danger',
                    'border_class' => 'border-danger',
                    'card_bg' => '#ffebee',
                    'badge_text' => 'Occupied',
                    'occupant' => $occupied_map[$i],
                    'details' => $occupied_map[$i]
                ];
            }
        } elseif (isset($reserved_map[$i])) {
            $isCurrentStudent = ($exclude_student_id > 0 && !empty($reserved_map[$i]['student_id']) && (int)$reserved_map[$i]['student_id'] === $exclude_student_id);
            if ($isCurrentStudent) {
                $available_beds[] = $i;
                $beds[] = [
                    'bed_no' => $i,
                    'bed_label' => $b_label,
                    'label' => $b_label,
                    'room_default_fee' => $room_default_fee,
                    'custom_monthly_fee' => $custom_fee,
                    'effective_monthly_fee' => $effective_fee,
                    'monthly_fee' => $effective_fee,
                    'has_override' => $has_override,
                    'is_available' => true,
                    'is_current' => true,
                    'status' => 'current',
                    'color' => 'blue',
                    'badge_class' => 'bg-primary',
                    'border_class' => 'border-primary',
                    'card_bg' => '#cfe2ff',
                    'badge_text' => 'Current Bed',
                    'occupant' => $reserved_map[$i],
                    'details' => $reserved_map[$i]
                ];
            } else {
                $occupied_beds[] = $i;
                $beds[] = [
                    'bed_no' => $i,
                    'bed_label' => $b_label,
                    'label' => $b_label,
                    'room_default_fee' => $room_default_fee,
                    'custom_monthly_fee' => $custom_fee,
                    'effective_monthly_fee' => $effective_fee,
                    'monthly_fee' => $effective_fee,
                    'has_override' => $has_override,
                    'is_available' => false,
                    'is_current' => false,
                    'status' => 'reserved',
                    'color' => 'orange',
                    'badge_class' => 'bg-warning text-dark',
                    'border_class' => 'border-warning',
                    'card_bg' => '#fff3cd',
                    'badge_text' => 'Reserved (Pending App)',
                    'occupant' => $reserved_map[$i],
                    'details' => $reserved_map[$i]
                ];
            }
        } else {
            $available_beds[] = $i;
            $beds[] = [
                'bed_no' => $i,
                'bed_label' => $b_label,
                'label' => $b_label,
                'room_default_fee' => $room_default_fee,
                'custom_monthly_fee' => $custom_fee,
                'effective_monthly_fee' => $effective_fee,
                'monthly_fee' => $effective_fee,
                'has_override' => $has_override,
                'is_available' => true,
                'is_current' => false,
                'status' => 'available',
                'color' => 'green',
                'badge_class' => 'bg-success',
                'border_class' => 'border-success',
                'card_bg' => '#e8f5e9',
                'badge_text' => 'Available',
                'occupant' => null,
                'details' => null
            ];
        }
    }

    return [
        'room' => $room_info,
        'available_beds' => array_values($available_beds),
        'occupied_beds' => array_values($occupied_beds),
        'beds' => array_values($beds),
        'capacity' => count($beds),
        'available_count' => count($available_beds),
        'occupied_count' => count($occupied_beds)
    ];
}

/**
 * MODULE 1: Create a new hostel room with automatic sequential bed creation (Bed 1..N)
 */
function createHostelRoom($conn, $data, &$error = null) {
    $room_no = trim($data['room_no'] ?? '');
    $name = trim($data['name'] ?? '');
    $type = trim($data['type'] ?? 'Girls');
    $capacity = intval($data['capacity'] ?? 0);
    $monthly_fee = floatval($data['monthly_fee'] ?? 0);
    $floor = intval($data['floor'] ?? 1);
    $description = trim($data['description'] ?? '');
    $is_active = isset($data['is_active']) ? intval($data['is_active']) : 1;

    if (empty($room_no)) {
        $error = "Room number / identifier is required.";
        return false;
    }
    if ($capacity < 1) {
        $error = "Room capacity must be at least 1 bed.";
        return false;
    }
    if ($monthly_fee < 0) {
        $error = "Monthly fee cannot be negative.";
        return false;
    }

    // Check room_no uniqueness
    $chk = $conn->prepare("SELECT id FROM rooms WHERE room_no = ? LIMIT 1");
    $chk->bind_param("s", $room_no);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows > 0) {
        $chk->close();
        $error = "Room number '{$room_no}' already exists. Please choose a unique room number.";
        return false;
    }
    $chk->close();

    if (empty($name)) {
        $name = "Room " . $room_no;
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO rooms (room_no, name, type, capacity, monthly_fee, floor, description, status, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 'available', ?)");
        $stmt->bind_param("sssidisi", $room_no, $name, $type, $capacity, $monthly_fee, $floor, $description, $is_active);
        if (!$stmt->execute()) {
            throw new Exception("Error creating room: " . $stmt->error);
        }
        $room_id = $conn->insert_id;
        $stmt->close();

        // Automatically create Bed 1 .. Bed N (restarting from 1 in every room)
        $bed_stmt = $conn->prepare("INSERT INTO room_beds (room_id, bed_no, bed_label, custom_monthly_fee, is_active) VALUES (?, ?, ?, NULL, 1)");
        for ($b = 1; $b <= $capacity; $b++) {
            $label = "Bed " . $b;
            $bed_stmt->bind_param("iis", $room_id, $b, $label);
            if (!$bed_stmt->execute()) {
                throw new Exception("Error creating Bed {$b}: " . $bed_stmt->error);
            }
        }
        $bed_stmt->close();

        $conn->commit();
        return $room_id;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * MODULE 2, 3, 6: Update existing room details, capacity, and default monthly fee
 */
function updateHostelRoom($conn, $room_id, $data, &$error = null) {
    $room_id = intval($room_id);
    if ($room_id <= 0) {
        $error = "Invalid room ID.";
        return false;
    }

    $rq = $conn->query("SELECT * FROM rooms WHERE id = {$room_id} LIMIT 1");
    $current = $rq ? $rq->fetch_assoc() : null;
    if (!$current) {
        $error = "Room not found.";
        return false;
    }

    $old_room_no = $current['room_no'];
    $old_cap = (int)$current['capacity'];
    $old_fee = (float)$current['monthly_fee'];

    $room_no = trim($data['room_no'] ?? $old_room_no);
    $name = trim($data['name'] ?? $current['name']);
    $type = trim($data['type'] ?? $current['type']);
    $capacity = isset($data['capacity']) ? intval($data['capacity']) : $old_cap;
    $monthly_fee = isset($data['monthly_fee']) ? floatval($data['monthly_fee']) : $old_fee;
    $floor = isset($data['floor']) ? intval($data['floor']) : (int)$current['floor'];
    $description = isset($data['description']) ? trim($data['description']) : ($current['description'] ?? '');
    $is_active = isset($data['is_active']) ? intval($data['is_active']) : (int)($current['is_active'] ?? 1);
    $fee_apply_mode = $data['fee_apply_mode'] ?? 'available_beds'; // 'available_beds', 'all_beds', 'future_only'

    if (empty($room_no)) {
        $error = "Room number cannot be empty.";
        return false;
    }
    if ($capacity < 1) {
        $error = "Room capacity must be at least 1 bed.";
        return false;
    }

    // Check room_no uniqueness if changed
    if ($room_no !== $old_room_no) {
        $chk = $conn->prepare("SELECT id FROM rooms WHERE room_no = ? AND id != ? LIMIT 1");
        $chk->bind_param("si", $room_no, $room_id);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) {
            $chk->close();
            $error = "Room number '{$room_no}' is already used by another room.";
            return false;
        }
        $chk->close();
    }

    // Capacity decrease safety check: Do not delete occupied or reserved beds
    if ($capacity < $old_cap) {
        $occ_chk = $conn->prepare("
            SELECT ra.bed_no, s.full_name 
            FROM room_allotments ra 
            LEFT JOIN students s ON ra.student_id = s.id 
            WHERE ra.room_id = ? AND ra.bed_no > ? AND ra.status = 'allocated'
        ");
        $occ_chk->bind_param("ii", $room_id, $capacity);
        $occ_chk->execute();
        $occ_res = $occ_chk->get_result();
        $blocked_beds = [];
        while ($orow = $occ_res->fetch_assoc()) {
            $blocked_beds[] = "Bed {$orow['bed_no']} (Occupied by {$orow['full_name']})";
        }
        $occ_chk->close();

        $app_chk = $conn->prepare("
            SELECT allocated_bed_no, full_name 
            FROM admission_applications 
            WHERE allocated_room_id = ? AND allocated_bed_no > ? AND status = 'pending'
        ");
        $app_chk->bind_param("ii", $room_id, $capacity);
        $app_chk->execute();
        $app_res = $app_chk->get_result();
        while ($arow = $app_res->fetch_assoc()) {
            $blocked_beds[] = "Bed {$arow['allocated_bed_no']} (Reserved for {$arow['full_name']})";
        }
        $app_chk->close();

        if (!empty($blocked_beds)) {
            $error = "Cannot reduce capacity to {$capacity}. The following bed(s) are currently occupied or reserved: " . implode(', ', $blocked_beds) . ". Please transfer students to other available beds before reducing capacity.";
            return false;
        }
    }

    $conn->begin_transaction();
    try {
        // 1. Update rooms table
        $up = $conn->prepare("UPDATE rooms SET room_no = ?, name = ?, type = ?, capacity = ?, monthly_fee = ?, floor = ?, description = ?, is_active = ? WHERE id = ?");
        $up->bind_param("sssidssii", $room_no, $name, $type, $capacity, $monthly_fee, $floor, $description, $is_active, $room_id);
        if (!$up->execute()) {
            throw new Exception("Failed to update room: " . $up->error);
        }
        $up->close();

        // 2. Cascade room_no change to everywhere room_no is displayed
        if ($room_no !== $old_room_no) {
            $conn->query("UPDATE students SET room_no = '" . $conn->real_escape_string($room_no) . "' WHERE id IN (SELECT student_id FROM room_allotments WHERE room_id = {$room_id} AND status = 'allocated')");
            $conn->query("UPDATE admission_applications SET allocated_room_no = '" . $conn->real_escape_string($room_no) . "' WHERE allocated_room_id = {$room_id}");
        }

        // 3. Handle capacity increase / decrease on room_beds
        if ($capacity > $old_cap) {
            // Add new sequential beds
            $bed_add = $conn->prepare("INSERT INTO room_beds (room_id, bed_no, bed_label, custom_monthly_fee, is_active) VALUES (?, ?, ?, NULL, 1) ON DUPLICATE KEY UPDATE is_active = 1");
            for ($b = $old_cap + 1; $b <= $capacity; $b++) {
                $label = "Bed " . $b;
                $bed_add->bind_param("iis", $room_id, $b, $label);
                $bed_add->execute();
            }
            $bed_add->close();
        } elseif ($capacity < $old_cap) {
            // Remove unallocated beds beyond new capacity
            $conn->query("DELETE FROM room_beds WHERE room_id = {$room_id} AND bed_no > {$capacity}");
        }

        // 4. Handle default charge change options (Module 6)
        if (abs($monthly_fee - $old_fee) > 0.001) {
            if ($fee_apply_mode === 'future_only') {
                // Freeze existing beds at old fee by setting custom_monthly_fee on beds without override
                $conn->query("UPDATE room_beds SET custom_monthly_fee = {$old_fee} WHERE room_id = {$room_id} AND custom_monthly_fee IS NULL");
            }
            // For 'available_beds' or 'all_beds', beds with custom_monthly_fee IS NULL naturally inherit new monthly_fee.
            // Historical fee schedules, invoices, and existing student rent snapshots remain untouched.
        }

        // 5. Recalculate room occupancy status
        $cstmt = $conn->query("SELECT COUNT(*) AS total FROM room_allotments WHERE room_id = {$room_id} AND status='allocated'");
        $occ_cnt = $cstmt ? (int)$cstmt->fetch_assoc()['total'] : 0;
        $new_status = ($occ_cnt >= $capacity) ? 'full' : 'available';
        $conn->query("UPDATE rooms SET status = '{$new_status}' WHERE id = {$room_id}");

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * MODULE 5: Edit individual bed monthly charge override
 */
function updateIndividualBedFee($conn, $room_id, $bed_no, $custom_fee, &$error = null) {
    $room_id = intval($room_id);
    $bed_no = intval($bed_no);

    // Verify bed exists in room_beds
    $chk = $conn->prepare("SELECT id FROM room_beds WHERE room_id = ? AND bed_no = ? LIMIT 1");
    $chk->bind_param("ii", $room_id, $bed_no);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows == 0) {
        // Create bed if inside room capacity
        $rq = $conn->query("SELECT capacity FROM rooms WHERE id = {$room_id} LIMIT 1");
        $rcap = ($rq && $r = $rq->fetch_assoc()) ? (int)$r['capacity'] : 0;
        if ($bed_no >= 1 && $bed_no <= $rcap) {
            $label = "Bed " . $bed_no;
            $ins = $conn->prepare("INSERT INTO room_beds (room_id, bed_no, bed_label, custom_monthly_fee, is_active) VALUES (?, ?, ?, NULL, 1)");
            $ins->bind_param("iis", $room_id, $bed_no, $label);
            $ins->execute();
            $ins->close();
        } else {
            $chk->close();
            $error = "Bed {$bed_no} does not exist in Room ID {$room_id}.";
            return false;
        }
    }
    $chk->close();

    if ($custom_fee === null || $custom_fee === '' || (is_numeric($custom_fee) && floatval($custom_fee) <= 0)) {
        // Reset to default room fee (NULL)
        $stmt = $conn->prepare("UPDATE room_beds SET custom_monthly_fee = NULL WHERE room_id = ? AND bed_no = ?");
        $stmt->bind_param("ii", $room_id, $bed_no);
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    } else {
        $fee_val = floatval($custom_fee);
        $stmt = $conn->prepare("UPDATE room_beds SET custom_monthly_fee = ? WHERE room_id = ? AND bed_no = ?");
        $stmt->bind_param("dii", $fee_val, $room_id, $bed_no);
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }
}

/**
 * MODULE 3 & 7: Add one or more beds to a room
 */
function addBedsToRoom($conn, $room_id, $count_to_add = 1, &$error = null) {
    $room_id = intval($room_id);
    $count_to_add = max(1, intval($count_to_add));

    $rq = $conn->query("SELECT id, room_no, capacity FROM rooms WHERE id = {$room_id} LIMIT 1");
    $room = $rq ? $rq->fetch_assoc() : null;
    if (!$room) {
        $error = "Room not found.";
        return false;
    }

    $mq = $conn->query("SELECT MAX(bed_no) AS max_b FROM room_beds WHERE room_id = {$room_id}");
    $max_bed = ($mq && $m = $mq->fetch_assoc()) ? (int)$m['max_b'] : 0;
    if ($max_bed < (int)$room['capacity']) {
        $max_bed = (int)$room['capacity'];
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO room_beds (room_id, bed_no, bed_label, custom_monthly_fee, is_active) VALUES (?, ?, ?, NULL, 1) ON DUPLICATE KEY UPDATE is_active = 1");
        for ($i = 1; $i <= $count_to_add; $i++) {
            $next_bed = $max_bed + $i;
            $label = "Bed " . $next_bed;
            $stmt->bind_param("iis", $room_id, $next_bed, $label);
            $stmt->execute();
        }
        $stmt->close();

        // Update capacity in rooms table
        $new_cap = $conn->query("SELECT COUNT(*) FROM room_beds WHERE room_id = {$room_id}")->fetch_row()[0];
        $conn->query("UPDATE rooms SET capacity = {$new_cap}, status = IF((SELECT COUNT(*) FROM room_allotments WHERE room_id = {$room_id} AND status='allocated') >= {$new_cap}, 'full', 'available') WHERE id = {$room_id}");

        $conn->commit();
        return $new_cap;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * MODULE 3 & 7: Remove an available bed from a room
 */
function removeBedFromRoom($conn, $room_id, $bed_no, &$error = null) {
    $room_id = intval($room_id);
    $bed_no = intval($bed_no);

    // 1. Check if bed is occupied
    $occ = $conn->prepare("SELECT ra.id, s.full_name FROM room_allotments ra LEFT JOIN students s ON ra.student_id = s.id WHERE ra.room_id = ? AND ra.bed_no = ? AND ra.status = 'allocated' LIMIT 1");
    $occ->bind_param("ii", $room_id, $bed_no);
    $occ->execute();
    $occ_res = $occ->get_result();
    if ($occ_res && $orow = $occ_res->fetch_assoc()) {
        $occ->close();
        $error = "Bed {$bed_no} is currently occupied by student '{$orow['full_name']}'. Please transfer or vacate the student before removing this bed.";
        return false;
    }
    $occ->close();

    // 2. Check if bed is reserved
    $res_chk = $conn->prepare("SELECT application_no, full_name FROM admission_applications WHERE allocated_room_id = ? AND allocated_bed_no = ? AND status = 'pending' LIMIT 1");
    $res_chk->bind_param("ii", $room_id, $bed_no);
    $res_chk->execute();
    $res_res = $res_chk->get_result();
    if ($res_res && $arow = $res_res->fetch_assoc()) {
        $res_chk->close();
        $error = "Bed {$bed_no} is currently reserved by pending application #{$arow['application_no']} ('{$arow['full_name']}'). Please reassign the reservation before removing this bed.";
        return false;
    }
    $res_chk->close();

    $conn->begin_transaction();
    try {
        $conn->query("DELETE FROM room_beds WHERE room_id = {$room_id} AND bed_no = {$bed_no}");

        $cnt_res = $conn->query("SELECT COUNT(*) FROM room_beds WHERE room_id = {$room_id}");
        $new_cap = $cnt_res ? (int)$cnt_res->fetch_row()[0] : 0;
        $conn->query("UPDATE rooms SET capacity = {$new_cap}, status = IF((SELECT COUNT(*) FROM room_allotments WHERE room_id = {$room_id} AND status='allocated') >= {$new_cap}, 'full', 'available') WHERE id = {$room_id}");

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * Delete a room safely (only if no active allocations or reservations)
 */
function deleteHostelRoom($conn, $room_id, &$error = null) {
    $room_id = intval($room_id);
    if ($room_id <= 0) {
        $error = "Invalid room ID.";
        return false;
    }

    $occ = $conn->query("SELECT COUNT(*) AS total FROM room_allotments WHERE room_id = {$room_id} AND status = 'allocated'")->fetch_assoc()['total'];
    if ($occ > 0) {
        $error = "Cannot delete this room. It currently has {$occ} active student allocation(s). Please transfer or vacate all students first.";
        return false;
    }

    $res = $conn->query("SELECT COUNT(*) AS total FROM admission_applications WHERE allocated_room_id = {$room_id} AND status = 'pending'")->fetch_assoc()['total'];
    if ($res > 0) {
        $error = "Cannot delete this room. It currently has {$res} pending admission reservation(s).";
        return false;
    }

    $conn->begin_transaction();
    try {
        $conn->query("DELETE FROM room_beds WHERE room_id = {$room_id}");
        $conn->query("DELETE FROM rooms WHERE id = {$room_id}");
        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * Drop-in helper to return available bed integers for a room
 */
function getAvailableBedsList($conn, $room_id, $capacity = null) {
    $res = getRoomBedAvailabilityStatus($conn, $room_id, $capacity);
    return $res['available_beds'];
}

/**
 * Approve a Pending Admission Application
 */
function approveAdmissionApplication($conn, $application_id, $room_id, $bed_no, $admission_date, $agreed_monthly_fee, $anchor_day, $admin_id, $admin_name, $remarks = '', &$error = null) {
    $application_id = intval($application_id);
    $room_id = intval($room_id);
    $bed_no = intval($bed_no);
    $agreed_monthly_fee = floatval($agreed_monthly_fee);
    $admin_id = intval($admin_id);

    if ($application_id <= 0) {
        $error = "Invalid Application ID.";
        return false;
    }
    if ($room_id <= 0 || $bed_no <= 0) {
        $error = "Please allocate a valid Room and Bed Number.";
        return false;
    }

    $admission_date = parseUIDateToDB($admission_date) ?: date('Y-m-d');
    $anchor_day = (!empty($anchor_day) && (int)$anchor_day > 0) ? (int)$anchor_day : (int)date('j', strtotime($admission_date));

    $conn->begin_transaction();
    try {
        // 1. Lock and revalidate application
        $app_q = $conn->query("SELECT * FROM admission_applications WHERE id = {$application_id} FOR UPDATE");
        $app = $app_q ? $app_q->fetch_assoc() : null;
        if (!$app) {
            throw new Exception("Application record not found.");
        }
        if ($app['status'] !== 'pending') {
            throw new Exception("This application is already " . strtoupper($app['status']) . ".");
        }

        // 2. Lock and revalidate room
        $room_q = $conn->query("SELECT id, room_no, name, capacity, monthly_fee FROM rooms WHERE id = {$room_id} FOR UPDATE");
        $room = $room_q ? $room_q->fetch_assoc() : null;
        if (!$room) {
            throw new Exception("Selected room does not exist.");
        }
        if ($agreed_monthly_fee <= 0) {
            $agreed_monthly_fee = floatval($room['monthly_fee']);
        }

        // 3. Verify selected bed is available (concurrency protection)
        $bed_chk = $conn->prepare("SELECT id FROM room_allotments WHERE room_id = ? AND bed_no = ? AND status = 'allocated' LIMIT 1 FOR UPDATE");
        $bed_chk->bind_param("ii", $room_id, $bed_no);
        $bed_chk->execute();
        $bed_chk->store_result();
        if ($bed_chk->num_rows > 0) {
            $bed_chk->close();
            throw new Exception("Bed {$bed_no} in Room {$room['room_no']} is already occupied! Please choose another bed.");
        }
        $bed_chk->close();

        // 4. Create Student User ID if user account creation exists
        $user_id = 0;
        $hashed_pass = password_hash('Student@' . date('Y'), PASSWORD_DEFAULT);
        $role_student = 'student';
        $email_val = !empty($app['email']) ? $app['email'] : ($app['contact'] . '@hostel.local');
        $u_stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
        if ($u_stmt) {
            $u_stmt->bind_param("ssss", $app['full_name'], $email_val, $hashed_pass, $role_student);
            if ($u_stmt->execute()) {
                $user_id = $conn->insert_id;
            }
            $u_stmt->close();
        }

        // 5. Insert Student record
        $ins_stu = $conn->prepare("
            INSERT INTO students (
                user_id, admission_application_id, application_no, full_name, photo, dob, gender, religion, cast, contact, whatsapp, email,
                address, guardian_name, guardian_contact, admission_date, blood_group, signature, room_no, bed_no, monthly_fee, billing_anchor_day,
                college, field, years, father_name, father_occupation, father_mobile, mother_name, mother_occupation, mother_mobile, emergency_mobile,
                aadhar, guardian_photo, aadhar_front, aadhar_back
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$ins_stu) {
            throw new Exception("Student statement prepare failed: " . $conn->error);
        }

        $ins_stu->bind_param(
            "iissssssssssssssssssidssssssssssssss",
            $user_id, $application_id, $app['application_no'], $app['full_name'], $app['photo'], $app['dob'], $app['gender'],
            $app['religion'], $app['cast'], $app['contact'], $app['whatsapp'], $app['email'], $app['address'], $app['guardian_name'],
            $app['guardian_contact'], $admission_date, $app['blood_group'], $app['signature'], $room['room_no'], $bed_no,
            $agreed_monthly_fee, $anchor_day, $app['college'], $app['field'], $app['years'], $app['father_name'], $app['father_occupation'],
            $app['father_mobile'], $app['mother_name'], $app['mother_occupation'], $app['mother_mobile'], $app['emergency_mobile'],
            $app['aadhar'], $app['guardian_photo'], $app['aadhar_front'], $app['aadhar_back']
        );

        if (!$ins_stu->execute()) {
            throw new Exception("Student insert failed: " . $ins_stu->error);
        }
        $new_student_id = $conn->insert_id;
        $ins_stu->close();

        // 6. Insert Room Allotment
        $allot_date_full = $admission_date . ' ' . date('H:i:s');
        $stmt_allot = $conn->prepare("INSERT INTO room_allotments (student_id, room_id, bed_no, monthly_fee, allot_date, status) VALUES (?, ?, ?, ?, ?, 'allocated')");
        if (!$stmt_allot) throw new Exception("Room allotment prepare failed: " . $conn->error);
        $stmt_allot->bind_param("iiids", $new_student_id, $room_id, $bed_no, $agreed_monthly_fee, $allot_date_full);
        if (!$stmt_allot->execute()) throw new Exception("Room allotment insert failed: " . $stmt_allot->error);
        $stmt_allot->close();

        // 7. Update Room status if full
        $cstmt = $conn->prepare("SELECT COUNT(*) AS total FROM room_allotments WHERE room_id = ? AND status='allocated'");
        $cstmt->bind_param("i", $room_id);
        $cstmt->execute();
        $occ_count = $cstmt->get_result()->fetch_assoc()['total'] ?? 0;
        $cstmt->close();
        if ($occ_count >= (int)$room['capacity']) {
            $conn->query("UPDATE rooms SET status='full' WHERE id={$room_id}");
        }

        // 8. Create initial fee record
        $fee_desc = "Hostel Admission Fee - Room {$room['room_no']} ({$room['name']}), Bed {$bed_no}";
        $ins_fee = $conn->prepare("INSERT INTO fees (student_id, admin_id, admin_name, paid_amount, payment_method, total_fee, fee_amount_total, yearly_due, payment_status, fee_plan, fee_type, monthly_rate, admission_date, cycle_start_date, due_date, description, created_at, updated_at) VALUES (?, ?, ?, 0.00, 'Other', ?, ?, ?, 'pending', 'Monthly', 'Hostel', ?, ?, ?, ?, ?, NOW(), NOW())");
        if ($ins_fee) {
            $ins_fee->bind_param("iisdddsssss", $new_student_id, $admin_id, $admin_name, $agreed_monthly_fee, $agreed_monthly_fee, $agreed_monthly_fee, $agreed_monthly_fee, $admission_date, $admission_date, $admission_date, $fee_desc);
            $ins_fee->execute();
            $ins_fee->close();
        }

        // 9. Generate Student 12-Month Billing Schedule
        generateStudent12MonthSchedule($conn, $new_student_id, $admission_date, $agreed_monthly_fee, $anchor_day);

        // 10. Update admission_applications record to approved
        $up_app = $conn->prepare("
            UPDATE admission_applications SET
                status = 'approved',
                allocated_room_id = ?,
                allocated_room_no = ?,
                allocated_bed_no = ?,
                agreed_monthly_fee = ?,
                created_student_id = ?,
                approved_by = ?,
                approved_by_name = ?,
                approved_at = NOW(),
                admin_remarks = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        if (!$up_app) throw new Exception("Application update prepare failed: " . $conn->error);
        $up_app->bind_param("isidissis", $room_id, $room['room_no'], $bed_no, $agreed_monthly_fee, $new_student_id, $admin_id, $admin_name, $remarks, $application_id);
        if (!$up_app->execute()) throw new Exception("Application update failed: " . $up_app->error);
        $up_app->close();

        $conn->commit();

        // Trigger Admission Confirmation Notifications (SMS & Email to Student & Parent)
        try {
            if (function_exists('triggerAdmissionApprovalNotifications')) {
                triggerAdmissionApprovalNotifications($conn, $new_student_id);
            }
        } catch (Throwable $notifEx) {
            error_log("Admission notification error: " . $notifEx->getMessage());
        }

        return $new_student_id;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * Reject an Admission Application
 */
function rejectAdmissionApplication($conn, $application_id, $rejection_reason, $admin_id, $admin_name, &$error = null) {
    $application_id = intval($application_id);
    $admin_id = intval($admin_id);
    $rejection_reason = trim($rejection_reason);

    if ($application_id <= 0) {
        $error = "Invalid Application ID.";
        return false;
    }
    if (empty($rejection_reason)) {
        $error = "Rejection reason is required.";
        return false;
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("
            UPDATE admission_applications SET
                status = 'rejected',
                rejection_reason = ?,
                allocated_room_id = NULL,
                allocated_room_no = NULL,
                allocated_bed_no = NULL,
                approved_by = ?,
                approved_by_name = ?,
                approved_at = NOW(),
                updated_at = NOW()
            WHERE id = ? AND status = 'pending'
        ");
        if (!$stmt) throw new Exception("Prepare failed: " . $conn->error);
        $stmt->bind_param("sisi", $rejection_reason, $admin_id, $admin_name, $application_id);
        if (!$stmt->execute() || $stmt->affected_rows === 0) {
            throw new Exception("Application is not in pending status or not found.");
        }
        $stmt->close();
        $conn->commit();

        // Trigger Payment Confirmation Notifications (SMS & Email to Student & Parent)
        try {
            if (function_exists('triggerPaymentApprovalNotifications')) {
                triggerPaymentApprovalNotifications($conn, $submission_id);
            }
        } catch (Throwable $notifEx) {
            error_log("Payment confirmation notification error: " . $notifEx->getMessage());
        }

        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

/**
 * Update existing student admission details & Room/Bed change with transaction safety,
 * duplicate mobile checking, future unpaid fee schedule synchronization, and audit logging.
 */
function updateStudentAdmissionDetails($conn, $student_id, $data, $admin_id = null, $admin_name = null, &$error = null) {
    // Support flexible argument order if error reference is passed as 4th parameter:
    // e.g. updateStudentAdmissionDetails($conn, $id, $data, $error)
    if (!is_numeric($admin_id) && $admin_id !== null && $admin_name === null && $error === null) {
        $error = $admin_id;
        $admin_id = intval($_SESSION['ADMIN_ID'] ?? $_SESSION['user_id'] ?? 1);
        $admin_name = $_SESSION['ADMIN_NAME'] ?? $_SESSION['user_name'] ?? 'Admin';
    } else {
        $admin_id = intval($admin_id ?: ($_SESSION['ADMIN_ID'] ?? $_SESSION['user_id'] ?? 1));
        $admin_name = $admin_name ?: ($_SESSION['ADMIN_NAME'] ?? $_SESSION['user_name'] ?? 'Admin');
    }

    $student_id = intval($student_id);
    if ($student_id <= 0) {
        $error = "Invalid student ID.";
        return false;
    }

    $full_name = trim($data['full_name'] ?? '');
    $contact = normalizeMobileNumber($data['contact'] ?? '');
    $whatsapp = normalizeMobileNumber($data['whatsapp'] ?? $contact);
    $email = trim($data['email'] ?? '');
    $dob = parseUIDateToDB($data['dob'] ?? '') ?: null;
    $gender = trim($data['gender'] ?? 'Female');
    $blood_group = trim($data['blood_group'] ?? '');
    $height = trim($data['height'] ?? '');
    $weight = trim($data['weight'] ?? '');
    $religion = trim($data['religion'] ?? '');
    $cast = trim($data['cast'] ?? '');
    $aadhar = trim($data['aadhar'] ?? '');
    $address = trim($data['address'] ?? '');
    $college = trim($data['college'] ?? '');
    $field = trim($data['field'] ?? '');
    $years = trim($data['years'] ?? '');
    $father_name = trim($data['father_name'] ?? '');
    $father_mobile = normalizeMobileNumber($data['father_mobile'] ?? '');
    $father_occupation = trim($data['father_occupation'] ?? '');
    $mother_name = trim($data['mother_name'] ?? '');
    $mother_mobile = normalizeMobileNumber($data['mother_mobile'] ?? '');
    $mother_occupation = trim($data['mother_occupation'] ?? '');
    $guardian_name = trim($data['guardian_name'] ?? '');
    $guardian_contact = normalizeMobileNumber($data['guardian_contact'] ?? '');
    $emergency_mobile = normalizeMobileNumber($data['emergency_mobile'] ?? '');
    $emergency1 = normalizeMobileNumber($data['emergency1'] ?? '');
    $emergency2 = normalizeMobileNumber($data['emergency2'] ?? '');
    $admission_date = parseUIDateToDB($data['admission_date'] ?? '') ?: null;
    $new_room_id = intval($data['room_id'] ?? 0);
    $new_bed_no = intval($data['bed_no'] ?? 0);
    $monthly_fee = floatval($data['monthly_fee'] ?? 0);
    $anchor_day = intval($data['billing_anchor_day'] ?? 0);

    if (empty($full_name)) {
        $error = "Student full name is required.";
        return false;
    }
    if (empty($contact) || strlen($contact) < 10) {
        $error = "Valid 10-digit mobile number is required.";
        return false;
    }
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address or leave it blank.";
        return false;
    }

    // Check duplicate mobile against active students (excluding this student)
    $dup_st = $conn->prepare("SELECT id, full_name FROM students WHERE contact = ? AND id != ? LIMIT 1");
    if ($dup_st) {
        $dup_st->bind_param("si", $contact, $student_id);
        $dup_st->execute();
        $dup_res = $dup_st->get_result();
        if ($dup_res && $d_row = $dup_res->fetch_assoc()) {
            $dup_st->close();
            $error = "Mobile number {$contact} is already in use by active student '{$d_row['full_name']}' (ID #{$d_row['id']}).";
            return false;
        }
        $dup_st->close();
    }

    // Check duplicate mobile against pending applications
    $dup_app = $conn->prepare("SELECT id, application_no, full_name FROM admission_applications WHERE contact = ? AND status = 'pending' AND (student_id IS NULL OR student_id != ?) LIMIT 1");
    if ($dup_app) {
        $dup_app->bind_param("si", $contact, $student_id);
        $dup_app->execute();
        $dup_app_res = $dup_app->get_result();
        if ($dup_app_res && $da_row = $dup_app_res->fetch_assoc()) {
            $dup_app->close();
            $error = "Mobile number {$contact} is already in use by pending application #{$da_row['application_no']} ('{$da_row['full_name']}').";
            return false;
        }
        $dup_app->close();
    }

    $conn->begin_transaction();
    try {
        // 1. Fetch current student details with row lock
        $st_q = $conn->query("SELECT * FROM students WHERE id = {$student_id} FOR UPDATE");
        $st = $st_q ? $st_q->fetch_assoc() : null;
        if (!$st) throw new Exception("Student not found.");

        $old_room_no = $st['room_no'];
        $old_bed_no = (int)$st['bed_no'];
        $old_fee = (float)$st['monthly_fee'];
        $old_anchor = (int)$st['billing_anchor_day'];
        $old_adm_date = $st['admission_date'];

        // Find old room ID
        $old_room_id = 0;
        $old_allot_q = $conn->query("SELECT room_id FROM room_allotments WHERE student_id = {$student_id} AND status = 'allocated' LIMIT 1 FOR UPDATE");
        if ($old_allot_q && $oar = $old_allot_q->fetch_assoc()) {
            $old_room_id = (int)$oar['room_id'];
        } elseif (!empty($old_room_no)) {
            $r_chk = $conn->query("SELECT id FROM rooms WHERE room_no = '" . $conn->real_escape_string($old_room_no) . "' LIMIT 1 FOR UPDATE");
            if ($r_chk && $rcr = $r_chk->fetch_assoc()) {
                $old_room_id = (int)$rcr['id'];
            }
        }

        $room_no_to_save = $old_room_no;
        $bed_no_to_save = (string)$old_bed_no;

        // 2. Validate and execute Room & Bed Allocation
        if ($new_room_id > 0 && $new_bed_no > 0) {
            $rq = $conn->query("SELECT id, room_no, capacity, monthly_fee FROM rooms WHERE id = {$new_room_id} FOR UPDATE");
            $r_info = $rq ? $rq->fetch_assoc() : null;
            if (!$r_info) throw new Exception("Selected room does not exist.");

            $room_cap = (int)$r_info['capacity'];
            if ($new_bed_no < 1 || $new_bed_no > $room_cap) {
                throw new Exception("Bed {$new_bed_no} is outside Room {$r_info['room_no']} capacity (1 - {$room_cap}).");
            }

            if ($new_room_id != $old_room_id || $new_bed_no != $old_bed_no) {
                // Verify new bed is not occupied by another active student
                $bed_chk = $conn->prepare("SELECT id, student_id FROM room_allotments WHERE room_id = ? AND bed_no = ? AND status = 'allocated' AND student_id != ? LIMIT 1 FOR UPDATE");
                $bed_chk->bind_param("iii", $new_room_id, $new_bed_no, $student_id);
                $bed_chk->execute();
                $bed_chk->store_result();
                if ($bed_chk->num_rows > 0) {
                    $bed_chk->close();
                    throw new Exception("Bed {$new_bed_no} in Room {$r_info['room_no']} is already occupied by another student!");
                }
                $bed_chk->close();

                // Verify new bed is not reserved by a pending application
                $app_chk = $conn->prepare("SELECT id, application_no, full_name FROM admission_applications WHERE allocated_room_id = ? AND allocated_bed_no = ? AND status = 'pending' AND (student_id IS NULL OR student_id != ?) LIMIT 1 FOR UPDATE");
                if ($app_chk) {
                    $app_chk->bind_param("iii", $new_room_id, $new_bed_no, $student_id);
                    $app_chk->execute();
                    $app_chk->store_result();
                    if ($app_chk->num_rows > 0) {
                        $app_chk->close();
                        throw new Exception("Bed {$new_bed_no} in Room {$r_info['room_no']} is reserved by a pending admission application!");
                    }
                    $app_chk->close();
                }

                $room_no_to_save = $r_info['room_no'];
                $bed_no_to_save = (string)$new_bed_no;

                // Release previous allotment safely
                $conn->query("UPDATE room_allotments SET status = 'vacated', vacate_date = NOW() WHERE student_id = {$student_id} AND status = 'allocated'");

                // Insert new allotment
                $stmt_allot = $conn->prepare("INSERT INTO room_allotments (student_id, room_id, bed_no, monthly_fee, allot_date, status) VALUES (?, ?, ?, ?, NOW(), 'allocated')");
                $stmt_allot->bind_param("iiid", $student_id, $new_room_id, $new_bed_no, $monthly_fee);
                if (!$stmt_allot->execute()) throw new Exception("Failed to insert new room allotment: " . $stmt_allot->error);
                $stmt_allot->close();

                // Update occupancy for old room if different
                if ($old_room_id > 0 && $old_room_id != $new_room_id) {
                    $conn->query("UPDATE rooms SET status = IF((SELECT COUNT(*) FROM room_allotments WHERE room_id = {$old_room_id} AND status='allocated') >= capacity, 'full', 'available') WHERE id = {$old_room_id}");
                }
                // Update occupancy for new room
                $conn->query("UPDATE rooms SET status = IF((SELECT COUNT(*) FROM room_allotments WHERE room_id = {$new_room_id} AND status='allocated') >= capacity, 'full', 'available') WHERE id = {$new_room_id}");
            } else {
                // Same room & bed: update monthly_fee in room_allotments if changed
                $conn->query("UPDATE room_allotments SET monthly_fee = {$monthly_fee} WHERE student_id = {$student_id} AND status = 'allocated'");
                $room_no_to_save = $r_info['room_no'];
                $bed_no_to_save = (string)$new_bed_no;
            }
        }

        // 3. Update Monthly Rent / Fee on Future Unpaid Schedules (Preserving Historical Paid Records)
        if ($monthly_fee > 0 && abs($monthly_fee - $old_fee) > 0.001) {
            $u_sched = $conn->prepare("UPDATE student_fee_schedules SET fee_amount = ?, updated_at = NOW() WHERE student_id = ? AND status = 'unpaid' AND paid_amount = 0");
            if ($u_sched) {
                $u_sched->bind_param("di", $monthly_fee, $student_id);
                $u_sched->execute();
                $u_sched->close();
            }
            // Update any pending unapproved invoices in fees table
            $conn->query("UPDATE fees SET monthly_rate = {$monthly_fee} WHERE student_id = {$student_id} AND payment_status = 'pending'");
        }

        // 4. Update Billing Anchor Day on Future Unpaid Schedules if changed
        $anchor_to_save = ($anchor_day > 0) ? $anchor_day : $old_anchor;
        if ($anchor_day > 0 && $anchor_day != $old_anchor) {
            $sched_res = $conn->query("SELECT id, month_number, cycle_start_date FROM student_fee_schedules WHERE student_id = {$student_id} AND status = 'unpaid' AND paid_amount = 0 ORDER BY month_number ASC");
            if ($sched_res) {
                $u_cd = $conn->prepare("UPDATE student_fee_schedules SET cycle_start_date = ?, cycle_end_date = ?, due_date = ?, cycle_label = ?, updated_at = NOW() WHERE id = ?");
                $adm_anchor_date = !empty($admission_date) ? $admission_date : $old_adm_date;
                while ($srow = $sched_res->fetch_assoc()) {
                    $m_num = (int)$srow['month_number'];
                    if ($m_num === 1) {
                        $nCycleStart = $adm_anchor_date;
                    } else {
                        $nCycleStart = calculateBillingDate($adm_anchor_date, $m_num - 1, $anchor_day);
                    }
                    $nNextDue = calculateBillingDate($adm_anchor_date, $m_num, $anchor_day);
                    $nCycleEnd = date('Y-m-d', strtotime('-1 day', strtotime($nNextDue)));
                    $nDueDate = $nCycleStart;
                    $mNameYear = date('F Y', strtotime($nCycleStart));
                    $nLabel = "{$mNameYear} (" . formatUIDate($nCycleStart) . " - " . formatUIDate($nCycleEnd) . ")";

                    $u_cd->bind_param("ssssi", $nCycleStart, $nCycleEnd, $nDueDate, $nLabel, $srow['id']);
                    $u_cd->execute();
                }
                $u_cd->close();
            }
        }

        // 5. Update Student Record
        $up = $conn->prepare("
            UPDATE students SET
                full_name = ?,
                contact = ?,
                whatsapp = ?,
                email = ?,
                dob = ?,
                gender = ?,
                blood_group = ?,
                height = ?,
                weight = ?,
                religion = ?,
                cast = ?,
                aadhar = ?,
                address = ?,
                college = ?,
                field = ?,
                years = ?,
                father_name = ?,
                father_mobile = ?,
                father_occupation = ?,
                mother_name = ?,
                mother_mobile = ?,
                mother_occupation = ?,
                guardian_name = ?,
                guardian_contact = ?,
                emergency_mobile = ?,
                emergency1 = ?,
                emergency2 = ?,
                admission_date = COALESCE(?, admission_date),
                room_no = ?,
                bed_no = ?,
                monthly_fee = ?,
                billing_anchor_day = COALESCE(NULLIF(?, 0), billing_anchor_day)
            WHERE id = ?
        ");
        if (!$up) throw new Exception("Prepare student update failed: " . $conn->error);

        $up->bind_param(
            "ssssssssssssssssssssssssssssssdii",
            $full_name, $contact, $whatsapp, $email, $dob, $gender,
            $blood_group, $height, $weight, $religion, $cast, $aadhar, $address,
            $college, $field, $years,
            $father_name, $father_mobile, $father_occupation,
            $mother_name, $mother_mobile, $mother_occupation,
            $guardian_name, $guardian_contact, $emergency_mobile, $emergency1, $emergency2,
            $admission_date, $room_no_to_save, $bed_no_to_save, $monthly_fee, $anchor_to_save, $student_id
        );

        if (!$up->execute()) throw new Exception("Student update failed: " . $up->error);
        $up->close();

        // 6. Audit Logging for Important Changes
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $audit_entries = [];

        if ($full_name !== $st['full_name']) {
            $audit_entries[] = ['full_name', $st['full_name'], $full_name];
        }
        if ($contact !== $st['contact']) {
            $audit_entries[] = ['contact', $st['contact'], $contact];
        }
        if ($email !== ($st['email'] ?? '')) {
            $audit_entries[] = ['email', $st['email'] ?? '', $email];
        }
        if ($room_no_to_save !== $old_room_no) {
            $audit_entries[] = ['room_no', $old_room_no ?: 'None', $room_no_to_save];
        }
        if ((int)$bed_no_to_save !== $old_bed_no) {
            $audit_entries[] = ['bed_no', (string)$old_bed_no, (string)$bed_no_to_save];
        }
        if (abs($monthly_fee - $old_fee) > 0.001) {
            $audit_entries[] = ['monthly_fee', (string)$old_fee, (string)$monthly_fee];
        }
        if ($admission_date && $admission_date !== $old_adm_date) {
            $audit_entries[] = ['admission_date', (string)$old_adm_date, (string)$admission_date];
        }
        if ($anchor_day > 0 && $anchor_day != $old_anchor) {
            $audit_entries[] = ['billing_anchor_day', (string)$old_anchor, (string)$anchor_day];
        }

        if (!empty($audit_entries)) {
            $audit_stmt = $conn->prepare("INSERT INTO student_audit_logs (student_id, admin_id, admin_name, field_name, old_value, new_value, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            if ($audit_stmt) {
                foreach ($audit_entries as $ae) {
                    $audit_stmt->bind_param("iisssss", $student_id, $admin_id, $admin_name, $ae[0], $ae[1], $ae[2], $ip);
                    $audit_stmt->execute();
                }
                $audit_stmt->close();
            }
        }

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        $error = $e->getMessage();
        return false;
    }
}

