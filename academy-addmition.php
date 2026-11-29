<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'includes/config.php';

if (!isset($_SESSION['ADMIN_ID']) || !isset($_SESSION['ADMIN_ROLE'])) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Practitioner Entry | Dnyanashree Girls Hostel";
include 'includes/header.php';

$success = false;
$error = '';
$latest_entry_data = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_name   = trim($_POST['student_name'] ?? '');
    $address        = trim($_POST['address'] ?? '');
    $mobile_no      = trim($_POST['mobile_no'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $class          = trim($_POST['class'] ?? '');
    $college_name   = trim($_POST['college_name'] ?? '');
    $session_date   = trim($_POST['session_date'] ?? '');
    $session_time   = trim($_POST['session_time'] ?? '');
    $duration       = trim($_POST['duration'] ?? '');
    $charge         = floatval($_POST['charge'] ?? 0);
    $remarks        = trim($_POST['remarks'] ?? '');
    $payment_method = trim($_POST['payment_method'] ?? '');
    $transaction_id = trim($_POST['transaction_id'] ?? '');
    $payment_amount = floatval($_POST['payment_amount'] ?? 0);
    $payment_date   = trim($_POST['payment_date'] ?? '');

    $status     = 'scheduled';
    $created_by = intval($_SESSION['ADMIN_ID'] ?? 0);
    $created_at = date('Y-m-d H:i:s');

    if (empty($student_name) || empty($mobile_no) || empty($session_date) || empty($session_time)) {
        $error = "Required fields (Student Name, Mobile, Session Date/Time) must be filled.";
    } elseif (!preg_match('/^\d{10}$/', $mobile_no)) {
        $error = "Mobile number must be 10 digits.";
    } elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email address.";
    }

    $upload_dir = __DIR__ . '/uploads/idcards/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

    $idcard_filename = $idcard_path = '';
    if (!$error && isset($_FILES['idcard']) && !empty($_FILES['idcard']['name']) && $_FILES['idcard']['error'] === UPLOAD_ERR_OK) {
        $allowed_ext = ['jpg','jpeg','png'];
        $ext = strtolower(pathinfo($_FILES['idcard']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed_ext)) {
            $error = "Invalid file type for ID card. Allowed: jpg, jpeg, png.";
        } else {
            $newname = 'idcard_' . uniqid() . '_' . rand(1000,9999) . '.' . $ext;
            $target = $upload_dir . $newname;
            if (move_uploaded_file($_FILES['idcard']['tmp_name'], $target)) {
                $idcard_filename = $newname;
                $idcard_path = 'uploads/idcards/' . $newname;
            } else {
                $error = "File upload failed. Check directory permissions.";
            }
        }
    } elseif (isset($_FILES['idcard']) && $_FILES['idcard']['error'] !== UPLOAD_ERR_NO_FILE && $_FILES['idcard']['error'] !== UPLOAD_ERR_OK) {
         $error = "ID Card upload error code: " . $_FILES['idcard']['error'];
    }

    if (!$error) {
        $sql = "INSERT INTO practitioner_entries 
            (student_name, address, mobile_no, email, class, college_name, session_date, session_time, duration, charge, idcard_filename, idcard_path, remarks, status, created_by, created_at, payment_method, transaction_id, payment_amount, payment_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);
        $bind_string = "sssssssssdssssisssds";

        if ($stmt) {
            $bind_result = $stmt->bind_param(
                $bind_string,
                $student_name, $address, $mobile_no, $email, $class, $college_name,
                $session_date, $session_time, $duration, $charge,
                $idcard_filename, $idcard_path,
                $remarks, $status, $created_by,
                $created_at, $payment_method, $transaction_id,
                $payment_amount, $payment_date
            );

            if ($bind_result === false) {
                $error = "Bind parameter failed: " . $stmt->error;
            } else {
                if ($stmt->execute()) {
                    $success = true;
                    $latest_entry_data = [
                        'student_name'   => $student_name,
                        'address'        => $address,
                        'mobile_no'      => $mobile_no,
                        'email'          => $email,
                        'class'          => $class,
                        'college_name'   => $college_name,
                        'session_date'   => $session_date,
                        'session_time'   => $session_time,
                        'duration'       => $duration,
                        'charge'         => $charge,
                        'remarks'        => $remarks,
                        'payment_method' => $payment_method,
                        'transaction_id' => $transaction_id,
                        'payment_amount' => $payment_amount,
                        'payment_date'   => $payment_date
                    ];
                } else {
                    $error = "Database Execution Error: " . $stmt->error;
                }
            }
            $stmt->close();
        } else {
            $error = "Failed to prepare statement: " . $conn->error;
        }
    }
}

$current_page = basename($_SERVER['PHP_SELF']);
?>

<style>
.page-wrapper { margin-left: 250px; padding: 18px; }
@media (max-width: 991px) { .page-wrapper { margin-left: 0; padding: 10px; } }
.card { border-radius: 10px; box-shadow: 0 3px 12px rgba(0,0,0,0.06); }

/* Print layout: single A4, left = admission form, right = invoice */
@page { size: A4; margin: 6mm 8mm 8mm 8mm; }
#printSection {
  box-sizing: border-box;
  width: 100%;
  max-width: 210mm;
  margin: 0 auto;
  padding: 6mm 8mm;
  background: #fff;
  font-family: 'Segoe UI', Tahoma, sans-serif;
  color: #222;
  border: 1px solid rgba(0,0,0,0.05);
  border-radius: 4px;
}

/* top header */
.print-top {
  display:flex;
  align-items:center;
  gap:10px;
  margin-bottom:6px;
}
.print-top img.logo { width:72px; height:72px; object-fit:contain; border-radius:6px; background:#fff; }
.print-top .org { line-height:1; }
.print-top h1 { margin:0; font-size:18px; color:#116531; }
.print-top p.subtitle { margin:0; font-size:12px; color:#555; }

/* layout columns */
.print-columns {
  display: grid;
  grid-template-columns: 60% 40%;
  gap:12px;
  margin-top:8px;
}

/* admission form style */
.form-card {
  background: linear-gradient(180deg,#fff 0,#fbfff9 100%);
  border-radius:6px;
  padding:10px;
  border:1px solid rgba(17,101,49,0.06);
  box-shadow:0 1px 4px rgba(0,0,0,0.02);
  font-size:13px;
}
.form-row { display:flex; gap:8px; margin:6px 0; align-items:center; }
.form-label { width:28%; font-weight:700; color:#444; }
.form-value { flex:1; color:#111; }

/* invoice style */
.invoice-card {
  background: linear-gradient(180deg,#ffffff 0,#f7fff8 100%);
  border-radius:6px;
  padding:10px;
  border:1px solid rgba(17,101,49,0.08);
  box-shadow:0 1px 6px rgba(0,0,0,0.03);
  font-size:13px;
}
.inv-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; }
.inv-title { font-weight:800; color:#116531; font-size:15px; }
.inv-meta { text-align:right; font-size:12px; color:#666; }

/* invoice table */
.inv-table { width:100%; border-collapse: collapse; margin-top:6px; }
.inv-table th, .inv-table td { padding:8px 6px; border-bottom:1px dashed #e6f3ea; text-align:left; font-size:13px; }
.inv-table th { background:transparent; color:#333; font-weight:700; font-size:12px; }
.inv-total { text-align:right; font-weight:800; color:#111; font-size:15px; }

/* QR and signature */
.inv-footer { display:flex; justify-content:space-between; align-items:center; margin-top:12px; }
.qr { width:88px; height:88px; border:1px solid #eee; border-radius:6px; object-fit:cover; }
.signature { text-align:right; font-size:12px; color:#444; }
.signature .line { margin-top:18px; border-top:1px dashed #ccc; width:140px; margin-left:auto; }

/* small notes */
.note { margin-top:8px; font-size:11.5px; color:#666; }

/* print rules: show only printSection */
@media print {
  body * { visibility: hidden !important; }
  #printSection, #printSection * { visibility: visible !important; }
  #printSection { position: absolute; left: 0; top: 0; width: 100%; padding:6mm 6mm; }
  .page-wrapper * { visibility: hidden; } 
}
</style>

<div class="page-wrapper">
  <div class="content container-fluid">
    <div class="page-header">
      <h4 class="page-title">Practitioner Entry (Academics)</h4>
    </div>

    <div class="card shadow-sm">
      <div class="card-header bg-primary text-white"><strong>Student • Session • Payment</strong></div>
      <div class="card-body">

        <?php if ($success): ?>

        <div id="printSection" role="region" aria-label="Admission and Invoice Receipt">
          <div class="print-top">
            <img src="assets/img/logo.png" alt="Logo" class="logo">
            <div class="org">
              <h1>Dnyanashree Girls Hostel</h1>
              <p class="subtitle">Practitioner Session Admission • Invoice</p>
            </div>
            <div style="margin-left:auto; text-align:right;">
              <div style="font-size:12px; color:#666;">Date: <?= date('d-m-Y') ?></div>
              <div style="font-size:12px; color:#666;">Time: <?= date('H:i A') ?></div>
              <div style="font-size:12px; color:#666;">Receipt #: <strong><?= substr(md5(uniqid('', true)),0,8) ?></strong></div>
            </div>
          </div>

          <div class="print-columns">
            <!-- Left: Admission form -->
            <div class="form-card" aria-label="Admission form">
              <h3 style="margin:0 0 6px 0; font-size:15px; color:#116531;">Admission Form</h3>

              <div class="form-row"><div class="form-label">Student Name</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['student_name']) ?></div></div>
              <div class="form-row"><div class="form-label">Mobile</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['mobile_no']) ?></div></div>
              <div class="form-row"><div class="form-label">Email</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['email']) ?></div></div>
              <div class="form-row"><div class="form-label">Class</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['class']) ?></div></div>
              <div class="form-row"><div class="form-label">College</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['college_name']) ?></div></div>
              <div class="form-row"><div class="form-label">Address</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['address']) ?></div></div>

              <div style="height:8px;"></div>

              <h4 style="margin:6px 0 6px 0; font-size:14px; color:#116531;">Session Info</h4>
              <div class="form-row"><div class="form-label">Date</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['session_date']) ?></div></div>
              <div class="form-row"><div class="form-label">Time</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['session_time']) ?></div></div>
              <div class="form-row"><div class="form-label">Duration</div><div class="form-value"><?= htmlspecialchars($latest_entry_data['duration']) ?> min</div></div>

              <div class="note">Remarks: <?= htmlspecialchars($latest_entry_data['remarks']) ?></div>
            </div>

            <!-- Right: Invoice -->
            <div class="invoice-card" aria-label="Invoice">
              <div class="inv-header">
                <div class="inv-title">Invoice</div>
                <div class="inv-meta">
                  <div>Bill To: <strong><?= htmlspecialchars($latest_entry_data['student_name']) ?></strong></div>
                  <div style="margin-top:6px;">Invoice Date: <?= date('d-m-Y') ?></div>
                </div>
              </div>

              <table class="inv-table" aria-hidden="false">
                <thead>
                  <tr>
                    <th style="width:60%;">Description</th>
                    <th style="width:20%;">Qty</th>
                    <th style="width:20%;">Amount</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td>Practitioner Session (<?= htmlspecialchars($latest_entry_data['duration']) ?> min)</td>
                    <td>1</td>
                    <td>₹<?= htmlspecialchars(number_format($latest_entry_data['charge'], 2)) ?></td>
                  </tr>
                  <tr>
                    <td>Other Fees / Remarks</td>
                    <td>—</td>
                    <td>₹0.00</td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr>
                    <td colspan="2" class="inv-total">Subtotal</td>
                    <td class="inv-total">₹<?= htmlspecialchars(number_format($latest_entry_data['charge'], 2)) ?></td>
                  </tr>
                  <tr>
                    <td colspan="2" class="inv-total">Total Paid</td>
                    <td class="inv-total">₹<?= htmlspecialchars(number_format($latest_entry_data['payment_amount'], 2)) ?></td>
                  </tr>
                </tfoot>
              </table>

              <div class="inv-footer">
                <div>
                  <div style="font-weight:600; font-size:12px; color:#444;">Payment Method</div>
                  <div style="font-size:12px; color:#333; margin-top:6px;"><?= htmlspecialchars($latest_entry_data['payment_method']) ?></div>
                  <div style="font-size:11px; color:#666; margin-top:6px;">Txn ID: <?= htmlspecialchars($latest_entry_data['transaction_id']) ?></div>
                </div>
                <div style="text-align:right;">
                  <img src="assets/img/upi.jpg" alt="UPI QR" class="qr">
                </div>
              </div>

              <div class="signature" style="margin-top:10px;">
                <div style="font-size:12px; color:#444;">Authorized Signatory</div>
                <div class="line"></div>
              </div>

              <div class="note">This is a computer generated invoice and admission form. Keep for your records.</div>
            </div>
          </div>
        </div>

        <script>
          // Print and then redirect back to the form after printing
          window.print();

          function redirectBack() {
            try { window.location.href = '<?= $current_page ?>'; } catch (e) {}
          }
          if ('onafterprint' in window) {
            window.onafterprint = redirectBack;
          } else if (window.matchMedia) {
            var mql = window.matchMedia('print');
            mql.addListener(function(m) { if (!m.matches) redirectBack(); });
          }
          setTimeout(redirectBack, 5000);
        </script>

        <?php elseif ($error): ?>
          <div class="alert alert-danger text-center"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if (!$success || $error): ?>
        <form method="POST" enctype="multipart/form-data" class="row g-3">

          <div class="col-md-4">
            <label>Student Name</label>
            <input type="text" name="student_name" class="form-control" required value="<?= htmlspecialchars($_POST['student_name'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label>Address</label>
            <input type="text" name="address" class="form-control" required value="<?= htmlspecialchars($_POST['address'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label>Mobile No</label>
            <input type="text" name="mobile_no" class="form-control" maxlength="10" required value="<?= htmlspecialchars($_POST['mobile_no'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label>Email</label>
            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label>Class</label>
            <input type="text" name="class" class="form-control" value="<?= htmlspecialchars($_POST['class'] ?? '') ?>">
          </div>
          <div class="col-md-4">
            <label>College Name</label>
            <input type="text" name="college_name" class="form-control" value="<?= htmlspecialchars($_POST['college_name'] ?? '') ?>">
          </div>

          <div class="col-md-3">
            <label>Session Date</label>
            <input type="date" name="session_date" value="<?= htmlspecialchars($_POST['session_date'] ?? date('Y-m-d')) ?>" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label>Session Time</label>
            <input type="time" name="session_time" value="<?= htmlspecialchars($_POST['session_time'] ?? date('H:i')) ?>" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label>Duration</label>
            <select name="duration" class="form-select" required onchange="updateCharge(this.value)">
              <option value="">Select</option>
              <option value="30" <?= (isset($_POST['duration']) && $_POST['duration']=='30') ? 'selected':'' ?>>30 Min</option>
              <option value="60" <?= (isset($_POST['duration']) && $_POST['duration']=='60') ? 'selected':'' ?>>1 Hour</option>
            </select>
          </div>
          <div class="col-md-3">
            <label>Charge (₹)</label>
            <input type="number" name="charge" id="charge" class="form-control" readonly required value="<?= htmlspecialchars($_POST['charge'] ?? '') ?>">
          </div>

          <div class="col-md-6">
            <label>Upload ID Card</label>
            <input type="file" name="idcard" class="form-control" accept="image/*" capture="environment">
          </div>
          <div class="col-md-6">
            <label>Remarks</label>
            <input type="text" name="remarks" class="form-control" value="<?= htmlspecialchars($_POST['remarks'] ?? '') ?>">
          </div>

          <hr style="width:100%">

          <h5 class="text-primary mt-2">Payment Information</h5>
          <div class="col-md-3">
            <label>Payment Method</label>
            <select name="payment_method" id="payment_method" class="form-select" required onchange="toggleUPI(this.value)">
              <option value="">Select</option>
              <option value="Cash" <?= (isset($_POST['payment_method']) && $_POST['payment_method']=='Cash') ? 'selected':'' ?>>Cash</option>
              <option value="Online" <?= (isset($_POST['payment_method']) && $_POST['payment_method']=='Online') ? 'selected':'' ?>>Online</option>
              <option value="UPI" <?= (isset($_POST['payment_method']) && $_POST['payment_method']=='UPI') ? 'selected':'' ?>>UPI</option>
            </select>
          </div>
          <div id="upi_qr_box" class="col-12" style="display:<?= (isset($_POST['payment_method']) && $_POST['payment_method']=='UPI') ? 'block' : 'none' ?>;text-align:center;background:#f9fff9;border:2px dashed #28a745;border-radius:10px;padding:12px;">
            <h6 class="text-success" style="margin:0;">Scan UPI QR to Pay</h6>
            <img src="assets/img/upi.jpg" alt="UPI QR" style="max-width:180px;margin-top:8px;">
          </div>
          <div class="col-md-3">
            <label>Transaction ID</label>
            <input type="text" name="transaction_id" class="form-control" value="<?= htmlspecialchars($_POST['transaction_id'] ?? '') ?>">
          </div>
          <div class="col-md-3">
            <label>Payment Amount (₹)</label>
            <input type="number" name="payment_amount" id="payment_amount" class="form-control" required value="<?= htmlspecialchars($_POST['payment_amount'] ?? '') ?>">
          </div>
          <div class="col-md-3">
            <label>Payment Date</label>
            <input type="date" name="payment_date" value="<?= htmlspecialchars($_POST['payment_date'] ?? date('Y-m-d')) ?>" class="form-control">
          </div>

          <div class="col-12 text-center mt-4">
            <button type="submit" class="btn btn-success px-5">Save & Print</button>
          </div>
        </form>
        <?php endif; ?>

      </div>
    </div>
  </div>
</div>

<script>
function updateCharge(duration) {
  let charge = (duration == 60) ? 1000 : (duration == 30 ? 500 : 0);
  document.getElementById('charge').value = charge;
  var pa = document.getElementById('payment_amount');
  if (pa) pa.value = charge;
}
function toggleUPI(method) {
  var box = document.getElementById('upi_qr_box');
  if (box) box.style.display = (method === 'UPI') ? 'block' : 'none';
}
document.addEventListener('DOMContentLoaded', function(){
  var sel = document.querySelector('select[name="duration"]');
  if (sel && sel.value) updateCharge(sel.value);
});
</script>

<?php
include 'includes/footer.php';
?>
