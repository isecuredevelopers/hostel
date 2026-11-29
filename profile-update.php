<?php
session_start();
include 'includes/config.php';

// 🛑 Access control
if(!isset($_SESSION['ADMIN_ID'])){
    header("Location: staff-login.php");
    exit();
}

$page_title = "Student Profile Update | Dnyanashree Girls Hostel";
include 'includes/header.php';

// --- Handle Form Submission ---
if(isset($_POST['update_profile'])){
    $student_id = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);
    $full_name = trim($_POST['full_name']);
    $contact = trim($_POST['contact']);
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    $address = trim($_POST['address']);
    $guardian_name = trim($_POST['guardian_name']);
    $guardian_contact = trim($_POST['guardian_contact']);
    $college = trim($_POST['college']);
    $field = trim($_POST['field']);
    $visitor1_name = trim($_POST['visitor1_name']);
    $visitor1_relation = trim($_POST['visitor1_relation']);
    $visitor1_address = trim($_POST['visitor1_address']);
    $visitor2_name = trim($_POST['visitor2_name']);
    $visitor2_relation = trim($_POST['visitor2_relation']);
    $visitor2_address = trim($_POST['visitor2_address']);
    $visitor3_name = trim($_POST['visitor3_name']);
    $visitor3_relation = trim($_POST['visitor3_relation']);
    $visitor3_address = trim($_POST['visitor3_address']);

    $message = "";

    if ($student_id && $full_name) {
        $fields_sql = [];
        $params = [];
        $types = "";

        // --- Text fields ---
        $fields_sql[] = "full_name=?";
        $params[] = $full_name; $types .= "s";

        $fields_sql[] = "contact=?";
        $params[] = $contact; $types .= "s";

        $fields_sql[] = "email=?";
        $params[] = $email; $types .= "s";

        $fields_sql[] = "address=?";
        $params[] = $address; $types .= "s";

        $fields_sql[] = "guardian_name=?";
        $params[] = $guardian_name; $types .= "s";

        $fields_sql[] = "guardian_contact=?";
        $params[] = $guardian_contact; $types .= "s";

        $fields_sql[] = "college=?";
        $params[] = $college; $types .= "s";

        $fields_sql[] = "field=?";
        $params[] = $field; $types .= "s";

        $visitor_fields = [
            ['visitor1_name', $visitor1_name],
            ['visitor1_relation', $visitor1_relation],
            ['visitor1_address', $visitor1_address],
            ['visitor2_name', $visitor2_name],
            ['visitor2_relation', $visitor2_relation],
            ['visitor2_address', $visitor2_address],
            ['visitor3_name', $visitor3_name],
            ['visitor3_relation', $visitor3_relation],
            ['visitor3_address', $visitor3_address],
        ];

        foreach ($visitor_fields as $v) {
            $fields_sql[] = "{$v[0]}=?";
            $params[] = $v[1]; $types .= "s";
        }

        // --- File uploads ---
        $upload_fields = [
            'photo' => 'uploads/photos/',
            'guardian_photo' => 'uploads/guardian/',
            'father_photo' => 'uploads/father/',
            'aadhar_front' => 'uploads/aadhar/',
            'aadhar_back' => 'uploads/aadhar/',
            'signature' => 'uploads/signatures/',
            'admission_pdf' => 'uploads/admissions/'
        ];

        foreach($upload_fields as $field => $dir){
            if(isset($_FILES[$field]) && $_FILES[$field]['error'] == UPLOAD_ERR_OK){
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $file_name = $student_id . "_" . time() . "_" . basename($_FILES[$field]['name']);
                $target_file = $dir . $file_name;
                if (move_uploaded_file($_FILES[$field]['tmp_name'], $target_file)) {
                    $fields_sql[] = "$field=?";
                    $params[] = $target_file;
                    $types .= "s";
                }
            }
        }

        $sql = "UPDATE students SET " . implode(", ", $fields_sql) . " WHERE id=?";
        $params[] = $student_id;
        $types .= "i";

        $stmt = $conn->prepare($sql);
        $bind = [];
        $bind[] = $types;
        foreach ($params as $k => $v) $bind[] = &$params[$k];
        call_user_func_array([$stmt, 'bind_param'], $bind);

        if($stmt->execute()){
            $message = "✅ Profile updated successfully!";
        } else {
            $message = "❌ Update failed: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $message = "⚠️ Invalid data submitted.";
    }

    $_SESSION['flash_message'] = $message;
    header("Location: profile-update.php");
    exit();
}

// Fetch students for dropdown
$students = $conn->query("SELECT id, full_name FROM students ORDER BY full_name");
?>

<style>
.card { border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); padding: 20px; margin-bottom: 25px; background: #fff; }
.card h4 { font-weight:600; margin-bottom:15px; }
img.preview-img { max-width:120px; max-height:120px; border-radius:8px; object-fit:cover; border:1px solid #ccc; margin-bottom:6px; }
.file-label { font-weight:500; margin-top:10px; }
</style>

<div class="main-content">
<div class="container-fluid">
<div class="card shadow-sm">
    <h4>Update Student Profile</h4>

    <div class="mb-3">
        <label class="form-label">Select Student</label>
        <select id="student_select" class="form-select">
            <option value="">-- Select Student --</option>
            <?php if($students){ while($r=$students->fetch_assoc()): ?>
                <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['full_name']) ?></option>
            <?php endwhile; $students->free(); } ?>
        </select>
    </div>

    <form method="POST" id="profile_form" style="display:none;" enctype="multipart/form-data">
        <input type="hidden" name="student_id" id="student_id">
        <?php
        if(isset($_SESSION['flash_message'])){
            echo "<div class='alert alert-info'>".$_SESSION['flash_message']."</div>";
            unset($_SESSION['flash_message']);
        }
        ?>

        <div class="row g-3">
            <div class="col-md-4 col-12">
                <label class="file-label">Photo</label><br>
                <img id="photo_preview" class="preview-img" src="assets/img/default-avatar.png">
                <input type="file" name="photo" id="photo" class="form-control">
            </div>

            <div class="col-md-8 col-12">
                <label>Full Name</label>
                <input type="text" name="full_name" id="full_name" class="form-control" required>
            </div>

            <div class="col-md-6"><label>Contact</label><input type="text" name="contact" id="contact" class="form-control"></div>
            <div class="col-md-6"><label>Email</label><input type="email" name="email" id="email" class="form-control"></div>
            <div class="col-md-6"><label>Address</label><input type="text" name="address" id="address" class="form-control"></div>
            <div class="col-md-6"><label>Guardian Name</label><input type="text" name="guardian_name" id="guardian_name" class="form-control"></div>
            <div class="col-md-6"><label>Guardian Contact</label><input type="text" name="guardian_contact" id="guardian_contact" class="form-control"></div>
            <div class="col-md-6"><label>College</label><input type="text" name="college" id="college" class="form-control"></div>
            <div class="col-md-6"><label>Field</label><input type="text" name="field" id="field" class="form-control"></div>

            <h5 class="mt-3">Visitor Details</h5>
            <?php for($i=1;$i<=3;$i++): ?>
                <div class="col-md-4"><label>Visitor <?= $i ?> Name</label><input type="text" name="visitor<?= $i ?>_name" id="visitor<?= $i ?>_name" class="form-control"></div>
                <div class="col-md-4"><label>Visitor <?= $i ?> Relation</label><input type="text" name="visitor<?= $i ?>_relation" id="visitor<?= $i ?>_relation" class="form-control"></div>
                <div class="col-md-4"><label>Visitor <?= $i ?> Address</label><input type="text" name="visitor<?= $i ?>_address" id="visitor<?= $i ?>_address" class="form-control"></div>
            <?php endfor; ?>

            <h5 class="mt-4">Additional Documents</h5>
            <?php 
            $extraUploads = [
                'guardian_photo' => 'Guardian Photo',
                'father_photo' => 'Father Photo',
                'aadhar_front' => 'Aadhar Front',
                'aadhar_back' => 'Aadhar Back',
                'signature' => 'Signature',
                'admission_pdf' => 'Admission PDF'
            ];
            foreach($extraUploads as $key=>$label): ?>
                <div class="col-md-4 col-12">
                    <label class="file-label"><?= $label ?></label><br>
                    <img id="<?= $key ?>_preview" class="preview-img" src="assets/img/default-avatar.png">
                    <input type="file" name="<?= $key ?>" id="<?= $key ?>" class="form-control">
                </div>
            <?php endforeach; ?>

            <div class="col-12 text-end mt-3">
                <button type="submit" name="update_profile" class="btn btn-primary">Update Profile</button>
            </div>
        </div>
    </form>
</div>
</div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
// Fetch student info via AJAX
$('#student_select').on('change', function(){
    var student_id = $(this).val();
    $('.alert').remove();
    if(student_id){
        $.getJSON('fetch-student.php', {id: student_id}, function(data){
            if(data && data.id){
                $('#profile_form').slideDown();
                $('#student_id').val(data.id);
                $('#full_name').val(data.full_name);
                $('#contact').val(data.contact);
                $('#email').val(data.email);
                $('#address').val(data.address);
                $('#guardian_name').val(data.guardian_name);
                $('#guardian_contact').val(data.guardian_contact);
                $('#college').val(data.college);
                $('#field').val(data.field);
                for(let i=1;i<=3;i++){
                    $('#visitor'+i+'_name').val(data['visitor'+i+'_name'] || '');
                    $('#visitor'+i+'_relation').val(data['visitor'+i+'_relation'] || '');
                    $('#visitor'+i+'_address').val(data['visitor'+i+'_address'] || '');
                }
                const images = ['photo','guardian_photo','father_photo','aadhar_front','aadhar_back','signature','admission_pdf'];
                images.forEach(f=>{
                    $('#'+f+'_preview').attr('src', data[f] ? data[f] : 'assets/img/default-avatar.png');
                });
            } else {
                alert('Invalid student record.');
                $('#profile_form').hide();
            }
        }).fail(()=>alert('Error fetching student data.'));
    } else $('#profile_form').hide();
});

// Preview uploads live
$('input[type=file]').on('change', function(){
    const id = $(this).attr('id');
    if(this.files && this.files[0]){
        const reader = new FileReader();
        reader.onload = e => $('#'+id+'_preview').attr('src', e.target.result);
        reader.readAsDataURL(this.files[0]);
    }
});
</script>

<?php include 'includes/footer.php'; ?>
