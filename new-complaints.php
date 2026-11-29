<?php
session_start();
include 'includes/config.php';

// ✅ Allowed roles for this page
$allowed_roles = ['student', 'admin', 'superadmin', 'warden'];

if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], $allowed_roles)) {
    header("Location: login.php");
    exit();
}

$user_role = $_SESSION['user_role'];
$student_id = ($user_role === 'student') ? $_SESSION['user_id'] : null;
$msg = '';

if($_SERVER['REQUEST_METHOD']=='POST' && isset($_POST['complaint'])){
    $complaint = $conn->real_escape_string($_POST['complaint']);
    $submit_student_id = ($user_role=='admin') ? intval($_POST['student_id']) : $student_id;
    $conn->query("INSERT INTO student_complaints (student_id, complaint) VALUES ($submit_student_id, '$complaint')");
    $msg = "✅ Complaint submitted successfully!";
}

// Fetch complaints
if($user_role=='student'){
    $complaints = $conn->query("SELECT * FROM student_complaints WHERE student_id=$student_id ORDER BY created_at DESC");
}else{
    // Only today's complaints for admin
    $today = date('Y-m-d');
    $complaints = $conn->query("
        SELECT sc.*, s.full_name 
        FROM student_complaints sc
        JOIN students s ON sc.student_id = s.id
        WHERE DATE(sc.created_at) = '$today'
        ORDER BY sc.created_at DESC
    ");
}

// Fetch students for admin dropdown
$students_data = [];
if($user_role=='admin'){
    $res = $conn->query("SELECT id, full_name FROM students ORDER BY full_name");
    while($r=$res->fetch_assoc()) $students_data[] = $r;
}
?>

<?php include 'includes/header.php'; ?>

<style>
/* Dashboard Layout */
.container-fluid { padding: 24px; }
.main-content { margin-left: 250px; padding: 20px; }

/* Welcome Card */
.welcome-card {
    background: rgba(0,0,0,0.03);
    padding: 20px;
    border-radius: 12px;
    margin-bottom: 24px;
}
.welcome-card h2 { margin-bottom:8px; font-size:1.5rem; }
.welcome-card p { color: rgba(0,0,0,0.65); font-size:1rem; }

/* Card Styling */
.card { border-radius:12px; box-shadow:0 6px 18px rgba(0,0,0,0.08); transition: transform 0.25s, box-shadow 0.25s; margin-bottom:24px; }
.card:hover { transform: translateY(-6px); box-shadow:0 10px 24px rgba(0,0,0,0.12); }
.card-body h4 { margin-bottom: 16px; }

/* Complaint List */
.complaint-item { border:1px solid #ddd; border-radius:10px; padding:14px; margin-bottom:12px; background:#fff; }
.complaint-item strong { display:block; margin-bottom:4px; font-weight:600; }
.complaint-item small { color: #666; }

/* Form Elements */
.form-control, .form-select { border-radius:8px; }

/* Dashboard Cards Grid */
.cards-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 24px;
}

/* Footer */
.footer { text-align:center; padding:16px; font-size:0.9rem; color:#555; background:#f8f9fa; border-top:1px solid #ddd; margin-top:24px; }

/* Scrollable complaint list */
.card-body > div { max-height: 400px; overflow-y:auto; }

/* Responsive Adjustments */
@media(max-width:991px){
    .main-content { margin-left: 0; padding: 15px; }
    .welcome-card h2 { font-size:1.3rem; }
    .welcome-card p { font-size:0.95rem; }
}
@media(max-width:576px){
    .cards-row { grid-template-columns: 1fr; gap:16px; }
    .card-body h4 { font-size:1rem; }
    .complaint-item { padding:10px; }
}
</style>

<div class="main-content">
    <div class="cards-row">
        <!-- Complaint Form Card -->
        <div class="card">
            <div class="card-body">
                <h4>Submit a Complaint</h4>
                <?php if($msg != ''): ?>
                    <div class="alert alert-success"><?= $msg ?></div>
                <?php endif; ?>

                <form method="post">
                    <?php if($user_role=='admin'): ?>
                        <div class="mb-3">
                            <label for="student_id" class="form-label">Select Student</label>
                            <select name="student_id" id="student_id" class="form-select" required>
                                <option value="">-- Select Student --</option>
                                <?php foreach($students_data as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="complaint" class="form-label">Complaint</label>
                        <textarea name="complaint" id="complaint" class="form-control" rows="4" required></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-pencil-square me-1"></i> Submit Complaint</button>
                </form>
            </div>
        </div>

        <!-- Complaints List Card -->
        <div class="card">
            <div class="card-body">
                <h4><?= $user_role=='admin' ? "Today's Complaints" : 'Your Complaints' ?></h4>
                <div>
                    <?php
                    if($complaints->num_rows > 0){
                        while($c = $complaints->fetch_assoc()){
                            echo "<div class='complaint-item'>";
                            if($user_role=='admin') echo "<strong>Student: ".htmlspecialchars($c['full_name'])."</strong>";
                            echo "<strong>Status: ".ucfirst($c['status'])."</strong>";
                            echo "<p>".htmlspecialchars($c['complaint'])."</p>";
                            echo "<small>Submitted: {$c['created_at']}</small>";
                            echo "</div>";
                        }
                    } else {
                        echo "<p>No complaints submitted yet.</p>";
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<?php include 'includes/footer.php'; ?>
