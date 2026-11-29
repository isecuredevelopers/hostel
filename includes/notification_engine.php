<?php
/**
 * Unified Notification Engine - Hostel Management System
 * Handles Email (SMTP & PHP Mail), SMS (Fast2SMS & REST APIs),
 * dynamic template rendering, switches, and structured audit logging.
 */

if (!function_exists('getNotificationSettings')) {
    function getNotificationSettings($conn) {
        $settings = [];
        $res = $conn->query("SELECT setting_key, setting_value FROM app_settings");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $settings[$r['setting_key']] = $r['setting_value'];
            }
        }
        return $settings;
    }
}

if (!function_exists('logNotificationAttempt')) {
    function logNotificationAttempt($conn, $data) {
        $stmt = $conn->prepare("
            INSERT INTO notification_logs (
                student_id, student_name, recipient_type, recipient_name, recipient_contact,
                channel, notification_type, billing_cycle, subject, message_body,
                status, provider_response, error_details, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        if (!$stmt) return false;

        $student_id = !empty($data['student_id']) ? (int)$data['student_id'] : null;
        $student_name = $data['student_name'] ?? 'N/A';
        $recipient_type = in_array($data['recipient_type'] ?? '', ['student', 'parent']) ? $data['recipient_type'] : 'student';
        $recipient_name = $data['recipient_name'] ?? $student_name;
        $recipient_contact = $data['recipient_contact'] ?? '';
        $channel = in_array($data['channel'] ?? '', ['email', 'sms']) ? $data['channel'] : 'email';
        $notification_type = $data['notification_type'] ?? 'general';
        $billing_cycle = $data['billing_cycle'] ?? null;
        $subject = $data['subject'] ?? null;
        $message_body = $data['message_body'] ?? '';
        $status = in_array($data['status'] ?? '', ['sent', 'failed', 'skipped']) ? $data['status'] : 'failed';
        $provider_response = $data['provider_response'] ?? null;
        $error_details = $data['error_details'] ?? null;

        $stmt->bind_param(
            "issssssssssss",
            $student_id, $student_name, $recipient_type, $recipient_name, $recipient_contact,
            $channel, $notification_type, $billing_cycle, $subject, $message_body,
            $status, $provider_response, $error_details
        );
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }
}

if (!function_exists('getNotificationTemplate')) {
    function getNotificationTemplate($conn, $templateKey) {
        $stmt = $conn->prepare("SELECT * FROM notification_templates WHERE template_key = ? LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param("s", $templateKey);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res;
    }
}

if (!function_exists('renderNotificationTemplate')) {
    function renderNotificationTemplate($templateText, $data = []) {
        if (empty($templateText)) return '';
        $replace = [];
        foreach ($data as $k => $v) {
            $replace['{' . strtoupper($k) . '}'] = (string)$v;
        }
        return str_replace(array_keys($replace), array_values($replace), $templateText);
    }
}

if (!function_exists('sendEngineSMS')) {
    function sendEngineSMS($conn, $toPhone, $message, $meta = [], &$error = null, &$providerRaw = null) {
        $settings = getNotificationSettings($conn);

        // Check global switches
        $smsGlobal = isset($settings['notif_sms_enabled']) && (string)$settings['notif_sms_enabled'] === '0';
        $smsEnabled = isset($settings['sms_enabled']) && (string)$settings['sms_enabled'] === '0';

        if ($smsGlobal || $smsEnabled) {
            $error = "SMS notifications are currently disabled in settings.";
            $meta['status'] = 'skipped';
            $meta['error_details'] = $error;
            $meta['channel'] = 'sms';
            $meta['recipient_contact'] = $toPhone;
            $meta['message_body'] = $message;
            logNotificationAttempt($conn, $meta);
            return false;
        }

        // Clean phone number (Indian standard format: 10 digits)
        $cleanPhone = preg_replace('/\D+/', '', (string)$toPhone);
        if (strlen($cleanPhone) === 12 && strpos($cleanPhone, '91') === 0) {
            $cleanPhone = substr($cleanPhone, 2);
        }
        if (strlen($cleanPhone) < 10) {
            $error = "Invalid phone number: '{$toPhone}'";
            $meta['status'] = 'failed';
            $meta['error_details'] = $error;
            $meta['channel'] = 'sms';
            $meta['recipient_contact'] = $toPhone;
            $meta['message_body'] = $message;
            logNotificationAttempt($conn, $meta);
            return false;
        }

        $provider = strtolower($settings['sms_provider'] ?? 'fast2sms');
        $apiUrl = trim($settings['sms_api_url'] ?? '');
        $apiKey = trim($settings['sms_api_key'] ?? '');
        $senderId = trim($settings['sms_sender_id'] ?? 'FSTSMS');
        $route = trim($settings['sms_route'] ?? 'q');

        if (empty($apiKey) || empty($apiUrl) || $apiKey === 'YOUR_FAST2SMS_API_KEY') {
            $error = "Configuration Missing: SMS API Key or API URL is not set.";
            $meta['status'] = 'failed';
            $meta['error_details'] = $error;
            $meta['channel'] = 'sms';
            $meta['recipient_contact'] = $cleanPhone;
            $meta['message_body'] = $message;
            logNotificationAttempt($conn, $meta);
            return false;
        }

        $sent = false;
        $httpCode = 0;
        $responseBody = '';

        if ($provider === 'fast2sms') {
            $postData = [
                'route' => $route,
                'message' => $message,
                'language' => 'english',
                'numbers' => $cleanPhone
            ];
            if (!empty($senderId) && $senderId !== 'FSTSMS') {
                $postData['sender_id'] = $senderId;
            }

            $ch = curl_init($apiUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'authorization: ' . $apiKey,
                'Content-Type: application/json',
                'Accept: application/json'
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            $responseBody = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            $providerRaw = "HTTP {$httpCode}: " . $responseBody;
            if ($curlErr) {
                $error = "cURL Error: " . $curlErr;
            } else {
                $resJson = json_decode($responseBody, true);
                if ($httpCode >= 200 && $httpCode < 300 && is_array($resJson) && !empty($resJson['return'])) {
                    $sent = true;
                } else {
                    $errMsg = is_array($resJson) && !empty($resJson['message']) ? (is_array($resJson['message']) ? implode(', ', $resJson['message']) : $resJson['message']) : $responseBody;
                    $error = "Provider Error (HTTP {$httpCode}): " . $errMsg;
                }
            }
        } else {
            // Generic REST HTTP Provider (GET or POST)
            $method = strtoupper($settings['sms_http_method'] ?? 'POST');
            $url = str_replace(
                ['{API_KEY}', '{MOBILE}', '{MESSAGE}', '{SENDER_ID}'],
                [urlencode($apiKey), urlencode($cleanPhone), urlencode($message), urlencode($senderId)],
                $apiUrl
            );

            $ch = curl_init();
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_URL, $apiUrl);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                    'api_key' => $apiKey,
                    'sender' => $senderId,
                    'number' => $cleanPhone,
                    'message' => $message
                ]));
            } else {
                curl_setopt($ch, CURLOPT_URL, $url);
            }
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            $responseBody = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            $providerRaw = "HTTP {$httpCode}: " . $responseBody;
            if ($curlErr) {
                $error = "cURL Error: " . $curlErr;
            } elseif ($httpCode >= 200 && $httpCode < 300) {
                $sent = true;
            } else {
                $error = "HTTP {$httpCode} Error: " . substr($responseBody, 0, 200);
            }
        }

        // Record Log
        $meta['status'] = $sent ? 'sent' : 'failed';
        $meta['channel'] = 'sms';
        $meta['recipient_contact'] = $cleanPhone;
        $meta['message_body'] = $message;
        $meta['provider_response'] = $providerRaw;
        $meta['error_details'] = $error;
        logNotificationAttempt($conn, $meta);

        return $sent;
    }
}

if (!function_exists('sendEngineEmail')) {
    function sendEngineEmail($conn, $toEmail, $toName, $subject, $htmlBody, $meta = [], &$error = null, &$smtpLog = null) {
        $settings = getNotificationSettings($conn);

        // Check global switches
        $emailGlobal = isset($settings['notif_email_enabled']) && (string)$settings['notif_email_enabled'] === '0';
        $smtpEnabled = isset($settings['smtp_enabled']) && (string)$settings['smtp_enabled'] === '1';

        if ($emailGlobal) {
            $error = "Email notifications are globally disabled in settings.";
            $meta['status'] = 'skipped';
            $meta['error_details'] = $error;
            $meta['channel'] = 'email';
            $meta['recipient_contact'] = $toEmail;
            $meta['recipient_name'] = $toName;
            $meta['subject'] = $subject;
            $meta['message_body'] = strip_tags($htmlBody);
            logNotificationAttempt($conn, $meta);
            return false;
        }

        if (empty($toEmail) || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            $error = "Invalid recipient email address: '{$toEmail}'";
            $meta['status'] = 'skipped';
            $meta['error_details'] = $error;
            $meta['channel'] = 'email';
            $meta['recipient_contact'] = $toEmail;
            $meta['recipient_name'] = $toName;
            $meta['subject'] = $subject;
            $meta['message_body'] = strip_tags($htmlBody);
            logNotificationAttempt($conn, $meta);
            return false;
        }

        $fromEmail = !empty($settings['smtp_from_email']) ? $settings['smtp_from_email'] : (!empty($settings['site_contact_email']) ? $settings['site_contact_email'] : 'contact@hostel.com');
        $fromName = !empty($settings['smtp_from_name']) ? $settings['smtp_from_name'] : (!empty($settings['site_name']) ? $settings['site_name'] : 'Hostel Administration');

        $boundary = "----=_Part_" . md5(uniqid(time(), true));
        $textBody = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody));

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

        $sent = false;

        if ($smtpEnabled && !empty($settings['smtp_host'])) {
            $smtpHost = $settings['smtp_host'];
            $smtpPort = (int)($settings['smtp_port'] ?? 587);
            $smtpUser = $settings['smtp_user'] ?? '';
            $smtpPass = $settings['smtp_pass'] ?? '';
            $smtpSecure = strtolower($settings['smtp_secure'] ?? 'tls');

            // Send via socket SMTP
            $sent = sendSocketSMTP($toEmail, $subject, $headers, $body, $smtpHost, $smtpPort, $smtpUser, $smtpPass, $smtpSecure, $error);
            $smtpLog = $sent ? "SMTP Success via {$smtpHost}:{$smtpPort}" : "SMTP Failed: " . $error;
        } else {
            // Fallback to PHP mail()
            $sent = @mail($toEmail, $subject, $body, $headers);
            if (!$sent) {
                $lastErr = error_get_last();
                $error = "mail() failed: " . ($lastErr['message'] ?? 'Check local sendmail or configure SMTP in Email Settings');
                $smtpLog = "PHP mail() failed";
            } else {
                $smtpLog = "PHP mail() delivered to local MTA";
            }
        }

        // Record Log
        $meta['status'] = $sent ? 'sent' : 'failed';
        $meta['channel'] = 'email';
        $meta['recipient_contact'] = $toEmail;
        $meta['recipient_name'] = $toName;
        $meta['subject'] = $subject;
        $meta['message_body'] = substr(strip_tags($htmlBody), 0, 500);
        $meta['provider_response'] = $smtpLog;
        $meta['error_details'] = $error;
        logNotificationAttempt($conn, $meta);

        return $sent;
    }
}

/**
 * Triggers Admission Confirmation for Student and Parent
 */
if (!function_exists('triggerAdmissionApprovalNotifications')) {
    function triggerAdmissionApprovalNotifications($conn, $student_id) {
        $student_id = (int)$student_id;
        if ($student_id <= 0) return false;

        $settings = getNotificationSettings($conn);
        if (isset($settings['notif_admission_enabled']) && (string)$settings['notif_admission_enabled'] === '0') {
            return false;
        }

        $s_stmt = $conn->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
        $s_stmt->bind_param("i", $student_id);
        $s_stmt->execute();
        $student = $s_stmt->get_result()->fetch_assoc();
        $s_stmt->close();
        if (!$student) return false;

        $hostelName = !empty($settings['site_name']) ? $settings['site_name'] : 'Dnyanashree Girls Hostel';
        $hostelPhone = !empty($settings['site_contact_phone']) ? $settings['site_contact_phone'] : '';
        $hostelAddress = !empty($settings['site_address']) ? $settings['site_address'] : '';

        // Dynamic placeholder data dictionary
        $dataDict = [
            'student_name' => $student['full_name'],
            'student_id' => $student['application_no'] ?: ('STU-' . str_pad($student['id'], 4, '0', STR_PAD_LEFT)),
            'admission_date' => formatUIDate($student['admission_date'] ?: date('Y-m-d')),
            'room_no' => $student['room_no'] ?: 'N/A',
            'bed_no' => $student['bed_no'] ?: 'N/A',
            'monthly_fee' => number_format((float)$student['monthly_fee'], 2),
            'hostel_name' => $hostelName,
            'hostel_phone' => $hostelPhone,
            'hostel_address' => $hostelAddress
        ];

        // 1. STUDENT NOTIFICATIONS
        $studentAllowed = !isset($settings['notif_student_enabled']) || (string)$settings['notif_student_enabled'] === '1';
        if ($studentAllowed) {
            $studentData = array_merge($dataDict, ['recipient_name' => $student['full_name']]);

            // Student SMS
            if (!empty($student['contact'])) {
                $smsTpl = getNotificationTemplate($conn, 'admission_sms');
                $smsBody = renderNotificationTemplate($smsTpl ? $smsTpl['body'] : 'Admission for {STUDENT_NAME} at {HOSTEL_NAME} is confirmed! Room: {ROOM_NO}, Bed: {BED_NO}.', $studentData);
                $err = null;
                sendEngineSMS($conn, $student['contact'], $smsBody, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'student',
                    'recipient_name' => $student['full_name'],
                    'notification_type' => 'admission_confirmation'
                ], $err);
            }

            // Student Email
            if (!empty($student['email'])) {
                $emailTpl = getNotificationTemplate($conn, 'admission_email');
                $emailSub = renderNotificationTemplate($emailTpl ? $emailTpl['subject'] : 'Admission Confirmation – {HOSTEL_NAME}', $studentData);
                $emailBody = renderNotificationTemplate($emailTpl ? $emailTpl['body'] : '<p>Dear {STUDENT_NAME}, your admission is approved.</p>', $studentData);
                $err = null;
                sendEngineEmail($conn, $student['email'], $student['full_name'], $emailSub, $emailBody, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'student',
                    'recipient_name' => $student['full_name'],
                    'notification_type' => 'admission_confirmation'
                ], $err);
            } else {
                logNotificationAttempt($conn, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'student',
                    'recipient_name' => $student['full_name'],
                    'recipient_contact' => 'N/A',
                    'channel' => 'email',
                    'notification_type' => 'admission_confirmation',
                    'status' => 'skipped',
                    'error_details' => 'Student email not provided.'
                ]);
            }
        }

        // 2. PARENT NOTIFICATIONS
        $parentAllowed = !isset($settings['notif_parent_enabled']) || (string)$settings['notif_parent_enabled'] === '1';
        if ($parentAllowed) {
            $parentName = !empty($student['father_name']) ? $student['father_name'] : (!empty($student['guardian_name']) ? $student['guardian_name'] : 'Parent');
            $parentContact = !empty($student['father_mobile']) ? $student['father_mobile'] : (!empty($student['guardian_contact']) ? $student['guardian_contact'] : '');
            $parentData = array_merge($dataDict, ['recipient_name' => $parentName]);

            // Parent SMS
            if (!empty($parentContact)) {
                $smsTpl = getNotificationTemplate($conn, 'admission_sms');
                $smsBody = renderNotificationTemplate($smsTpl ? $smsTpl['body'] : 'Admission for {STUDENT_NAME} at {HOSTEL_NAME} is confirmed! Room: {ROOM_NO}, Bed: {BED_NO}.', $parentData);
                $err = null;
                sendEngineSMS($conn, $parentContact, $smsBody, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'parent',
                    'recipient_name' => $parentName,
                    'notification_type' => 'admission_confirmation'
                ], $err);
            }

            // Check if parent email is available in admission_applications table
            $parentEmail = null;
            if (!empty($student['admission_application_id'])) {
                $app_q = $conn->query("SELECT parent_email FROM admission_applications WHERE id = " . intval($student['admission_application_id']));
                if ($app_q && $app_row = $app_q->fetch_assoc()) {
                    $parentEmail = $app_row['parent_email'];
                }
            }
            if (!empty($parentEmail)) {
                $emailTpl = getNotificationTemplate($conn, 'admission_email');
                $emailSub = renderNotificationTemplate($emailTpl ? $emailTpl['subject'] : 'Admission Confirmation – {HOSTEL_NAME}', $parentData);
                $emailBody = renderNotificationTemplate($emailTpl ? $emailTpl['body'] : '<p>Dear {RECIPIENT_NAME}, admission for {STUDENT_NAME} is approved.</p>', $parentData);
                $err = null;
                sendEngineEmail($conn, $parentEmail, $parentName, $emailSub, $emailBody, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'parent',
                    'recipient_name' => $parentName,
                    'notification_type' => 'admission_confirmation'
                ], $err);
            }
        }

        return true;
    }
}

/**
 * Triggers Payment Confirmation for Student and Parent upon Admin Approval
 */
if (!function_exists('triggerPaymentApprovalNotifications')) {
    function triggerPaymentApprovalNotifications($conn, $submission_id) {
        $submission_id = (int)$submission_id;
        if ($submission_id <= 0) return false;

        $settings = getNotificationSettings($conn);
        if (isset($settings['notif_payment_confirmed_enabled']) && (string)$settings['notif_payment_confirmed_enabled'] === '0') {
            return false;
        }

        $sub_q = $conn->query("SELECT * FROM fee_payment_submissions WHERE id = {$submission_id} LIMIT 1");
        $sub = $sub_q ? $sub_q->fetch_assoc() : null;
        if (!$sub || $sub['status'] !== 'approved') return false;

        $student_id = (int)$sub['student_id'];
        $stu_q = $conn->query("SELECT * FROM students WHERE id = {$student_id} LIMIT 1");
        $student = $stu_q ? $stu_q->fetch_assoc() : null;
        if (!$student) return false;

        // Fetch Month Names covered
        $month_ids = json_decode($sub['billing_months_json'], true) ?: [];
        $monthLabels = [];
        if (!empty($month_ids)) {
            $m_str = implode(',', array_map('intval', $month_ids));
            $mq = $conn->query("SELECT cycle_start_date FROM student_fee_schedules WHERE id IN ({$m_str}) ORDER BY cycle_start_date ASC");
            if ($mq) {
                while ($mr = $mq->fetch_assoc()) {
                    $monthLabels[] = date('F Y', strtotime($mr['cycle_start_date']));
                }
            }
        }
        $billingMonthsStr = !empty($monthLabels) ? implode(', ', $monthLabels) : 'Current Fee Cycle';

        // Fetch remaining balance for this student across unpaid schedules
        $bal_q = $conn->query("SELECT SUM(fee_amount - paid_amount) AS total_unpaid FROM student_fee_schedules WHERE student_id = {$student_id} AND status != 'paid'");
        $rem_balance = ($bal_q && $br = $bal_q->fetch_assoc()) ? floatval($br['total_unpaid']) : 0.00;

        $receiptNo = 'SUB-' . str_pad($submission_id, 5, '0', STR_PAD_LEFT);
        if (!empty($sub['transaction_reference'])) {
            $receiptNo .= ' (' . $sub['transaction_reference'] . ')';
        }

        $hostelName = !empty($settings['site_name']) ? $settings['site_name'] : 'Dnyanashree Girls Hostel';
        $hostelPhone = !empty($settings['site_contact_phone']) ? $settings['site_contact_phone'] : '';

        $dataDict = [
            'student_name' => $student['full_name'],
            'amount_paid' => number_format((float)$sub['amount_submitted'], 2),
            'billing_months' => $billingMonthsStr,
            'payment_date' => formatUIDate($sub['payment_date']),
            'payment_mode' => $sub['payment_mode'] ?: 'Other',
            'receipt_no' => $receiptNo,
            'remaining_balance' => number_format($rem_balance, 2),
            'hostel_name' => $hostelName,
            'hostel_phone' => $hostelPhone
        ];

        // 1. STUDENT NOTIFICATIONS
        $studentAllowed = !isset($settings['notif_student_enabled']) || (string)$settings['notif_student_enabled'] === '1';
        if ($studentAllowed) {
            $studentData = array_merge($dataDict, ['recipient_name' => $student['full_name']]);

            // SMS
            if (!empty($student['contact'])) {
                $smsTpl = getNotificationTemplate($conn, 'payment_confirmation_sms');
                $smsBody = renderNotificationTemplate($smsTpl ? $smsTpl['body'] : 'Payment of Rs.{AMOUNT_PAID} received for {STUDENT_NAME}. Ref: {RECEIPT_NO}. - {HOSTEL_NAME}', $studentData);
                $err = null;
                sendEngineSMS($conn, $student['contact'], $smsBody, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'student',
                    'recipient_name' => $student['full_name'],
                    'notification_type' => 'payment_confirmation',
                    'billing_cycle' => $billingMonthsStr
                ], $err);
            }

            // Email
            if (!empty($student['email'])) {
                $emailTpl = getNotificationTemplate($conn, 'payment_confirmation_email');
                $emailSub = renderNotificationTemplate($emailTpl ? $emailTpl['subject'] : 'Payment Receipt & Confirmation – {HOSTEL_NAME}', $studentData);
                $emailBody = renderNotificationTemplate($emailTpl ? $emailTpl['body'] : '<p>Payment of Rs.{AMOUNT_PAID} received.</p>', $studentData);
                $err = null;
                sendEngineEmail($conn, $student['email'], $student['full_name'], $emailSub, $emailBody, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'student',
                    'recipient_name' => $student['full_name'],
                    'notification_type' => 'payment_confirmation',
                    'billing_cycle' => $billingMonthsStr
                ], $err);
            }
        }

        // 2. PARENT NOTIFICATIONS
        $parentAllowed = !isset($settings['notif_parent_enabled']) || (string)$settings['notif_parent_enabled'] === '1';
        if ($parentAllowed) {
            $parentName = !empty($student['father_name']) ? $student['father_name'] : (!empty($student['guardian_name']) ? $student['guardian_name'] : 'Parent');
            $parentContact = !empty($student['father_mobile']) ? $student['father_mobile'] : (!empty($student['guardian_contact']) ? $student['guardian_contact'] : '');
            $parentData = array_merge($dataDict, ['recipient_name' => $parentName]);

            // SMS
            if (!empty($parentContact)) {
                $smsTpl = getNotificationTemplate($conn, 'payment_confirmation_sms');
                $smsBody = renderNotificationTemplate($smsTpl ? $smsTpl['body'] : 'Payment of Rs.{AMOUNT_PAID} received for {STUDENT_NAME}. Ref: {RECEIPT_NO}. - {HOSTEL_NAME}', $parentData);
                $err = null;
                sendEngineSMS($conn, $parentContact, $smsBody, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'parent',
                    'recipient_name' => $parentName,
                    'notification_type' => 'payment_confirmation',
                    'billing_cycle' => $billingMonthsStr
                ], $err);
            }

            // Email if parent email available
            $parentEmail = null;
            if (!empty($student['admission_application_id'])) {
                $app_q = $conn->query("SELECT parent_email FROM admission_applications WHERE id = " . intval($student['admission_application_id']));
                if ($app_q && $app_row = $app_q->fetch_assoc()) {
                    $parentEmail = $app_row['parent_email'];
                }
            }
            if (!empty($parentEmail)) {
                $emailTpl = getNotificationTemplate($conn, 'payment_confirmation_email');
                $emailSub = renderNotificationTemplate($emailTpl ? $emailTpl['subject'] : 'Payment Receipt & Confirmation – {HOSTEL_NAME}', $parentData);
                $emailBody = renderNotificationTemplate($emailTpl ? $emailTpl['body'] : '<p>Payment received for {STUDENT_NAME}.</p>', $parentData);
                $err = null;
                sendEngineEmail($conn, $parentEmail, $parentName, $emailSub, $emailBody, [
                    'student_id' => $student_id,
                    'student_name' => $student['full_name'],
                    'recipient_type' => 'parent',
                    'recipient_name' => $parentName,
                    'notification_type' => 'payment_confirmation',
                    'billing_cycle' => $billingMonthsStr
                ], $err);
            }
        }

        return true;
    }
}

/**
 * Triggers Automated 7-Day Fee Reminders
 * Checks student's real billing schedule due date: due_date = DATE_ADD(CURDATE(), INTERVAL 7 DAY)
 * Strictly prevents duplicates for same schedule & recipient.
 */
if (!function_exists('trigger7DayFeeReminders')) {
    function trigger7DayFeeReminders($conn) {
        $settings = getNotificationSettings($conn);
        if (isset($settings['notif_fee_reminder_7d_enabled']) && (string)$settings['notif_fee_reminder_7d_enabled'] === '0') {
            return ['count' => 0, 'message' => '7-day fee reminder switch is disabled.'];
        }

        $hostelName = !empty($settings['site_name']) ? $settings['site_name'] : 'Dnyanashree Girls Hostel';
        $hostelPhone = !empty($settings['site_contact_phone']) ? $settings['site_contact_phone'] : '';

        // Query active schedules due in exactly 7 days with status != 'paid'
        $sql = "
            SELECT 
                sch.id AS schedule_id,
                sch.student_id,
                sch.month_number,
                sch.cycle_label,
                sch.cycle_start_date,
                sch.cycle_end_date,
                sch.due_date,
                sch.fee_amount,
                sch.paid_amount,
                (sch.fee_amount - sch.paid_amount) AS pending_amount,
                s.full_name,
                s.contact AS student_phone,
                s.email AS student_email,
                s.father_name,
                s.father_mobile,
                s.guardian_name,
                s.guardian_contact,
                s.admission_application_id
            FROM student_fee_schedules sch
            JOIN students s ON s.id = sch.student_id
            WHERE sch.due_date = DATE_ADD(CURDATE(), INTERVAL 7 DAY)
              AND sch.status != 'paid'
              AND (sch.fee_amount - sch.paid_amount) > 0
            ORDER BY sch.id ASC
        ";

        $res = $conn->query($sql);
        $processedCount = 0;

        if ($res && $res->num_rows > 0) {
            $studentAllowed = !isset($settings['notif_student_enabled']) || (string)$settings['notif_student_enabled'] === '1';
            $parentAllowed = !isset($settings['notif_parent_enabled']) || (string)$settings['notif_parent_enabled'] === '1';

            while ($r = $res->fetch_assoc()) {
                $scheduleId = (int)$r['schedule_id'];
                $studentId = (int)$r['student_id'];
                $dueFmt = formatUIDate($r['due_date']);
                $dueAmt = number_format(floatval($r['pending_amount']), 2);
                $monthNameYear = date('F Y', strtotime($r['cycle_start_date']));
                $billingStr = "{$monthNameYear} (" . formatUIDate($r['cycle_start_date']) . " - " . formatUIDate($r['cycle_end_date']) . ")";

                $dataDict = [
                    'student_name' => $r['full_name'],
                    'billing_months' => $billingStr,
                    'due_date' => $dueFmt,
                    'due_amount' => $dueAmt,
                    'hostel_name' => $hostelName,
                    'hostel_phone' => $hostelPhone
                ];

                // 1. STUDENT REMINDER
                if ($studentAllowed) {
                    $studentData = array_merge($dataDict, ['recipient_name' => $r['full_name']]);

                    // Check duplicate SMS
                    $chkSms = $conn->prepare("SELECT id FROM notification_logs WHERE student_id = ? AND channel = 'sms' AND notification_type = 'fee_reminder_7d' AND billing_cycle = ? AND recipient_type = 'student' AND status = 'sent' LIMIT 1");
                    $chkSms->bind_param("is", $studentId, $billingStr);
                    $chkSms->execute();
                    $alreadySms = $chkSms->get_result()->num_rows > 0;
                    $chkSms->close();

                    if (!$alreadySms && !empty($r['student_phone'])) {
                        $tpl = getNotificationTemplate($conn, 'fee_reminder_sms');
                        $msg = renderNotificationTemplate($tpl ? $tpl['body'] : 'Fee of Rs.{DUE_AMOUNT} for {STUDENT_NAME} is due on {DUE_DATE}.', $studentData);
                        $err = null;
                        sendEngineSMS($conn, $r['student_phone'], $msg, [
                            'student_id' => $studentId,
                            'student_name' => $r['full_name'],
                            'recipient_type' => 'student',
                            'recipient_name' => $r['full_name'],
                            'notification_type' => 'fee_reminder_7d',
                            'billing_cycle' => $billingStr
                        ], $err);
                    }

                    // Check duplicate Email
                    $chkEmail = $conn->prepare("SELECT id FROM notification_logs WHERE student_id = ? AND channel = 'email' AND notification_type = 'fee_reminder_7d' AND billing_cycle = ? AND recipient_type = 'student' AND status = 'sent' LIMIT 1");
                    $chkEmail->bind_param("is", $studentId, $billingStr);
                    $chkEmail->execute();
                    $alreadyEmail = $chkEmail->get_result()->num_rows > 0;
                    $chkEmail->close();

                    if (!$alreadyEmail && !empty($r['student_email'])) {
                        $tpl = getNotificationTemplate($conn, 'fee_reminder_email');
                        $sub = renderNotificationTemplate($tpl ? $tpl['subject'] : 'Hostel Fee Due in 7 Days – {HOSTEL_NAME}', $studentData);
                        $body = renderNotificationTemplate($tpl ? $tpl['body'] : '<p>Fee due in 7 days: Rs.{DUE_AMOUNT}.</p>', $studentData);
                        $err = null;
                        sendEngineEmail($conn, $r['student_email'], $r['full_name'], $sub, $body, [
                            'student_id' => $studentId,
                            'student_name' => $r['full_name'],
                            'recipient_type' => 'student',
                            'recipient_name' => $r['full_name'],
                            'notification_type' => 'fee_reminder_7d',
                            'billing_cycle' => $billingStr
                        ], $err);
                    }
                }

                // 2. PARENT REMINDER
                if ($parentAllowed) {
                    $parentName = !empty($r['father_name']) ? $r['father_name'] : (!empty($r['guardian_name']) ? $r['guardian_name'] : 'Parent');
                    $parentContact = !empty($r['father_mobile']) ? $r['father_mobile'] : (!empty($r['guardian_contact']) ? $r['guardian_contact'] : '');
                    $parentData = array_merge($dataDict, ['recipient_name' => $parentName]);

                    // Check duplicate parent SMS
                    $chkPSms = $conn->prepare("SELECT id FROM notification_logs WHERE student_id = ? AND channel = 'sms' AND notification_type = 'fee_reminder_7d' AND recipient_type = 'parent' AND billing_cycle = ? AND status = 'sent' LIMIT 1");
                    $chkPSms->bind_param("is", $studentId, $billingStr);
                    $chkPSms->execute();
                    $alreadyPSms = $chkPSms->get_result()->num_rows > 0;
                    $chkPSms->close();

                    if (!$alreadyPSms && !empty($parentContact)) {
                        $tpl = getNotificationTemplate($conn, 'fee_reminder_sms');
                        $msg = renderNotificationTemplate($tpl ? $tpl['body'] : 'Fee of Rs.{DUE_AMOUNT} for {STUDENT_NAME} is due on {DUE_DATE}.', $parentData);
                        $err = null;
                        sendEngineSMS($conn, $parentContact, $msg, [
                            'student_id' => $studentId,
                            'student_name' => $r['full_name'],
                            'recipient_type' => 'parent',
                            'recipient_name' => $parentName,
                            'notification_type' => 'fee_reminder_7d',
                            'billing_cycle' => $billingStr
                        ], $err);
                    }

                    // Parent Email if available
                    $parentEmail = null;
                    if (!empty($r['admission_application_id'])) {
                        $app_q = $conn->query("SELECT parent_email FROM admission_applications WHERE id = " . intval($r['admission_application_id']));
                        if ($app_q && $app_row = $app_q->fetch_assoc()) {
                            $parentEmail = $app_row['parent_email'];
                        }
                    }

                    if (!empty($parentEmail)) {
                        $chkPEmail = $conn->prepare("SELECT id FROM notification_logs WHERE student_id = ? AND channel = 'email' AND notification_type = 'fee_reminder_7d' AND recipient_type = 'parent' AND billing_cycle = ? AND status = 'sent' LIMIT 1");
                        $chkPEmail->bind_param("is", $studentId, $billingStr);
                        $chkPEmail->execute();
                        $alreadyPEmail = $chkPEmail->get_result()->num_rows > 0;
                        $chkPEmail->close();

                        if (!$alreadyPEmail) {
                            $tpl = getNotificationTemplate($conn, 'fee_reminder_email');
                            $sub = renderNotificationTemplate($tpl ? $tpl['subject'] : 'Hostel Fee Due in 7 Days – {HOSTEL_NAME}', $parentData);
                            $body = renderNotificationTemplate($tpl ? $tpl['body'] : '<p>Fee due in 7 days: Rs.{DUE_AMOUNT}.</p>', $parentData);
                            $err = null;
                            sendEngineEmail($conn, $parentEmail, $parentName, $sub, $body, [
                                'student_id' => $studentId,
                                'student_name' => $r['full_name'],
                                'recipient_type' => 'parent',
                                'recipient_name' => $parentName,
                                'notification_type' => 'fee_reminder_7d',
                                'billing_cycle' => $billingStr
                            ], $err);
                        }
                    }
                }

                $processedCount++;
            }
        }

        return ['count' => $processedCount, 'message' => "Successfully processed {$processedCount} fee schedules due in 7 days."];
    }
}
