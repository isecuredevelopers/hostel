<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

// -----------------------
// Admin-only access check
// -----------------------
$role = '';
if (isset($_SESSION['user_role'])) {
    $role = strtolower($_SESSION['user_role']);
} elseif (isset($_SESSION['ADMIN_ROLE'])) {
    $role = strtolower($_SESSION['ADMIN_ROLE']);
}
$allowed_roles = ['admin', 'superadmin', 'warden'];

if ((!isset($_SESSION['user_id']) && !isset($_SESSION['ADMIN_ID'])) || !in_array($role, $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$current_admin_id = intval($_SESSION['ADMIN_ID'] ?? $_SESSION['user_id'] ?? 1);
$current_admin_name = $_SESSION['ADMIN_NAME'] ?? 'Administrator';

// ----------------------------------------------------
// AJAX Action: Resend Admission Confirmation Email
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'resend_email') {
    header('Content-Type: application/json');
    $student_id = intval($_POST['student_id'] ?? 0);
    $error = null;
    if ($student_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student ID.']);
        exit();
    }
    $success = resendAdmissionNotification($conn, $student_id, $error);
    echo json_encode([
        'success' => $success,
        'message' => $success ? 'Confirmation email sent successfully!' : ('Email failed: ' . ($error ?: 'Unknown error'))
    ]);
    exit();
}

// ----------------------------------------------------
// Fetch Rooms and Available Beds for Dynamic Selection
// ----------------------------------------------------
$rooms_res = $conn->query("SELECT id, room_no, name, type, capacity, floor, status, monthly_fee FROM rooms ORDER BY floor, room_no");
$rooms_list = [];
$availableBedsMapping = [];
$roomBedStatusMapping = [];

if ($rooms_res) {
    while ($r = $rooms_res->fetch_assoc()) {
        $rooms_list[] = $r;
        $rid = (int)$r['id'];

        $b_status = getRoomBedAvailabilityStatus($conn, $rid, (int)$r['capacity']);
        $availableBedsMapping[$rid] = $b_status['available_beds'];
        $roomBedStatusMapping[$rid] = $b_status['beds'];
    }
}

// ----------------------------------------------------
// Handle Form Submission Token (Idempotency)
// ----------------------------------------------------
if (!isset($_SESSION['admission_form_token'])) {
    $_SESSION['admission_form_token'] = bin2hex(random_bytes(16));
}

$student_saved = false;
$saved_student_id = 0;
$student_data = [];
$fee_data = [];
$email_result = ['sent' => false, 'error' => ''];
$form_error = '';

// Check if viewing previously admitted student via query string
if (isset($_GET['success_id'])) {
    $success_id = intval($_GET['success_id']);
    if ($success_id > 0) {
        $check_stu = $conn->query("SELECT * FROM students WHERE id = {$success_id} LIMIT 1");
        if ($check_stu && $check_stu->num_rows > 0) {
            $student_saved = true;
            $saved_student_id = $success_id;
            $student_data = $check_stu->fetch_assoc();
            $check_f = $conn->query("SELECT * FROM fees WHERE student_id = {$success_id} ORDER BY id DESC LIMIT 1");
            if ($check_f && $check_f->num_rows > 0) {
                $fee_data = $check_f->fetch_assoc();
            }
            $email_result['sent'] = (bool)($student_data['email_sent'] ?? 0);
            $email_result['error'] = $student_data['email_error'] ?? '';
        }
    }
}

// ----------------------------------------------------
// Process Admission Form Submission
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    $submitted_token = $_POST['form_token'] ?? '';
    $session_token = $_SESSION['admission_form_token'] ?? '';

    // Prevent duplicate submission on page refresh
    if (!empty($submitted_token) && $submitted_token !== $session_token) {
        if (isset($_SESSION['last_admitted_student_id']) && $_SESSION['last_admitted_student_id'] > 0) {
            header("Location: addmition-form.php?success_id=" . $_SESSION['last_admitted_student_id']);
            exit();
        }
    }

    // Define upload directories
    $uploads_base_dir = __DIR__ . '/uploads';
    $photo_dir = $uploads_base_dir . '/photos';
    $signature_dir = $uploads_base_dir . '/signatures';
    $guardian_dir = $uploads_base_dir . '/guardian';
    $father_dir = $uploads_base_dir . '/father';
    $aadhar_dir = $uploads_base_dir . '/aadhar';

    $photo_url_dir = 'uploads/photos';
    $signature_url_dir = 'uploads/signatures';
    $guardian_url_dir = 'uploads/guardian';
    $father_url_dir = 'uploads/father';
    $aadhar_url_dir = 'uploads/aadhar';

    $dirs = [$photo_dir, $signature_dir, $guardian_dir, $father_dir, $aadhar_dir];
    foreach ($dirs as $d) {
        if (!file_exists($d)) {
            @mkdir($d, 0777, true);
        }
    }

    function handle_upload($fileIndex, $targetDirServer, $targetDirUrl) {
        if (!isset($_FILES[$fileIndex]) || $_FILES[$fileIndex]['error'] !== UPLOAD_ERR_OK) {
            return '';
        }
        $allowed = ['jpg','jpeg','png','gif'];
        $ext = strtolower(pathinfo($_FILES[$fileIndex]['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            return '';
        }
        $filename = time() . '_' . preg_replace('/[^A-Za-z0-9\-\_\.]/', '_', basename($_FILES[$fileIndex]['name']));
        $serverPath = rtrim($targetDirServer, '/') . '/' . $filename;
        if (!move_uploaded_file($_FILES[$fileIndex]['tmp_name'], $serverPath)) {
            return '';
        }
        return rtrim($targetDirUrl, '/') . '/' . $filename;
    }

    $photo_path = handle_upload('photo', $photo_dir, $photo_url_dir);
    $signature_path = handle_upload('signature', $signature_dir, $signature_url_dir);
    $guardian_photo_path = handle_upload('guardian_photo', $guardian_dir, $guardian_url_dir);
    $father_photo_path = handle_upload('father_photo', $father_dir, $father_url_dir);
    $aadhar_front_path = handle_upload('aadhar_front', $aadhar_dir, $aadhar_url_dir);
    $aadhar_back_path = handle_upload('aadhar_back', $aadhar_dir, $aadhar_url_dir);

    $full_name = trim($_POST['full_name'] ?? '');
    $admission_date = trim($_POST['admission_date'] ?? date('Y-m-d'));
    $room_id = intval($_POST['room_id'] ?? 0);
    $bed_no = intval($_POST['bed_no'] ?? 0);
    $agreed_fee = floatval($_POST['monthly_fee'] ?? 0);
    $initial_paid = floatval($_POST['initial_paid_amount'] ?? 0);
    $payment_method = trim($_POST['payment_method'] ?? 'Cash');
    $transaction_reference = trim($_POST['transaction_reference'] ?? '');
    $is_prorated = isset($_POST['prorated_first_month']) && $_POST['prorated_first_month'] === '1';

    if (empty($full_name)) {
        $form_error = "Full Name is required.";
    } elseif ($room_id <= 0 || $bed_no <= 0) {
        $form_error = "Please select a valid Room and Bed Number.";
    } elseif ($agreed_fee < 0) {
        $form_error = "Agreed Monthly Fee cannot be negative.";
    } else {
        // Verify room details
        $rstmt = $conn->prepare("SELECT room_no, name, capacity, monthly_fee FROM rooms WHERE id = ? LIMIT 1");
        $rstmt->bind_param("i", $room_id);
        $rstmt->execute();
        $rres = $rstmt->get_result()->fetch_assoc();
        $rstmt->close();

        if (!$rres) {
            $form_error = "Selected room not found.";
        } else {
            $room_no = $rres['room_no'];
            $room_name = $rres['name'];
            $capacity = (int)$rres['capacity'];
            $std_room_fee = floatval($rres['monthly_fee']);

            if ($agreed_fee <= 0) {
                $bq = $conn->prepare("SELECT custom_monthly_fee FROM room_beds WHERE room_id = ? AND bed_no = ? LIMIT 1");
                if ($bq) {
                    $bq->bind_param("ii", $room_id, $bed_no);
                    $bq->execute();
                    $bq->bind_result($c_fee);
                    if ($bq->fetch() && $c_fee !== null && (float)$c_fee > 0) {
                        $agreed_fee = (float)$c_fee;
                    } else {
                        $agreed_fee = $std_room_fee;
                    }
                    $bq->close();
                } else {
                    $agreed_fee = $std_room_fee;
                }
            }

            // Verify bed is not already taken
            $bstmt = $conn->prepare("SELECT id FROM room_allotments WHERE room_id = ? AND bed_no = ? AND status='allocated' LIMIT 1");
            $bstmt->bind_param("ii", $room_id, $bed_no);
            $bstmt->execute();
            $bstmt->store_result();
            if ($bstmt->num_rows > 0) {
                $form_error = "Bed No {$bed_no} in Room {$room_no} is already allocated. Please choose another bed.";
                $bstmt->close();
            } else {
                $bstmt->close();

                // Check if bed is reserved by a pending admission application
                $rchk = $conn->prepare("SELECT id, application_no FROM admission_applications WHERE allocated_room_id = ? AND allocated_bed_no = ? AND status = 'pending' LIMIT 1");
                $is_reserved = false;
                if ($rchk) {
                    $rchk->bind_param("ii", $room_id, $bed_no);
                    $rchk->execute();
                    $rchk->store_result();
                    if ($rchk->num_rows > 0) {
                        $is_reserved = true;
                        $form_error = "Bed No {$bed_no} in Room {$room_no} is currently reserved by a pending admission application! Please choose another bed.";
                    }
                    $rchk->close();
                }

                if (!$is_reserved) {

                // Compute application number
                $date_str = date('Ymd');
                $app_like = 'D-' . $date_str . '-%';
                $application_no = 'D-' . $date_str . '-0001';
                $stmt_app = $conn->prepare("SELECT MAX(RIGHT(application_no,4)) AS max_serial FROM students WHERE application_no LIKE ?");
                if ($stmt_app) {
                    $stmt_app->bind_param('s', $app_like);
                    $stmt_app->execute();
                    $res_app = $stmt_app->get_result();
                    if ($res_app && $row_app = $res_app->fetch_assoc()) {
                        $max_serial = $row_app['max_serial'];
                        if (!empty($max_serial) && is_numeric($max_serial)) {
                            $next = intval($max_serial) + 1;
                            $application_no = sprintf('D-%s-%04d', $date_str, $next);
                        }
                    }
                    $stmt_app->close();
                }

                $admission_date = parseUIDateToDB($_POST['admission_date'] ?? date('Y-m-d'));
                if (!$admission_date) $admission_date = date('Y-m-d');

                // Custom/Manual Fee Cycle dates if provided
                $custom_cycle_start = !empty($_POST['custom_cycle_start']) ? parseUIDateToDB($_POST['custom_cycle_start']) : null;
                $custom_cycle_end = !empty($_POST['custom_cycle_end']) ? parseUIDateToDB($_POST['custom_cycle_end']) : null;
                $custom_next_due = !empty($_POST['custom_next_due']) ? parseUIDateToDB($_POST['custom_next_due']) : null;

                // Calculate billing anchor day and cycle (manual overrides take priority)
                $anchor_day = $custom_cycle_start ? (int)date('j', strtotime($custom_cycle_start)) : (int)date('j', strtotime($admission_date));
                $cycle = calculateBillingCycleDates($custom_cycle_start ?: $admission_date, 1, $anchor_day);
                if ($custom_cycle_start) $cycle['cycle_start_date'] = $custom_cycle_start;
                if ($custom_cycle_end) $cycle['cycle_end_date'] = $custom_cycle_end;
                if ($custom_next_due) $cycle['next_due_date'] = $custom_next_due;

                // Calculate first-month fee amount
                $first_month_amount = $is_prorated ? calculateProratedFee($agreed_fee, $admission_date) : $agreed_fee;
                $total_year_fee = $agreed_fee * 12.0;
                $yearly_due = max(0.0, $total_year_fee - $initial_paid);

                $payment_status = 'pending';
                if ($initial_paid >= $first_month_amount && $first_month_amount > 0) {
                    $payment_status = 'paid';
                } elseif ($initial_paid > 0) {
                    $payment_status = 'partial';
                }

                // Prepare form data for students table
                $form_fields = [
                    'full_name', 'dob', 'gender', 'religion', 'cast', 'contact', 'email', 'facebook', 'instagram', 'address',
                    'guardian_name', 'guardian_contact', 'admission_date', 'blood_group', 'height', 'weight', 'reference',
                    'college', 'field', 'years', 'father_name', 'father_occupation', 'father_mobile',
                    'mother_name', 'mother_occupation', 'mother_mobile', 'emergency_mobile',
                    'visitor1_name', 'visitor1_relation', 'visitor1_address',
                    'visitor2_name', 'visitor2_relation', 'visitor2_address',
                    'visitor3_name', 'visitor3_relation', 'visitor3_address',
                    'aadhar', 'emergency1', 'emergency2', 'society1', 'society2'
                ];

                $data_for_db = [];
                foreach ($form_fields as $f) {
                    $data_for_db[$f] = isset($_POST[$f]) ? trim($_POST[$f]) : '';
                }

                $data_for_db['admission_date'] = $admission_date;
                if (!empty($data_for_db['dob'])) {
                    $data_for_db['dob'] = parseUIDateToDB($data_for_db['dob']);
                }

                $data_for_db['photo'] = $photo_path;
                $data_for_db['signature'] = $signature_path;
                $data_for_db['guardian_photo'] = $guardian_photo_path;
                $data_for_db['father_photo'] = $father_photo_path;
                $data_for_db['aadhar_front'] = $aadhar_front_path;
                $data_for_db['aadhar_back'] = $aadhar_back_path;
                $data_for_db['admission_pdf'] = '';
                $data_for_db['email_sent'] = 0;
                $data_for_db['email_error'] = empty($data_for_db['email']) ? 'Email Not Provided' : '';
                $data_for_db['whatsapp_sent'] = 0;
                $data_for_db['application_no'] = $application_no;
                $data_for_db['room_no'] = $room_no;
                $data_for_db['bed_no'] = (string)$bed_no;
                $data_for_db['monthly_fee'] = $agreed_fee;
                $data_for_db['billing_anchor_day'] = $anchor_day;

                // ----------------------------------------------------
                // DATABASE TRANSACTION: ATOMIC ADMISSION & FEE CREATION
                // ----------------------------------------------------
                $conn->begin_transaction();
                try {
                    // 1. Insert Student
                    $cols = array_keys($data_for_db);
                    $all_cols = array_merge(['user_id'], $cols);
                    $cols_str = '`' . implode('`, `', $all_cols) . '`';
                    $placeholders = implode(', ', array_fill(0, count($all_cols), '?'));
                    $sql_student = "INSERT INTO students ($cols_str) VALUES ($placeholders)";

                    $stmt_stu = $conn->prepare($sql_student);
                    if (!$stmt_stu) {
                        throw new Exception("Student SQL Prepare Error: " . $conn->error);
                    }

                    $bind_types = 'i';
                    $bind_values = [$current_admin_id];
                    foreach ($data_for_db as $k => $v) {
                        if (is_int($v)) {
                            $bind_types .= 'i';
                        } elseif (is_float($v)) {
                            $bind_types .= 'd';
                        } else {
                            $bind_types .= 's';
                        }
                        $bind_values[] = $v;
                    }

                    $refs = [];
                    $refs[] = &$bind_types;
                    foreach ($bind_values as $k => $v) {
                        $refs[] = &$bind_values[$k];
                    }
                    call_user_func_array([$stmt_stu, 'bind_param'], $refs);

                    if (!$stmt_stu->execute()) {
                        throw new Exception("Failed to insert student record: " . $stmt_stu->error);
                    }
                    $new_student_id = $conn->insert_id;
                    $stmt_stu->close();

                    // Check if selected bed is already occupied
                    $bed_chk = $conn->prepare("SELECT id FROM room_allotments WHERE room_id = ? AND bed_no = ? AND status = 'allocated' LIMIT 1");
                    $bed_chk->bind_param("ii", $room_id, $bed_no);
                    $bed_chk->execute();
                    $bed_chk->store_result();
                    if ($bed_chk->num_rows > 0) {
                        $bed_chk->close();
                        throw new Exception("Bed {$bed_no} in Room {$room_no} is already occupied! Please choose an available bed.");
                    }
                    $bed_chk->close();

                    // 2. Insert Room Allotment
                    $sql_allot = "INSERT INTO room_allotments (student_id, room_id, bed_no, monthly_fee, allot_date, status) VALUES (?, ?, ?, ?, ?, 'allocated')";
                    $stmt_allot = $conn->prepare($sql_allot);
                    if (!$stmt_allot) {
                        throw new Exception("Allotment SQL Prepare Error: " . $conn->error);
                    }
                    $allot_date_full = $admission_date . ' ' . date('H:i:s');
                    $stmt_allot->bind_param("iiids", $new_student_id, $room_id, $bed_no, $agreed_fee, $allot_date_full);
                    if (!$stmt_allot->execute()) {
                        throw new Exception("Failed to insert room allotment: " . $stmt_allot->error);
                    }
                    $stmt_allot->close();

                    // 3. Update Room Status if capacity reached
                    $cstmt = $conn->prepare("SELECT COUNT(*) AS total FROM room_allotments WHERE room_id = ? AND status='allocated'");
                    $cstmt->bind_param("i", $room_id);
                    $cstmt->execute();
                    $cstmt->bind_result($new_occupied);
                    $cstmt->fetch();
                    $cstmt->close();

                    if ($new_occupied >= $capacity) {
                        $ustmt = $conn->prepare("UPDATE rooms SET status='full' WHERE id = ?");
                        $ustmt->bind_param("i", $room_id);
                        $ustmt->execute();
                        $ustmt->close();
                    }

                    // 4. Generate Initial Fee Record
                    $fee_desc = "Hostel Admission & 1st Cycle Fee - Room {$room_no} ({$room_name}), Bed {$bed_no}";
                    if ($is_prorated) {
                        $fee_desc .= " [Prorated 1st Month]";
                    }

                    $sql_fee = "INSERT INTO fees 
                        (student_id, admin_id, admin_name, paid_amount, payment_method, transaction_reference, fee_amount_total, yearly_due, payment_status, reminder_sent_before, reminder_sent_due, reminder_sent_overdue, total_fee, fee_plan, fee_type, monthly_rate, admission_date, cycle_start_date, cycle_end_date, due_date, description, created_at, updated_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, ?, 'Monthly', 'Hostel', ?, ?, ?, ?, ?, ?, NOW(), NOW())";
                    
                    $stmt_fee = $conn->prepare($sql_fee);
                    if (!$stmt_fee) {
                        throw new Exception("Fee SQL Prepare Error: " . $conn->error);
                    }

                    $first_due = $cycle['first_due_date'];
                    $stmt_fee->bind_param(
                        "iisdssddsddsssss",
                        $new_student_id, $current_admin_id, $current_admin_name,
                        $initial_paid, $payment_method, $transaction_reference,
                        $first_month_amount, $yearly_due, $payment_status,
                        $total_year_fee, $agreed_fee,
                        $admission_date, $cycle['cycle_start_date'], $cycle['cycle_end_date'], $first_due,
                        $fee_desc
                    );

                    if (!$stmt_fee->execute()) {
                        throw new Exception("Failed to generate initial fee record: " . $stmt_fee->error);
                    }
                    $new_fee_id = $conn->insert_id;
                    $stmt_fee->close();

                    // 5. Generate 12-Month Individual Fee Schedule
                    generateStudent12MonthSchedule($conn, $new_student_id, $admission_date, $agreed_fee, $anchorDay, $initial_paid);

                    // All steps succeeded -> Commit Transaction!
                    $conn->commit();

                    // Invalidate token to prevent duplicate on refresh
                    $_SESSION['admission_form_token'] = bin2hex(random_bytes(16));
                    $_SESSION['last_admitted_student_id'] = $new_student_id;

                    $student_saved = true;
                    $saved_student_id = $new_student_id;
                    $student_data = $data_for_db;
                    $student_data['id'] = $new_student_id;
                    $fee_data = [
                        'id' => $new_fee_id,
                        'paid_amount' => $initial_paid,
                        'fee_amount_total' => $first_month_amount,
                        'yearly_due' => $yearly_due,
                        'payment_status' => $payment_status,
                        'cycle_start_date' => $cycle['cycle_start_date'],
                        'cycle_end_date' => $cycle['cycle_end_date'],
                        'due_date' => $cycle['next_due_date']
                    ];

                    // ----------------------------------------------------
                    // 5. Automatic Email Notification Delivery (Optional)
                    // ----------------------------------------------------
                    $email_err = null;
                    $email_sent = false;
                    if (!empty($data_for_db['email'])) {
                        $email_sent = sendAdmissionConfirmationEmail($conn, $new_student_id, $email_err);
                    } else {
                        $email_err = 'Email Not Provided';
                    }
                    $email_result = [
                        'sent' => $email_sent,
                        'error' => $email_err ?: ''
                    ];

                } catch (Throwable $e) {
                    $conn->rollback();
                    $form_error = "Transaction failed: " . $e->getMessage();
                }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admission Form | Dnyanashree Girls Hostel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root{
            --max-content-width:1120px;
            --gap:16px;
            --accent: #0d6efd;
            --accent-2: #3a8dde;
        }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #f0f4f8;
            margin: 0;
            padding: 0;
            color: #333;
        }
        .main-content {
            max-width: var(--max-content-width);
            margin: 20px auto 40px;
            padding: 0 16px;
        }
        .card-custom {
            border-radius: 1rem;
            box-shadow: 0 4px 25px rgba(0,0,0,0.08);
            padding: 24px;
            margin-bottom: 30px;
            background: #fff;
            border: none;
        }
        .card-header-banner {
            background: linear-gradient(90deg, #ff9800 0%, #ff5722 100%);
            color: #fff;
            font-weight: 700;
            padding: 20px 28px;
            border-radius: 1.2rem 1.2rem 0 0;
            text-align: center;
            box-shadow: 0 6px 30px rgba(255,152,0,0.18);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 20px;
            min-height: 90px;
        }
        .card-header-banner img {
            height: 70px;
            border-radius: 1rem;
            background: #fff;
            padding: 6px;
            border: 3px solid #ff9800;
        }
        .form-section {
            margin-bottom: 24px;
            background: #ffffff;
            border: 1px solid #eef2f6;
            border-radius: 0.75rem;
            padding: 18px 20px;
        }
        .form-section h5 {
            background: #f8fafc;
            padding: 10px 14px;
            border-radius: 0.5rem;
            margin: -6px -8px 16px;
            color: #1e293b;
            font-size: 1.05rem;
            font-weight: 700;
            border-left: 4px solid var(--accent);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .form-group {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: var(--gap);
            margin-bottom: 15px;
            align-items: start;
        }
        .form-group label {
            display: flex;
            flex-direction: column;
            font-weight: 500;
            color: #475569;
            font-size: 0.92rem;
        }
        .form-control, .form-select, textarea {
            border-radius: 0.5rem;
            padding: 9px 12px;
            width: 100%;
            border: 1px solid #cbd5e1;
            margin-top: 6px;
            font-size: 0.95rem;
            transition: all 0.2s ease;
        }
        .form-control:focus, .form-select:focus, textarea:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59,130,246,0.15);
            outline: none;
        }
        .live-preview-box {
            background: linear-gradient(135deg, #eff6ff 0%, #f0fdf4 100%);
            border: 2px solid #bfdbfe;
            border-radius: 1rem;
            padding: 20px;
            margin-top: 20px;
        }
        .preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            margin-top: 14px;
        }
        .preview-item {
            background: #ffffff;
            border: 1px solid #dbeafe;
            border-radius: 8px;
            padding: 10px 14px;
        }
        .preview-item-label {
            font-size: 0.78rem;
            color: #64748b;
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.5px;
        }
        .preview-item-val {
            font-size: 1.05rem;
            font-weight: 700;
            color: #0f172a;
            margin-top: 2px;
        }
        .table-custom {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }
        .table-custom th, .table-custom td {
            border: 1px solid #e2e8f0;
            padding: 8px 10px;
        }
        .table-custom th { background: #f8fafc; font-weight: 600; color: #334155; }
        .photo-preview, .signature-preview {
            max-width: 130px;
            height: auto;
            border: 1px solid #cbd5e1;
            object-fit: cover;
            margin-top: 8px;
            display: none;
            border-radius: 0.5rem;
        }
        .btn-submit-admission {
            padding: 13px 36px;
            background: linear-gradient(90deg, #0d6efd 0%, #2563eb 100%);
            color: #fff;
            border: none;
            border-radius: 0.6rem;
            font-size: 1.1rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(13,110,253,0.25);
            transition: all 0.2s ease;
        }
        .btn-submit-admission:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(13,110,253,0.35);
        }

        /* Printable stylesheet */
        .printable { display:none; padding:0; background:#fff; color:#000; font-family:'Times New Roman', Times, serif; }
        .print-box { border:2px solid #222!important; padding:16px!important; background:#fff!important; }
        .print-table { width:100%; border-collapse:collapse; margin-bottom:12px; }
        .print-table th, .print-table td { border:1px solid #222; padding:8px; font-size:13px; }
        .print-table th { background:#f2f2f2; font-weight:700; width:28%; }
        .print-section-title { background:#e9ecef; font-weight:700; font-size:1.05em; padding:6px 10px; border-bottom:1px solid #222; margin-top:14px; margin-bottom:4px; }
        
        @media print {
            body > *:not(.printable) { display:none !important; }
            .printable { display:block !important; width:100%; margin:0; padding:0; }
            .no-print { display:none !important; }
        }
    </style>
</head>
<body>
<?php include 'includes/header.php'; ?>

<?php if (!$student_saved): ?>
<div class="main-content">

    <?php if (!empty($form_error)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <strong>Error:</strong> <?= htmlspecialchars($form_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card-custom">
        <div class="card-header-banner">
            <img src="assets/img/logo.png" onerror="this.style.display='none'" alt="Hostel Logo">
            <span style="font-size: 1.45em; letter-spacing: 1px;">
                DNYANASHREE HOSTEL & ACADEMICS ADMISSION FORM
            </span>
        </div>

        <form method="post" enctype="multipart/form-data" id="admissionForm">
            <input type="hidden" name="form_token" value="<?= htmlspecialchars($_SESSION['admission_form_token']) ?>">

            <!-- 1. Personal Details -->
            <div class="form-section">
                <h5><i class="bi bi-person-fill text-primary"></i> 1. Personal Details</h5>
                <div class="form-group">
                    <label>Full Name: <span class="text-danger">*</span>
                        <input type="text" name="full_name" id="studentFullName" class="form-control" required placeholder="Enter student full name">
                    </label>
                    <label>Photo:
                        <input type="file" name="photo" class="form-control photo-input" accept="image/*" capture="environment">
                        <img class="photo-preview" alt="Photo Preview">
                    </label>
                </div>
                <div class="form-group">
                    <label>DOB:
                        <input type="text" name="dob" class="form-control flatpickr-date" placeholder="DD/MM/YYYY" autocomplete="off">
                    </label>
                    <label>Gender:
                        <select name="gender" class="form-select">
                            <option value="Female" selected>Female</option>
                            <option value="Male">Male</option>
                            <option value="Other">Other</option>
                        </select>
                    </label>
                </div>
                <div class="form-group">
                    <label>Religion:
                        <input type="text" name="religion" class="form-control">
                    </label>
                    <label>Caste:
                        <input type="text" name="cast" class="form-control">
                    </label>
                </div>
                <div class="form-group">
                    <label>Student Mobile:
                        <input type="text" name="contact" id="studentContact" class="form-control" placeholder="10-digit mobile number">
                    </label>
                    <label>Email Address: <span class="text-muted">(Optional - For billing notifications)</span>
                        <input type="email" name="email" id="studentEmail" class="form-control" placeholder="student@example.com (Optional)">
                    </label>
                </div>
                <div class="form-group">
                    <label>Admission Date (DD/MM/YYYY): <span class="text-danger">* (Cycle Anchor)</span>
                        <input type="text" name="admission_date" id="admissionDate" class="form-control flatpickr-date" value="<?= date('d/m/Y') ?>" placeholder="DD/MM/YYYY" required autocomplete="off">
                    </label>
                    <label>Address:
                        <textarea name="address" class="form-control" rows="2" placeholder="Permanent Home Address"></textarea>
                    </label>
                </div>
                <div class="form-group">
                    <label>Guardian Name:
                        <input type="text" name="guardian_name" class="form-control">
                    </label>
                    <label>Guardian Contact:
                        <input type="text" name="guardian_contact" class="form-control">
                    </label>
                </div>
                <div class="form-group">
                    <label>Blood Group:
                        <input type="text" name="blood_group" class="form-control" placeholder="e.g. O+">
                    </label>
                    <label>Height / Weight:
                        <div class="d-flex gap-2">
                            <input type="text" name="height" class="form-control" placeholder="Height">
                            <input type="text" name="weight" class="form-control" placeholder="Weight">
                        </div>
                    </label>
                    <label>Reference:
                        <input type="text" name="reference" class="form-control">
                    </label>
                </div>
                <div class="form-group">
                    <label>Student Signature:
                        <input type="file" name="signature" class="form-control signature-input" accept="image/*">
                        <img class="signature-preview" alt="Signature Preview">
                    </label>
                </div>
            </div>

            <!-- 2. Room Selection, Monthly Fee & Billing Cycle -->
            <div class="form-section" style="border: 2px solid #93c5fd; background: #fafcff;">
                <h5><i class="bi bi-door-open-fill text-primary"></i> 2. Room Selection, Agreed Monthly Fee & Billing Cycle</h5>

                <div class="form-group">
                    <label>Select Room: <span class="text-danger">*</span>
                        <select name="room_id" id="roomSelect" class="form-select" required onchange="handleRoomChange(this.value)">
                            <option value="">-- Choose Room --</option>
                            <?php foreach ($rooms_list as $rm): ?>
                                <?php if ($rm['status'] !== 'full'): ?>
                                    <option value="<?= $rm['id'] ?>" 
                                            data-roomno="<?= htmlspecialchars($rm['room_no']) ?>"
                                            data-roomname="<?= htmlspecialchars($rm['name']) ?>"
                                            data-fee="<?= htmlspecialchars($rm['monthly_fee']) ?>"
                                            data-capacity="<?= htmlspecialchars($rm['capacity']) ?>">
                                        Room <?= htmlspecialchars($rm['room_no']) ?> - <?= htmlspecialchars($rm['name']) ?> (Floor <?= $rm['floor'] ?>) - Standard Fee: ₹<?= number_format($rm['monthly_fee'], 2) ?>/mo
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>Select Bed No: <span class="text-danger">*</span>
                        <select name="bed_no" id="bedSelect" class="form-select" required onchange="updateLivePreview(); highlightAdminBedCard(this.value)">
                            <option value="">-- Select Room First --</option>
                        </select>
                    </label>

                    <div style="grid-column: 1 / -1; margin-top: 5px;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small fw-semibold text-secondary">Bed Availability Grid:</span>
                            <div class="small">
                                <span class="badge bg-success me-1">&nbsp;</span> Available (Green)
                                <span class="badge bg-danger ms-2 me-1">&nbsp;</span> Occupied (Red)
                            </div>
                        </div>
                        <div class="d-flex gap-2 flex-wrap p-2 border rounded-3 bg-light" id="adminAdmissionBedsGrid" style="min-height: 45px;">
                            <span class="text-muted small m-auto">Select a room to view available beds.</span>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label>Standard Room Monthly Fee (₹):
                        <input type="text" id="stdRoomFeeDisplay" class="form-control bg-light" readonly value="₹0.00">
                    </label>

                    <label>Agreed Monthly Hostel Fee for this Student (₹): <span class="text-danger">*</span>
                        <input type="number" step="0.01" min="0" name="monthly_fee" id="agreedFeeInput" class="form-control fw-bold text-primary" required oninput="updateLivePreview()" placeholder="Enter monthly rent (₹)">
                        <span class="text-muted small">Defaults to Room Fee if configured. Admin can enter or customize rent freely for this student.</span>
                    </label>
                </div>

                <div class="form-group">
                    <label>Initial Payment Amount at Admission (₹):
                        <input type="number" step="0.01" min="0" name="initial_paid_amount" id="initialPaidInput" class="form-control" value="0.00" oninput="updateLivePreview()">
                        <span class="text-muted small">Enter amount paid now (0 if payment will be collected later).</span>
                    </label>

                    <label>Payment Method:
                        <select name="payment_method" id="paymentMethod" class="form-select">
                            <option value="Cash">Cash</option>
                            <option value="UPI">UPI / QR Code</option>
                            <option value="Account Transfer">Bank / Account Transfer</option>
                            <option value="Card">Debit / Credit Card</option>
                            <option value="Other">Other</option>
                        </select>
                    </label>

                    <label>Transaction / UTR Reference:
                        <input type="text" name="transaction_reference" class="form-control" placeholder="Required if online/UPI/card">
                    </label>
                </div>

                <div class="form-check mt-2 mb-2">
                    <input class="form-check-input" type="checkbox" name="prorated_first_month" id="prorateCheckbox" value="1" onchange="updateLivePreview()">
                    <label class="form-check-label text-dark fw-semibold" for="prorateCheckbox">
                        Calculate optional prorated fee for first month (based on remaining days in month)
                    </label>
                </div>

                <!-- ---------------------------------------------------- -->
                <!-- Manual / Editable Billing Cycle Override Options     -->
                <!-- ---------------------------------------------------- -->
                <div class="card p-3 my-3 bg-white border border-primary-subtle rounded-3 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                        <h6 class="fw-bold text-primary mb-0"><i class="bi bi-calendar-range me-1"></i> Editable Billing Cycle (Manual Override Available)</h6>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">DD/MM/YYYY Format</span>
                    </div>
                    <p class="small text-muted mb-2">Admin can manually adjust the cycle start date, end date, or next due date below. By default, dates anchor automatically to the student's admission date.</p>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Billing Cycle Start Date (DD/MM/YYYY):</label>
                            <input type="text" name="custom_cycle_start" id="customCycleStart" class="form-control form-control-sm flatpickr-date" placeholder="DD/MM/YYYY" onchange="markCycleManual(); updateLivePreview();" autocomplete="off">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Billing Cycle End Date (DD/MM/YYYY):</label>
                            <input type="text" name="custom_cycle_end" id="customCycleEnd" class="form-control form-control-sm flatpickr-date" placeholder="DD/MM/YYYY" onchange="markCycleManual(); updateLivePreview();" autocomplete="off">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Next Payment Due Date (DD/MM/YYYY):</label>
                            <input type="text" name="custom_next_due" id="customNextDue" class="form-control form-control-sm flatpickr-date" placeholder="DD/MM/YYYY" onchange="markCycleManual(); updateLivePreview();" autocomplete="off">
                        </div>
                    </div>
                </div>

                <!-- ---------------------------------------------------- -->
                <!-- Live Fee & Billing Cycle Preview Card                -->
                <!-- ---------------------------------------------------- -->
                <div class="live-preview-box">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h6 class="fw-bold mb-0 text-primary"><i class="bi bi-calculator"></i> Admission & Billing Cycle Live Preview</h6>
                        <span class="badge bg-primary px-3 py-2" id="previewCycleBadge">Anchor: Select Admission Date</span>
                    </div>

                    <div class="preview-grid">
                        <div class="preview-item">
                            <div class="preview-item-label">Student Name</div>
                            <div class="preview-item-val" id="previewStudentName">-</div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">Admission Date</div>
                            <div class="preview-item-val" id="previewAdmissionDate"><?= date('d/m/Y') ?></div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">Room & Bed</div>
                            <div class="preview-item-val" id="previewRoomBed">Not Selected</div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">Agreed Monthly Fee</div>
                            <div class="preview-item-val text-success" id="previewMonthlyFee">₹0.00</div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">1st Cycle Due Amount</div>
                            <div class="preview-item-val text-primary" id="previewFirstCycleAmount">₹0.00</div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">Cycle Start Date</div>
                            <div class="preview-item-val" id="previewCycleStart">-</div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">Cycle End Date</div>
                            <div class="preview-item-val" id="previewCycleEnd">-</div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">Next Payment Due Date</div>
                            <div class="preview-item-val text-danger" id="previewNextDueDate">-</div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">Initial Paid Today</div>
                            <div class="preview-item-val text-info" id="previewInitialPaid">₹0.00</div>
                        </div>
                        <div class="preview-item">
                            <div class="preview-item-label">Cycle Pending Balance</div>
                            <div class="preview-item-val text-warning" id="previewPendingBalance">₹0.00</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Academic Details -->
            <div class="form-section">
                <h5><i class="bi bi-mortarboard-fill text-primary"></i> 3. Academic Details</h5>
                <div class="form-group">
                    <label>College / School:
                        <input type="text" name="college" class="form-control">
                    </label>
                    <label>Course / Field:
                        <input type="text" name="field" class="form-control">
                    </label>
                    <label>Academic Year:
                        <input type="text" name="years" class="form-control">
                    </label>
                </div>
            </div>

            <!-- 4. Family Details -->
            <div class="form-section">
                <h5><i class="bi bi-people-fill text-primary"></i> 4. Family Details</h5>
                <div class="form-group">
                    <label>Father Name:
                        <input type="text" name="father_name" class="form-control">
                    </label>
                    <label>Father Occupation:
                        <input type="text" name="father_occupation" class="form-control">
                    </label>
                    <label>Father Mobile:
                        <input type="text" name="father_mobile" class="form-control">
                    </label>
                </div>
                <div class="form-group">
                    <label>Mother Name:
                        <input type="text" name="mother_name" class="form-control">
                    </label>
                    <label>Mother Occupation:
                        <input type="text" name="mother_occupation" class="form-control">
                    </label>
                    <label>Mother Mobile:
                        <input type="text" name="mother_mobile" class="form-control">
                    </label>
                </div>
                <div class="form-group">
                    <label>Guardian Photo:
                        <input type="file" name="guardian_photo" class="form-control" accept="image/*">
                    </label>
                    <label>Father Photo:
                        <input type="file" name="father_photo" class="form-control" accept="image/*">
                    </label>
                </div>
            </div>

            <!-- 5. Emergency & Visitors -->
            <div class="form-section">
                <h5><i class="bi bi-shield-lock-fill text-primary"></i> 5. Emergency & Visitors</h5>
                <div class="form-group">
                    <label>Emergency Mobile:
                        <input type="text" name="emergency_mobile" class="form-control">
                    </label>
                    <label>Aadhaar Number:
                        <input type="text" name="aadhar" class="form-control">
                    </label>
                    <label>Emergency Contact 1:
                        <input type="text" name="emergency1" class="form-control">
                    </label>
                    <label>Emergency Contact 2:
                        <input type="text" name="emergency2" class="form-control">
                    </label>
                </div>
                <div class="form-group">
                    <label>Aadhaar Front:
                        <input type="file" name="aadhar_front" class="form-control" accept="image/*">
                    </label>
                    <label>Aadhaar Back:
                        <input type="file" name="aadhar_back" class="form-control" accept="image/*">
                    </label>
                </div>

                <h6 class="mt-3 fw-bold">Approved Visitors:</h6>
                <table class="table-custom">
                    <thead>
                        <tr><th>Visitor Name</th><th>Relation</th><th>Address</th></tr>
                    </thead>
                    <tbody>
                        <?php for ($i = 1; $i <= 3; $i++): ?>
                            <tr>
                                <td><input type="text" name="visitor<?= $i; ?>_name" class="form-control form-control-sm"></td>
                                <td><input type="text" name="visitor<?= $i; ?>_relation" class="form-control form-control-sm"></td>
                                <td><input type="text" name="visitor<?= $i; ?>_address" class="form-control form-control-sm"></td>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>

            <div class="text-center my-4">
                <button type="submit" class="btn-submit-admission" id="confirmAdmissionBtn">
                    <i class="bi bi-check-circle-fill me-2"></i> Confirm Admission & Save
                </button>
            </div>
        </form>
    </div>
</div>

<?php else: // Confirmation & Printable Receipt Screen ?>

<div class="main-content no-print">
    <div class="card-custom">
        <div class="text-center mb-4">
            <div class="badge bg-success p-3 rounded-circle mb-2" style="font-size: 2rem;">
                <i class="bi bi-check-lg"></i>
            </div>
            <h3 class="fw-bold text-success">Admission Confirmed Successfully!</h3>
            <p class="text-muted">Student admission record, room allotment, fee snapshot, and billing cycle have been saved safely.</p>
        </div>

        <!-- Notification Status Card -->
        <?php 
        $has_email = !empty($student_data['email']); 
        $email_card_cls = 'bg-secondary-subtle border-secondary';
        if ($has_email) {
            $email_card_cls = $email_result['sent'] ? 'bg-success-subtle border-success' : 'bg-warning-subtle border-warning';
        }
        ?>
        <div class="p-3 mb-4 rounded-3 border <?= $email_card_cls ?>" id="emailStatusCard">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <?php if (!$has_email): ?>
                        <h5 class="fw-bold mb-1 text-secondary">
                            <i class="bi bi-info-circle-fill text-secondary"></i> Email Not Provided
                        </h5>
                        <div class="small text-muted" id="emailDetailText">
                            Admission was saved to the database successfully. No email address was provided for this student, so email notification was safely skipped.
                        </div>
                    <?php elseif ($email_result['sent']): ?>
                        <h5 class="fw-bold mb-1 text-success">
                            <i class="bi bi-envelope-check-fill text-success"></i> Confirmation Email Sent Successfully
                        </h5>
                        <div class="small text-muted" id="emailDetailText">
                            An official admission confirmation with individual billing cycle details was sent to <strong><?= htmlspecialchars($student_data['email'] ?? '') ?></strong>.
                        </div>
                    <?php else: ?>
                        <h5 class="fw-bold mb-1 text-dark">
                            <i class="bi bi-exclamation-triangle-fill text-warning"></i> Email Notification Pending / Failed
                        </h5>
                        <div class="small text-muted" id="emailDetailText">
                            Admission was saved to the database, but email delivery could not complete. Reason: <em><?= htmlspecialchars($email_result['error'] ?: 'Server mail transport unavailable') ?></em>.
                        </div>
                    <?php endif; ?>
                </div>
                <div>
                    <?php if ($has_email): ?>
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" id="resendEmailBtn" onclick="triggerResendEmail(<?= (int)$saved_student_id ?>)">
                            <i class="bi bi-arrow-repeat me-1"></i> Resend Email
                        </button>
                    <?php else: ?>
                        <span class="badge bg-secondary px-3 py-2"><i class="bi bi-slash-circle me-1"></i>Email Optional</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Admission & Fee Summary Card -->
        <div class="card mb-4 border-0 bg-light">
            <div class="card-body">
                <h5 class="fw-bold text-primary mb-3">Admission & Fee Snapshot</h5>
                <div class="row g-3">
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Application Number</span>
                        <div class="fw-bold"><?= htmlspecialchars($student_data['application_no'] ?? '') ?></div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Student Full Name</span>
                        <div class="fw-bold"><?= htmlspecialchars($student_data['full_name'] ?? '') ?></div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Admission Date</span>
                        <div class="fw-bold"><?= formatUIDate($student_data['admission_date'] ?? '') ?></div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Allocated Room & Bed</span>
                        <div class="fw-bold">Room <?= htmlspecialchars($student_data['room_no'] ?? '') ?> | Bed No <?= htmlspecialchars($student_data['bed_no'] ?? '') ?></div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Agreed Monthly Fee</span>
                        <div class="fw-bold text-success">₹<?= number_format((float)($student_data['monthly_fee'] ?? 0), 2) ?></div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Billing Anchor</span>
                        <div class="fw-bold text-primary"><?= getDayOrdinal($student_data['billing_anchor_day'] ?? date('j', strtotime($student_data['admission_date'] ?? 'now'))) ?> of every month</div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Initial Amount Paid</span>
                        <div class="fw-bold">₹<?= number_format((float)($fee_data['paid_amount'] ?? 0), 2) ?></div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Payment Status</span>
                        <div class="fw-bold text-uppercase badge bg-<?= ($fee_data['payment_status'] ?? '') === 'paid' ? 'success' : 'warning' ?>">
                            <?= htmlspecialchars($fee_data['payment_status'] ?? 'pending') ?>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <span class="text-muted small">Next Payment Due Date</span>
                        <div class="fw-bold text-danger"><?= formatUIDate($fee_data['due_date'] ?? '') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-center gap-3 flex-wrap">
            <button class="btn btn-primary px-4 py-2 fw-semibold" onclick="window.print()">
                <i class="bi bi-printer me-2"></i> Print Admission Form
            </button>
            <a href="addmition-form.php" class="btn btn-outline-secondary px-4 py-2 fw-semibold">
                <i class="bi bi-person-plus me-2"></i> Admit Another Student
            </a>
            <a href="students.php" class="btn btn-outline-dark px-4 py-2 fw-semibold">
                <i class="bi bi-list-ul me-2"></i> View Students List
            </a>
        </div>
    </div>
</div>

<!-- ==================================================== -->
<!-- Printable View for Physical Admission Records         -->
<!-- ==================================================== -->
<div class="printable">
    <div class="print-box">
        <div style="text-align:center; border-bottom:2px solid #222; padding-bottom:10px; margin-bottom:14px;">
            <h2 style="margin:0; font-size:1.6em; text-transform:uppercase;"><?= htmlspecialchars($site_name ?? 'DNYANASHREE HOSTEL & ACADEMICS') ?></h2>
            <p style="margin:4px 0 0; font-size:12px;"><?= htmlspecialchars($site_address ?? '') ?></p>
            <h4 style="margin:6px 0 0; font-size:1.15em; font-weight:700;">STUDENT ADMISSION FORM & ALLOTMENT RECORD</h4>
            <div style="font-weight:700; margin-top:4px;">Application No: <?= htmlspecialchars($student_data['application_no'] ?? '') ?></div>
        </div>

        <div class="print-section-title">1. Personal & Allotment Details</div>
        <table class="print-table">
            <tr>
                <th>Full Name</th>
                <td><?= htmlspecialchars($student_data['full_name'] ?? '') ?></td>
                <th>Admission Date</th>
                <td><?= formatUIDate($student_data['admission_date'] ?? '') ?></td>
            </tr>
            <tr>
                <th>Allocated Room</th>
                <td>Room <?= htmlspecialchars($student_data['room_no'] ?? '') ?></td>
                <th>Allocated Bed</th>
                <td>Bed No <?= htmlspecialchars($student_data['bed_no'] ?? '') ?></td>
            </tr>
            <tr>
                <th>Agreed Monthly Fee</th>
                <td style="font-weight:700;">₹<?= number_format((float)($student_data['monthly_fee'] ?? 0), 2) ?></td>
                <th>Individual Billing Cycle</th>
                <td style="font-weight:700;"><?= getDayOrdinal($student_data['billing_anchor_day'] ?? date('j', strtotime($student_data['admission_date'] ?? 'now'))) ?> of every month</td>
            </tr>
            <tr>
                <th>Contact</th>
                <td><?= htmlspecialchars($student_data['contact'] ?? '') ?></td>
                <th>Email</th>
                <td><?= htmlspecialchars(!empty($student_data['email']) ? $student_data['email'] : 'Not Provided') ?></td>
            </tr>
            <tr>
                <th>Guardian Name</th>
                <td><?= htmlspecialchars($student_data['guardian_name'] ?? '') ?></td>
                <th>Guardian Contact</th>
                <td><?= htmlspecialchars($student_data['guardian_contact'] ?? '') ?></td>
            </tr>
            <tr>
                <th>College / Course</th>
                <td><?= htmlspecialchars($student_data['college'] ?? '') ?> (<?= htmlspecialchars($student_data['field'] ?? '') ?>)</td>
                <th>Permanent Address</th>
                <td><?= htmlspecialchars($student_data['address'] ?? '') ?></td>
            </tr>
        </table>

        <div class="print-section-title">2. Initial Fee Payment Snapshot</div>
        <table class="print-table">
            <tr>
                <th>Initial Amount Paid</th>
                <td>₹<?= number_format((float)($fee_data['paid_amount'] ?? 0), 2) ?></td>
                <th>Payment Status</th>
                <td style="text-transform:uppercase; font-weight:700;"><?= htmlspecialchars($fee_data['payment_status'] ?? 'pending') ?></td>
            </tr>
            <tr>
                <th>Cycle Period</th>
                <td><?= formatUIDate($fee_data['cycle_start_date'] ?? '') ?> to <?= formatUIDate($fee_data['cycle_end_date'] ?? '') ?></td>
                <th>Next Payment Due Date</th>
                <td style="font-weight:700; color:#b45309;"><?= formatUIDate($fee_data['due_date'] ?? '') ?></td>
            </tr>
        </table>

        <div style="margin-top:40px; display:flex; justify-content:space-between;">
            <div style="width:45%; text-align:center;">
                <div style="border-bottom:1px solid #222; height:35px; margin-bottom:6px;"></div>
                <div style="font-size:12px; font-weight:600;">Student / Parent Signature</div>
            </div>
            <div style="width:45%; text-align:center;">
                <div style="border-bottom:1px solid #222; height:35px; margin-bottom:6px;"></div>
                <div style="font-size:12px; font-weight:600;">Hostel Authority Signature</div>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>

<!-- ==================================================== -->
<!-- Dynamic JavaScript Calculations & Live Preview       -->
<!-- ==================================================== -->
<script>
const availableBeds = <?php echo json_encode($availableBedsMapping, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
const roomBedStatus = <?php echo json_encode($roomBedStatusMapping, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

function handleRoomChange(roomId) {
    const bedSelect = document.getElementById('bedSelect');
    const roomSelect = document.getElementById('roomSelect');
    const agreedFeeInput = document.getElementById('agreedFeeInput');
    const grid = document.getElementById('adminAdmissionBedsGrid');

    if (!bedSelect) return;

    if (!roomId) {
        bedSelect.innerHTML = '<option value="">-- Select Room First --</option>';
        bedSelect.disabled = true;
        if (grid) grid.innerHTML = '<span class="text-muted small m-auto">Select a room to view available beds.</span>';
        updateLivePreview();
        return;
    }

    const selectedOpt = roomSelect ? roomSelect.options[roomSelect.selectedIndex] : null;
    if (selectedOpt) {
        const fee = parseFloat(selectedOpt.getAttribute('data-fee') || '0');
        if (agreedFeeInput && (!agreedFeeInput.dataset.modified || parseFloat(agreedFeeInput.value || '0') <= 0)) {
            agreedFeeInput.value = fee.toFixed(2);
        }
    }

    const beds = availableBeds[roomId] || availableBeds[parseInt(roomId)] || [];
    bedSelect.innerHTML = '';

    if (!beds || beds.length === 0) {
        bedSelect.innerHTML = '<option value="">No beds available</option>';
        bedSelect.disabled = true;
    } else {
        bedSelect.innerHTML = '<option value="">-- Choose Bed --</option>';
        beds.forEach(b => {
            const opt = document.createElement('option');
            opt.value = b;
            opt.textContent = 'Bed ' + b;
            bedSelect.appendChild(opt);
        });
        bedSelect.disabled = false;
    }

    // Populate visual bed cards
    if (grid) {
        grid.innerHTML = '';
        const allBeds = roomBedStatus[roomId] || roomBedStatus[parseInt(roomId)] || [];
        if (allBeds.length > 0) {
            allBeds.forEach(b => {
                const btn = document.createElement('div');
                btn.style.border = '2px solid ' + (b.is_available ? '#198754' : '#dc3545');
                btn.style.borderRadius = '8px';
                btn.style.padding = '6px 12px';
                btn.style.textAlign = 'center';
                btn.style.cursor = b.is_available ? 'pointer' : 'not-allowed';
                btn.style.background = b.is_available ? '#e8f5e9' : '#ffebee';
                btn.style.color = b.is_available ? '#155724' : '#721c24';
                btn.id = 'admBedCard_' + b.bed_no;

                let bHtml = b.is_available 
                    ? '<span class="badge bg-success ms-1" style="font-size:0.65rem;">Available</span>'
                    : '<span class="badge bg-danger ms-1" style="font-size:0.65rem;">Occupied</span>';

                const bedFee = parseFloat(b.effective_monthly_fee || 0);
                const feeSub = bedFee > 0 ? `<div style="font-size:0.75rem; font-weight:600;">₹${bedFee.toFixed(0)}/mo</div>` : '';
                btn.innerHTML = `<i class="bi ${b.is_available ? 'bi-check-circle-fill' : 'bi-lock-fill'} me-1"></i><strong>${b.label}</strong> ${bHtml}${feeSub}`;

                if (b.is_available) {
                    btn.onclick = () => {
                        bedSelect.value = b.bed_no;
                        if (bedFee > 0 && agreedFeeInput) {
                            agreedFeeInput.value = bedFee.toFixed(2);
                        }
                        updateLivePreview();
                        highlightAdminBedCard(b.bed_no);
                    };
                }
                grid.appendChild(btn);
            });
        }
    }

    updateLivePreview();
}

function highlightAdminBedCard(bedNo) {
    document.querySelectorAll('#adminAdmissionBedsGrid > div').forEach(el => {
        el.style.boxShadow = 'none';
        el.style.transform = 'none';
    });
    if (bedNo) {
        const target = document.getElementById('admBedCard_' + bedNo);
        if (target) {
            target.style.boxShadow = '0 0 0 3px rgba(13, 110, 253, 0.4)';
            target.style.transform = 'scale(1.05)';
        }
        const rId = document.getElementById('roomSelect').value;
        const allBeds = roomBedStatus[rId] || roomBedStatus[parseInt(rId)] || [];
        const chosen = allBeds.find(x => x.bed_no == bedNo);
        if (chosen && chosen.effective_monthly_fee && agreedFeeInput) {
            agreedFeeInput.value = parseFloat(chosen.effective_monthly_fee).toFixed(2);
            updateLivePreview();
        }
    }
}

function getDayOrdinal(day) {
    day = parseInt(day, 10);
    if (day >= 11 && day <= 13) return day + 'th';
    switch (day % 10) {
        case 1:  return day + 'st';
        case 2:  return day + 'nd';
        case 3:  return day + 'rd';
        default: return day + 'th';
    }
}

function parseJSDateParts(dateStr) {
    if (!dateStr) return null;
    let m1 = dateStr.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/);
    if (m1) {
        return { day: parseInt(m1[1], 10), month: parseInt(m1[2], 10), year: parseInt(m1[3], 10) };
    }
    let m2 = dateStr.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/);
    if (m2) {
        return { year: parseInt(m2[1], 10), month: parseInt(m2[2], 10), day: parseInt(m2[3], 10) };
    }
    return null;
}

function calculateNextCycleDate(dateStr, monthsOffset, anchorDay) {
    if (!dateStr) return '';
    const p = parseJSDateParts(dateStr);
    if (!p) return '';
    
    let year = p.year;
    let month = p.month; // 1-12
    anchorDay = anchorDay ? parseInt(anchorDay, 10) : p.day;

    let totalMonths = (year * 12 + month - 1) + monthsOffset;
    let targetYear = Math.floor(totalMonths / 12);
    let targetMonth = (totalMonths % 12) + 1;

    // Days in target month
    let daysInMonth = new Date(targetYear, targetMonth, 0).getDate();
    let targetDay = Math.min(anchorDay, daysInMonth);

    let mStr = targetMonth < 10 ? '0' + targetMonth : '' + targetMonth;
    let dStr = targetDay < 10 ? '0' + targetDay : '' + targetDay;
    return dStr + '/' + mStr + '/' + targetYear;
}

function formatToUIDate(dateStr) {
    if (!dateStr) return '-';
    const p = parseJSDateParts(dateStr);
    if (p) {
        let dd = p.day < 10 ? '0' + p.day : p.day;
        let mm = p.month < 10 ? '0' + p.month : p.month;
        return dd + '/' + mm + '/' + p.year;
    }
    return dateStr;
}

let isCycleManual = false;
function markCycleManual() {
    isCycleManual = true;
}

function updateLivePreview() {
    const nameInput = document.getElementById('studentFullName');
    const admDateInput = document.getElementById('admissionDate');
    const roomSelect = document.getElementById('roomSelect');
    const bedSelect = document.getElementById('bedSelect');
    const agreedFeeInput = document.getElementById('agreedFeeInput');
    const initialPaidInput = document.getElementById('initialPaidInput');
    const prorateCheck = document.getElementById('prorateCheckbox');

    const sName = (nameInput && nameInput.value.trim()) ? nameInput.value.trim() : 'Prospective Student';
    const admDate = (admDateInput && admDateInput.value) ? admDateInput.value : '<?= date('d/m/Y') ?>';
    const agreedFee = (agreedFeeInput && parseFloat(agreedFeeInput.value)) ? parseFloat(agreedFeeInput.value) : 0;
    const initialPaid = (initialPaidInput && parseFloat(initialPaidInput.value)) ? parseFloat(initialPaidInput.value) : 0;
    const isProrated = prorateCheck && prorateCheck.checked;

    // Anchor Day
    const pAdm = parseJSDateParts(admDate);
    const anchorDay = pAdm ? pAdm.day : new Date().getDate();
    const cycleLabel = getDayOrdinal(anchorDay) + ' of every month';

    // Room info
    let roomText = 'Not Selected';
    if (roomSelect && roomSelect.value) {
        const opt = roomSelect.options[roomSelect.selectedIndex];
        const rNo = opt.getAttribute('data-roomno') || '';
        const rName = opt.getAttribute('data-roomname') || '';
        const bNo = bedSelect && bedSelect.value ? bedSelect.value : '?';
        roomText = 'Room ' + rNo + ' (' + rName + ') - Bed ' + bNo;
    }

    // Dates
    const nextCycle = calculateNextCycleDate(admDate, 1, anchorDay);
    let cycleEnd = '';
    if (nextCycle) {
        const pNext = parseJSDateParts(nextCycle);
        if (pNext) {
            let d = new Date(pNext.year, pNext.month - 1, pNext.day);
            d.setDate(d.getDate() - 1);
            let m = (d.getMonth() + 1);
            let dt = d.getDate();
            let mStr = m < 10 ? '0' + m : '' + m;
            let dStr = dt < 10 ? '0' + dt : '' + dt;
            cycleEnd = dStr + '/' + mStr + '/' + d.getFullYear();
        }
    }

    // Custom cycle inputs sync if not manually overridden
    const customStartInput = document.getElementById('customCycleStart');
    const customEndInput = document.getElementById('customCycleEnd');
    const customNextDueInput = document.getElementById('customNextDue');

    if (!isCycleManual) {
        if (customStartInput) {
            customStartInput.value = formatToUIDate(admDate);
            if (customStartInput._flatpickr) customStartInput._flatpickr.setDate(customStartInput.value, false);
        }
        if (customEndInput && cycleEnd) {
            customEndInput.value = cycleEnd;
            if (customEndInput._flatpickr) customEndInput._flatpickr.setDate(cycleEnd, false);
        }
        if (customNextDueInput && nextCycle) {
            customNextDueInput.value = nextCycle;
            if (customNextDueInput._flatpickr) customNextDueInput._flatpickr.setDate(nextCycle, false);
        }
    }

    const activeCycleStart = (customStartInput && customStartInput.value) ? customStartInput.value : admDate;
    const activeCycleEnd = (customEndInput && customEndInput.value) ? customEndInput.value : cycleEnd;
    const activeNextDue = (customNextDueInput && customNextDueInput.value) ? customNextDueInput.value : nextCycle;

    // Prorated calculation
    let firstCycleAmount = agreedFee;
    if (isProrated && pAdm) {
        const yr = pAdm.year;
        const mo = pAdm.month;
        const daysInMo = new Date(yr, mo, 0).getDate();
        const remDays = Math.max(1, daysInMo - anchorDay + 1);
        firstCycleAmount = Math.round((agreedFee / daysInMo) * remDays * 100) / 100;
    }

    const pendingBal = Math.max(0, firstCycleAmount - initialPaid);

    // Update Preview DOM in DD/MM/YYYY
    const elName = document.getElementById('previewStudentName');
    const elAdmDate = document.getElementById('previewAdmissionDate');
    const elRoomBed = document.getElementById('previewRoomBed');
    const elMonthlyFee = document.getElementById('previewMonthlyFee');
    const elFirstCycle = document.getElementById('previewFirstCycleAmount');
    const elCycleStart = document.getElementById('previewCycleStart');
    const elCycleEnd = document.getElementById('previewCycleEnd');
    const elNextDue = document.getElementById('previewNextDueDate');
    const elInitialPaid = document.getElementById('previewInitialPaid');
    const elPending = document.getElementById('previewPendingBalance');
    const elCycleBadge = document.getElementById('previewCycleBadge');

    if (elName) elName.textContent = sName;
    if (elAdmDate) elAdmDate.textContent = formatToUIDate(admDate);
    if (elRoomBed) elRoomBed.textContent = roomText;
    if (elMonthlyFee) elMonthlyFee.textContent = '₹' + agreedFee.toFixed(2);
    if (elFirstCycle) elFirstCycle.textContent = '₹' + firstCycleAmount.toFixed(2) + (isProrated ? ' (Prorated)' : '');
    if (elCycleStart) elCycleStart.textContent = formatToUIDate(activeCycleStart);
    if (elCycleEnd) elCycleEnd.textContent = formatToUIDate(activeCycleEnd);
    if (elNextDue) elNextDue.textContent = formatToUIDate(activeNextDue);
    if (elInitialPaid) elInitialPaid.textContent = '₹' + initialPaid.toFixed(2);
    if (elPending) elPending.textContent = '₹' + pendingBal.toFixed(2);
    if (elCycleBadge) elCycleBadge.textContent = 'Billing Cycle: ' + cycleLabel;
    if (elCycleBadge) elCycleBadge.textContent = 'Billing Cycle: ' + cycleLabel;
}

// Resend Email AJAX Trigger
function triggerResendEmail(studentId) {
    const btn = document.getElementById('resendEmailBtn');
    const statusCard = document.getElementById('emailStatusCard');
    const detailText = document.getElementById('emailDetailText');

    if (!btn || !studentId) return;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sending...';

    const formData = new FormData();
    formData.append('action', 'resend_email');
    formData.append('student_id', studentId);

    fetch('addmition-form.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i> Resend Email';
        if (data.success) {
            statusCard.className = 'p-3 mb-4 rounded-3 border bg-success-subtle border-success';
            statusCard.querySelector('h5').className = 'fw-bold mb-1 text-success';
            statusCard.querySelector('h5').innerHTML = '<i class="bi bi-envelope-check-fill text-success"></i> Confirmation Email Sent Successfully';
            detailText.innerHTML = 'Email delivered successfully just now!';
            alert('✅ Confirmation email has been sent successfully!');
        } else {
            alert('⚠️ Email sending failed: ' + data.message);
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i> Resend Email';
        alert('Network/server error while resending email.');
    });
}

// Image preview listeners
document.addEventListener('DOMContentLoaded', function() {
    const nameInput = document.getElementById('studentFullName');
    const admDateInput = document.getElementById('admissionDate');
    const agreedFeeInput = document.getElementById('agreedFeeInput');

    if (nameInput) nameInput.addEventListener('input', updateLivePreview);
    if (admDateInput) {
        admDateInput.addEventListener('change', updateLivePreview);
        admDateInput.addEventListener('input', updateLivePreview);
    }
    const customStart = document.getElementById('customCycleStart');
    const customEnd = document.getElementById('customCycleEnd');
    const customDue = document.getElementById('customNextDue');
    [customStart, customEnd, customDue].forEach(el => {
        if (el) {
            el.addEventListener('change', function() { markCycleManual(); updateLivePreview(); });
            el.addEventListener('input', function() { markCycleManual(); updateLivePreview(); });
        }
    });
    if (agreedFeeInput) {
        agreedFeeInput.addEventListener('input', function() {
            this.dataset.modified = 'true';
            updateLivePreview();
        });
    }

    const previewMap = [
        {selector: 'input[name="photo"]', img: document.querySelector('.photo-preview')},
        {selector: 'input[name="signature"]', img: document.querySelector('.signature-preview')}
    ];

    previewMap.forEach(function(item) {
        const input = document.querySelector(item.selector);
        const img = item.img;
        if (input && img) {
            input.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(ev) {
                        img.src = ev.target.result;
                        img.style.display = 'block';
                    };
                    reader.readAsDataURL(file);
                } else {
                    img.style.display = 'none';
                    img.src = '';
                }
            });
        }
    });

    const roomSelectEl = document.getElementById('roomSelect');
    if (roomSelectEl && roomSelectEl.value) {
        handleRoomChange(roomSelectEl.value);
    }

    updateLivePreview();
});
</script>

<?php include 'includes/footer.php'; ?>
