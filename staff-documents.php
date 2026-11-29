<?php
session_start();
include 'includes/config.php';

// 🔒 Access Control
$allowed_roles = ['admin', 'superadmin', 'warden'];
if (!isset($_SESSION['ADMIN_ROLE']) || !in_array(strtolower($_SESSION['ADMIN_ROLE']), $allowed_roles)) {
    header("Location: staff-login.php");
    exit();
}

$page_title = "Staff Documents & Records | Dnyanashree Girls Hostel";
include 'includes/header.php';

$success = $error = "";

// 📂 Upload Directory
$upload_dir = __DIR__ . "/uploads/staff_docs/";
if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

// 📤 Handle Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['doc_file'])) {
    $staff_id  = intval($_POST['staff_id'] ?? 0);
    $doc_type  = trim($_POST['doc_type'] ?? '');
    $file      = $_FILES['doc_file'];

    if ($staff_id <= 0 || $doc_type === '' || $file['error'] !== UPLOAD_ERR_OK) {
        $error = "Please fill all fields correctly and choose a valid file.";
    } else {
        $allowed_ext = ['pdf','jpg','jpeg','png'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed_ext)) {
            $error = "Invalid file type. Only PDF, JPG, PNG allowed.";
        } else {
            $new_name = "STAFF_" . $staff_id . "_" . time() . "." . $ext;
            $target_path = $upload_dir . $new_name;

            if (move_uploaded_file($file['tmp_name'], $target_path)) {
                $stmt = $conn->prepare("
                    INSERT INTO staff_documents (staff_id, doc_type, file_name, uploaded_by, uploaded_at)
                    VALUES (?, ?, ?, ?, NOW())
                ");
                $uploaded_by = $_SESSION['ADMIN_ID'];
                $stmt->bind_param("issi", $staff_id, $doc_type, $new_name, $uploaded_by);
                if ($stmt->execute()) {
                    $success = "✅ Document uploaded successfully!";
                } else {
                    $error = "Database error: failed to save record.";
                    unlink($target_path);
                }
                $stmt->close();
            } else {
                $error = "❌ Failed to upload file. Check folder permissions.";
            }
        }
    }
}

// Fetch staff list
$staff_list = [];
$res = $conn->query("SELECT id, name, designation FROM hostel_staff WHERE status='Active' ORDER BY name ASC");
if ($res) while ($row = $res->fetch_assoc()) $staff_list[] = $row;

// Fetch documents
$docs = [];
$res_docs = $conn->query("
    SELECT sd.*, hs.name AS staff_name, hs.designation
    FROM staff_documents sd
    JOIN hostel_staff hs ON sd.staff_id = hs.id
    ORDER BY sd.uploaded_at DESC
    LIMIT 50
");
if ($res_docs) while ($r = $res_docs->fetch_assoc()) $docs[] = $r;
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 col-md-10 ms-sm-auto px-md-4 main-content">

            <!-- Welcome Card -->
            <div class="welcome-card">
                <h2>Staff Documents & Records <i class="bi bi-file-earmark-lock-fill"></i></h2>
                <p class="text-muted">Manage identity proofs, contracts, and other employment records securely.</p>
            </div>

            <!-- Alerts -->
            <?php if ($success): ?>
                <div class="alert alert-success"><?= $success ?></div>
            <?php elseif ($error): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <!-- Card for Upload & Table -->
            <div class="card shadow-sm p-4 mt-3">

                <!-- Upload Form -->
                <h4>Upload Document</h4>
                <form method="POST" enctype="multipart/form-data" class="mb-5">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Select Staff Member <span class="text-danger">*</span></label>
                            <select class="form-select" name="staff_id" required>
                                <option value="">--- Select Staff ---</option>
                                <?php foreach($staff_list as $st): ?>
                                    <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['name']) ?> (<?= htmlspecialchars($st['designation']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Document Type <span class="text-danger">*</span></label>
                            <select class="form-select" name="doc_type" required>
                                <option value="">--- Select Type ---</option>
                                <option value="id_proof">Aadhaar / PAN Card</option>
                                <option value="contract">Employment Contract</option>
                                <option value="address_proof">Address Proof</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Choose File <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" name="doc_file" required>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary btn-lg mt-2">
                                <i class="bi bi-cloud-arrow-up"></i> Upload Document
                            </button>
                        </div>
                    </div>
                </form>

                <hr>

                <!-- Stored Documents Table -->
                <h4>Stored Documents (Recent)</h4>
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Staff Name</th>
                                <th>Document Type</th>
                                <th>Uploaded Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($docs)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted">No documents found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach($docs as $d): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($d['staff_name']) ?> (<?= htmlspecialchars($d['designation']) ?>)</td>
                                        <td><?= ucfirst(str_replace('_',' ',htmlspecialchars($d['doc_type']))) ?></td>
                                        <td><?= date('d-M-Y H:i', strtotime($d['uploaded_at'])) ?></td>
                                        <td>
                                            <a href="uploads/staff_docs/<?= urlencode($d['file_name']) ?>" target="_blank" class="btn btn-sm btn-info me-2">
                                                <i class="bi bi-download"></i> View / Download
                                            </a>
                                            <a href="staff-doc-delete.php?id=<?= $d['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this document?');">
                                                <i class="bi bi-trash"></i> Delete
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </main>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<?php include 'includes/footer.php'; ?>
