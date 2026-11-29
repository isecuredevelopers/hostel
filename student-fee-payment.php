<?php
session_start();
include 'includes/config.php';
include_once 'includes/functions.php';

// --- Access Control Check for Students ---
if (!isset($_SESSION['STUDENT_ID']) || ($_SESSION['STUDENT_ROLE'] ?? null) !== 'student') {
    session_unset();
    session_destroy();
    header("Location: student-login.php");
    exit();
}

$student_user_id = (int)$_SESSION['STUDENT_ID'];
$page_title = "Pay Hostel Fees | Dnyanashree Girls Hostel";

// Fetch student profile
$profile_sql = "SELECT id, full_name, college, contact, application_no, admission_date, monthly_fee, billing_anchor_day, room_no, bed_no FROM students WHERE user_id = ? LIMIT 1";
$stmt_profile = $conn->prepare($profile_sql);
$student = null;
if ($stmt_profile) {
    $stmt_profile->bind_param("i", $student_user_id);
    $stmt_profile->execute();
    $student = $stmt_profile->get_result()->fetch_assoc();
    $stmt_profile->close();
}

if (!$student) {
    die("Student profile not found. Please contact administration.");
}

$student_id = (int)$student['id'];
$monthly_fee = (float)($student['monthly_fee'] ?? 0);
$success_msg = '';
$error_msg = '';

// Check and generate fee due notifications automatically
checkAndGenerateFeeDueNotifications($conn, $student_id);

// --- Handle Payment Submission Form ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payment'])) {
    $selected_months = $_POST['months'] ?? [];
    $pay_amount = floatval($_POST['amount_submitted'] ?? 0);
    $pay_date = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $pay_mode = trim($_POST['payment_mode'] ?? 'UPI');
    $pay_ref = trim($_POST['transaction_reference'] ?? '');
    $notes = trim($_POST['remarks'] ?? '');

    if (empty($selected_months) || !is_array($selected_months)) {
        $error_msg = "Please select at least one billing month to pay.";
    } elseif ($pay_amount <= 0) {
        $error_msg = "Please enter a valid payment amount.";
    } else {
        // Handle file upload
        $proof_path = '';
        if (isset($_FILES['payment_proof']) && $_FILES['payment_proof']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['payment_proof'];
            $allowed_exts = ['jpg', 'jpeg', 'png', 'pdf'];
            $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($file_ext, $allowed_exts)) {
                $error_msg = "Invalid file type. Only JPG, PNG, and PDF files are allowed.";
            } elseif ($file['size'] > 5 * 1024 * 1024) {
                $error_msg = "File size exceeds the 5MB limit.";
            } else {
                $upload_dir = 'uploads/payment_proofs/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                $new_filename = 'proof_' . $student_id . '_' . time() . '_' . rand(1000, 9999) . '.' . $file_ext;
                $target_path = $upload_dir . $new_filename;

                if (move_uploaded_file($file['tmp_name'], $target_path)) {
                    $proof_path = $target_path;
                } else {
                    $error_msg = "Failed to upload payment proof. Please try again.";
                }
            }
        }

        if (empty($error_msg)) {
            $err = null;
            $sub_id = recordFeePaymentSubmission($conn, [
                'student_id' => $student_id,
                'months' => $selected_months,
                'amount_submitted' => $pay_amount,
                'payment_date' => $pay_date,
                'payment_mode' => $pay_mode,
                'transaction_reference' => $pay_ref,
                'proof_path' => $proof_path,
                'submitted_by' => 'Student'
            ], $err);

            if ($sub_id) {
                $success_msg = "Your payment of ₹" . number_format($pay_amount, 2) . " (Submission Reference #{$sub_id}) has been submitted successfully! It is now awaiting Admin approval. You will receive a notification and official receipt once approved.";
            } else {
                $error_msg = $err ?: "Failed to submit fee payment. Please try again.";
            }
        }
    }
}

// Fetch current 12-month schedule (ALWAYS January to December)
$schedule = getStudent12MonthSchedule($conn, $student_id);

include 'includes/header-2.php';
?>

<div class="container py-4">
    <!-- Breadcrumb & Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-primary mb-1"><i class="bi bi-credit-card-2-front me-2"></i>Hostel Fee Payment Portal</h3>
            <p class="text-muted mb-0">Select unpaid months, enter payment details, and submit for Admin approval.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="student-invoices.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                <i class="bi bi-clock-history me-1"></i> Payment History & Receipts
            </a>
            <a href="students-dashboard.php" class="btn btn-secondary btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (!empty($success_msg)): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm rounded-4 border-0 p-4 mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="bi bi-check-circle-fill text-success fs-2 me-3"></i>
                <div>
                    <h5 class="fw-bold mb-1 text-success">Payment Submitted Successfully!</h5>
                    <p class="mb-0"><?= htmlspecialchars($success_msg) ?></p>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error_msg)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm rounded-4 border-0 p-3 mb-4" role="alert">
            <div class="d-flex align-items-center">
                <i class="bi bi-exclamation-triangle-fill text-danger fs-3 me-3"></i>
                <div>
                    <strong class="d-block">Submission Error</strong>
                    <span><?= htmlspecialchars($error_msg) ?></span>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Overview Cards Row -->
    <div class="row g-3 mb-4">
        <!-- Monthly Hostel Fee Card -->
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm rounded-4" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color:#fff;">
                <div class="card-body p-4 position-relative">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="badge bg-white text-primary fw-bold text-uppercase px-2 py-1">Monthly Hostel Fee (₹/Month)</span>
                        <i class="bi bi-info-circle-fill text-white-50" data-bs-toggle="tooltip" title="This is the student's fixed hostel charge for one month. Paid and pending amounts are shown separately."></i>
                    </div>
                    <h2 class="display-6 fw-bold mb-1">₹ <?= number_format($monthly_fee, 2) ?></h2>
                    <small class="text-white-50 d-block mb-2">Fixed monthly hostel charge</small>
                    <div class="p-2 rounded-3 bg-white bg-opacity-10 small">
                        <i class="bi bi-info-circle me-1"></i>
                        This is the student's fixed hostel charge for one month. Paid and pending amounts are shown separately.
                    </div>
                </div>
            </div>
        </div>

        <!-- Student Room & Bed Info -->
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm rounded-4 bg-white">
                <div class="card-body p-4">
                    <span class="badge bg-secondary-subtle text-secondary fw-bold text-uppercase px-2 py-1 mb-2">Allotted Accommodation</span>
                    <h4 class="fw-bold text-dark mb-1">Room <?= htmlspecialchars($student['room_no'] ?: 'N/A') ?></h4>
                    <p class="text-muted mb-2">Bed No: <strong class="text-primary"><?= htmlspecialchars($student['bed_no'] ?: 'N/A') ?></strong></p>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between text-muted small">
                        <span>Student: <strong><?= htmlspecialchars($student['full_name']) ?></strong></span>
                        <span>App ID: <strong><?= htmlspecialchars($student['application_no'] ?: '-') ?></strong></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment Instructions Card -->
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm rounded-4 bg-white border-start border-4 border-info">
                <div class="card-body p-4">
                    <span class="badge bg-info-subtle text-info fw-bold text-uppercase px-2 py-1 mb-2">How It Works</span>
                    <ul class="list-unstyled small mb-0 text-muted">
                        <li class="mb-1"><i class="bi bi-check-circle text-success me-1"></i> 1. Select unpaid months below.</li>
                        <li class="mb-1"><i class="bi bi-check-circle text-success me-1"></i> 2. Complete payment via UPI / Bank / Cash.</li>
                        <li class="mb-1"><i class="bi bi-check-circle text-success me-1"></i> 3. Upload screenshot/receipt & submit.</li>
                        <li><i class="bi bi-check-circle text-success me-1"></i> 4. Admin verifies & approves receipt.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Submission Form Starts -->
    <form method="POST" action="student-fee-payment.php" enctype="multipart/form-data" id="feePaymentForm">
        <!-- 12-Month Billing Schedule Selection Section -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3 border-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold mb-0 text-dark">
                            <i class="bi bi-calendar3 me-2 text-primary"></i>12-Month Billing Schedule (January – December)
                        </h5>
                        <small class="text-muted">Check one or multiple unpaid/rejected months to combine payment.</small>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1"><i class="bi bi-check-circle me-1"></i>Paid</span>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1"><i class="bi bi-hourglass-split me-1"></i>Pending</span>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1"><i class="bi bi-x-circle me-1"></i>Rejected</span>
                        <span class="badge bg-light text-dark border px-2 py-1">Unpaid</span>
                    </div>
                </div>
            </div>
            <div class="card-body p-4 pt-1">
                <?php if (empty($schedule)): ?>
                    <div class="alert alert-info rounded-3">No billing schedule found. Please contact hostel administration.</div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($schedule as $m): 
                            $m_id = (int)$m['id'];
                            $m_status = strtolower($m['status'] ?? 'unpaid');
                            $m_fee = (float)($m['fee_amount'] ?? $monthly_fee);
                            $m_name_year = date('F Y', strtotime($m['cycle_start_date']));
                            $m_period = formatUIDate($m['cycle_start_date']) . ' – ' . formatUIDate($m['cycle_end_date']);
                            $m_due = !empty($m['due_date']) ? formatUIDate($m['due_date']) : '-';
                            $is_overdue = !empty($m['due_date']) && ($m['due_date'] < date('Y-m-d')) && in_array($m_status, ['unpaid', 'rejected']);

                            $card_border = 'border';
                            $card_bg = 'bg-white';
                            $can_select = false;
                            $badge_html = '';

                            if ($m_status === 'paid') {
                                $card_border = 'border-success border-2';
                                $card_bg = 'bg-success-subtle bg-opacity-25';
                                $badge_html = '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>PAID</span>';
                            } elseif ($m_status === 'submitted') {
                                $card_border = 'border-warning border-2';
                                $card_bg = 'bg-warning-subtle bg-opacity-25';
                                $badge_html = '<span class="badge bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Awaiting Approval</span>';
                            } elseif ($m_status === 'rejected') {
                                $card_border = 'border-danger border-2';
                                $card_bg = 'bg-danger-subtle bg-opacity-25';
                                $badge_html = '<span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>REJECTED</span>';
                                $can_select = true;
                            } else { // unpaid
                                if ($is_overdue) {
                                    $card_border = 'border-danger';
                                    $badge_html = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">OVERDUE</span>';
                                } else {
                                    $badge_html = '<span class="badge bg-light text-dark border">UNPAID</span>';
                                }
                                $can_select = true;
                            }
                        ?>
                            <div class="col-md-4 col-sm-6">
                                <div class="card h-100 rounded-3 shadow-sm <?= $card_border ?> <?= $card_bg ?> p-3 position-relative schedule-card" data-id="<?= $m_id ?>" data-amount="<?= $m_fee ?>" data-label="<?= htmlspecialchars($m_name_year) ?>" style="transition: all 0.2s;">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($m_name_year) ?></h6>
                                            <small class="text-muted d-block" style="font-size: 0.8rem;"><?= $m_period ?></small>
                                        </div>
                                        <div><?= $badge_html ?></div>
                                    </div>

                                    <div class="d-flex justify-content-between align-items-end mt-2">
                                        <div>
                                            <span class="fs-5 fw-bold text-dark">₹ <?= number_format($m_fee, 2) ?></span>
                                            <small class="text-muted d-block" style="font-size: 0.75rem;">Due: <?= $m_due ?></small>
                                        </div>

                                        <?php if ($can_select): ?>
                                            <div class="form-check m-0">
                                                <input class="form-check-input month-checkbox" type="checkbox" name="months[]" value="<?= $m_id ?>" id="month_chk_<?= $m_id ?>" data-amount="<?= $m_fee ?>" data-label="<?= htmlspecialchars($m_name_year) ?>" style="transform: scale(1.3); cursor: pointer;">
                                                <label class="form-check-label visually-hidden" for="month_chk_<?= $m_id ?>">Select</label>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small"><i class="bi bi-lock-fill"></i> Locked</span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($m_status === 'rejected' && !empty($m['notes'])): ?>
                                        <div class="mt-2 p-2 rounded bg-danger bg-opacity-10 text-danger small">
                                            <i class="bi bi-exclamation-circle me-1"></i><strong>Admin Note:</strong> <?= htmlspecialchars($m['notes']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Payment Details & Submission Form -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-white py-3 border-0">
                <h5 class="fw-bold mb-0 text-dark">
                    <i class="bi bi-wallet2 me-2 text-primary"></i>Payment Details & Proof
                </h5>
            </div>
            <div class="card-body p-4 pt-1">
                <div class="row g-4">
                    <!-- Selected Months & Total Display -->
                    <div class="col-lg-6">
                        <div class="p-4 rounded-4 bg-light border h-100">
                            <h6 class="fw-bold text-dark mb-3">Selected Months Summary</h6>
                            <div id="noSelectionNotice" class="text-muted py-3">
                                <i class="bi bi-hand-index-thumb me-1"></i>Please check at least one month above to calculate payment total.
                            </div>
                            <div id="selectionSummary" class="d-none">
                                <div class="mb-3">
                                    <label class="text-muted small fw-semibold">Months Included:</label>
                                    <div class="fw-semibold text-primary" id="selectedMonthsList">-</div>
                                </div>
                                <div class="mb-3">
                                    <label class="text-muted small fw-semibold">Total Calculated Fee:</label>
                                    <div class="display-6 fw-bold text-success" id="totalAmountDisplay">₹ 0.00</div>
                                </div>
                                <div class="text-muted small" id="amountWordsDisplay">Rupees Zero only</div>
                            </div>

                            <!-- Hostel Bank & UPI Details for Student Transfer -->
                            <hr class="my-4">
                            <h6 class="fw-bold text-dark mb-2"><i class="bi bi-bank me-1 text-primary"></i>Hostel Bank & UPI Details</h6>
                            <div class="small bg-white p-3 rounded-3 border">
                                <div><strong>Bank:</strong> Axis Bank Ltd</div>
                                <div><strong>A/c No:</strong> 912010001863465</div>
                                <div><strong>IFSC:</strong> UTIB0000750</div>
                                <div><strong>Branch:</strong> CIDCO, Aurangabad</div>
                                <div><strong>UPI ID:</strong> <span class="badge bg-primary text-white">9423204077@ybl</span></div>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Input Fields -->
                    <div class="col-lg-6">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-semibold">Payment Amount (₹) <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white fw-bold">₹</span>
                                    <input type="number" step="0.01" class="form-control form-control-lg fw-bold text-success" name="amount_submitted" id="amount_input" placeholder="0.00" required readonly>
                                </div>
                                <small class="text-muted">Auto-filled based on selected billing month(s).</small>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Payment Mode <span class="text-danger">*</span></label>
                                <select name="payment_mode" id="payment_mode" class="form-select" required>
                                    <option value="UPI" selected>UPI (GPay / PhonePe / Paytm)</option>
                                    <option value="Bank Transfer">Bank Transfer (NEFT / IMPS / RTGS)</option>
                                    <option value="Cash">Cash (Paid at Hostel Office)</option>
                                    <option value="Card">Debit / Credit Card</option>
                                    <option value="Cheque">Cheque / DD</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Payment Date <span class="text-danger">*</span></label>
                                <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Transaction Reference / UTR Number</label>
                                <input type="text" name="transaction_reference" class="form-control" placeholder="e.g. 12-digit UPI UTR, Bank Ref No, or Cash Receipt No" id="txn_ref">
                                <small class="text-muted">Required for UPI and Bank Transfers to verify payment.</small>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Upload Payment Proof (Screenshot / Slip / PDF)</label>
                                <input type="file" name="payment_proof" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                                <small class="text-muted">Accepted formats: JPG, PNG, PDF (Max 5MB).</small>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Student Remarks (Optional)</label>
                                <textarea name="remarks" class="form-control" rows="2" placeholder="Any additional note or transaction detail..."></textarea>
                            </div>

                            <div class="col-12 pt-2">
                                <button type="submit" name="submit_payment" id="btnSubmitPayment" class="btn btn-primary btn-lg w-100 rounded-pill fw-bold shadow-sm" disabled>
                                    <i class="bi bi-send-check me-2"></i>Submit Fee Payment for Admin Approval
                                </button>
                                <div class="text-center text-muted small mt-2">
                                    <i class="bi bi-shield-check text-success me-1"></i>Official receipt will be issued immediately upon Admin verification.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.month-checkbox');
    const amountInput = document.getElementById('amount_input');
    const totalDisplay = document.getElementById('totalAmountDisplay');
    const wordsDisplay = document.getElementById('amountWordsDisplay');
    const monthsList = document.getElementById('selectedMonthsList');
    const noSelectionNotice = document.getElementById('noSelectionNotice');
    const selectionSummary = document.getElementById('selectionSummary');
    const submitBtn = document.getElementById('btnSubmitPayment');

    function calculateTotal() {
        let total = 0;
        let selectedMonths = [];

        checkboxes.forEach(chk => {
            if (chk.checked) {
                total += parseFloat(chk.getAttribute('data-amount') || 0);
                selectedMonths.push(chk.getAttribute('data-label'));
                // Highlight card
                chk.closest('.schedule-card').classList.add('border-primary');
            } else {
                chk.closest('.schedule-card').classList.remove('border-primary');
            }
        });

        if (selectedMonths.length > 0) {
            noSelectionNotice.classList.add('d-none');
            selectionSummary.classList.remove('d-none');
            monthsList.textContent = selectedMonths.join(', ');
            totalDisplay.textContent = '₹ ' + total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            amountInput.value = total.toFixed(2);
            submitBtn.removeAttribute('disabled');

            // Quick words representation
            wordsDisplay.textContent = 'Total payable for ' + selectedMonths.length + ' month(s): ₹ ' + total.toFixed(2);
        } else {
            noSelectionNotice.classList.remove('d-none');
            selectionSummary.classList.add('d-none');
            totalDisplay.textContent = '₹ 0.00';
            amountInput.value = '';
            submitBtn.setAttribute('disabled', 'disabled');
        }
    }

    checkboxes.forEach(chk => {
        chk.addEventListener('change', calculateTotal);
    });

    // Make clicking on card toggle checkbox if selectable
    document.querySelectorAll('.schedule-card').forEach(card => {
        card.addEventListener('click', function(e) {
            if (e.target.tagName.toLowerCase() === 'input' || e.target.tagName.toLowerCase() === 'label') return;
            const chk = this.querySelector('.month-checkbox');
            if (chk) {
                chk.checked = !chk.checked;
                calculateTotal();
            }
        });
    });

    // Form submission validation
    document.getElementById('feePaymentForm').addEventListener('submit', function(e) {
        let anyChecked = false;
        checkboxes.forEach(c => { if (c.checked) anyChecked = true; });
        if (!anyChecked) {
            e.preventDefault();
            alert('Please select at least one billing month.');
            return false;
        }

        const mode = document.getElementById('payment_mode').value;
        const ref = document.getElementById('txn_ref').value.trim();
        if ((mode === 'UPI' || mode === 'Bank Transfer') && ref === '') {
            if (!confirm('You selected ' + mode + ' but did not enter a Transaction Reference / UTR Number. Do you want to submit anyway?')) {
                e.preventDefault();
                document.getElementById('txn_ref').focus();
                return false;
            }
        }
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Submitting...';
        submitBtn.setAttribute('disabled', 'disabled');
    });
});
</script>

<?php include 'includes/footer.php'; ?>
