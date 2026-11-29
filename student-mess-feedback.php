<?php
session_start();
include 'includes/config.php'; 

// Redirect if not logged in as a student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: student-login.php");
    exit();
}

$page_title = "Mess Feedback | Dnyanashree Girls Hostel";
$student_user_id = $_SESSION['user_id'];
$student_id = 0;

// Fetch student ID (students.id)
$profile_sql = "SELECT id FROM students WHERE user_id = ?"; 
$stmt_profile = $conn->prepare($profile_sql);

if ($stmt_profile && $stmt_profile->bind_param("i", $student_user_id) && $stmt_profile->execute()) {
    $profile_result = $stmt_profile->get_result();
    $profile = $profile_result->fetch_assoc();
    $student_id = $profile['id'] ?? 0;
    $stmt_profile->close();
} 

$message = "";
$message_type = "";

// Fetch active mess allocation
$allocation_id = 0;
if ($student_id > 0) {
    $alloc_sql = "SELECT id FROM mess_allocations WHERE student_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1";
    $stmt_alloc = $conn->prepare($alloc_sql);
    if ($stmt_alloc && $stmt_alloc->bind_param("i", $student_id) && $stmt_alloc->execute()) {
        $alloc_result = $stmt_alloc->get_result();
        $allocation_id = $alloc_result->fetch_assoc()['id'] ?? 0;
        $stmt_alloc->close();
    }
}

// Handle feedback update
if ($_SERVER["REQUEST_METHOD"] == "POST" && $allocation_id > 0) {
    $rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
    $feedback_text = trim($_POST['feedback_text']);
    
    if ($rating < 1 || $rating > 5) {
        $message = "Please select a valid rating between 1 and 5 stars.";
        $message_type = "danger";
    } else {
        $update_sql = "UPDATE mess_allocations SET rating = ?, feedback_text = ? WHERE id = ?";
        $stmt_update = $conn->prepare($update_sql);
        
        if ($stmt_update) {
            $stmt_update->bind_param("isi", $rating, $feedback_text, $allocation_id);
            
            if ($stmt_update->execute()) {
                $message = "Thank you! Your feedback has been updated successfully for your current mess allocation.";
                $message_type = "success";
            } else {
                $message = "Error updating feedback: " . $stmt_update->error;
                $message_type = "danger";
            }
            $stmt_update->close();
        } else {
             $message = "Database error preparing statement.";
             $message_type = "danger";
        }
    }
}

include 'includes/header-2.php'; 
?>

<!-- ✅ Responsive & clean layout styling -->
<style>
html, body {
    height: 100%;
    margin: 0;
}

.page-wrapper {
    display: flex;
    flex-direction: column;
    min-height: 100vh;
    background-color: #f8f9fa;
}

.main-content {
    flex: 1;
    margin-top: 40px; /* top gap from header */
    padding: 20px 15px;
}

.card {
    border-radius: 12px;
}

.card-header {
    font-weight: 600;
    font-size: 1.1rem;
}

.star-icon {
    cursor: pointer;
    transition: transform 0.15s ease;
}

.star-icon:hover {
    transform: scale(1.2);
}

@media (max-width: 768px) {
    h2 {
        font-size: 1.5rem;
    }

    .card-body {
        padding: 1rem;
    }

    .btn {
        font-size: 0.9rem;
    }
}

@media (max-width: 480px) {
    .main-content {
        margin-top: 70px;
        padding: 15px 10px;
    }
}
</style>

<div class="page-wrapper">
    <div class="main-content">
        <div class="container-fluid">
            <h2 class="mb-4 text-center text-primary">Mess Feedback Form 📝</h2>
            
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($student_id == 0 || $allocation_id == 0): ?>
                <div class="alert alert-danger text-center">
                    ⚠️ You do not have an active mess allocation or your profile could not be found. Feedback cannot be submitted.
                </div>
            <?php else: ?>
                <div class="card shadow-sm mb-4 mx-auto" style="max-width: 650px;">
                    <div class="card-header bg-primary text-white text-center">
                        Share Your Experience (Allocation ID: <?= $allocation_id ?>)
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            
                            <div class="mb-4 text-center">
                                <label class="form-label d-block mb-2">
                                    Overall Rating for Mess Service <span class="text-danger">*</span>
                                </label>
                                <div id="star-rating" class="d-flex justify-content-center gap-2 fs-3 text-warning">
                                    <i class="bi bi-star star-icon" data-rating="1"></i>
                                    <i class="bi bi-star star-icon" data-rating="2"></i>
                                    <i class="bi bi-star star-icon" data-rating="3"></i>
                                    <i class="bi bi-star star-icon" data-rating="4"></i>
                                    <i class="bi bi-star star-icon" data-rating="5"></i>
                                </div>
                                <input type="hidden" name="rating" id="rating-input" required value="">
                            </div>

                            <div class="mb-4">
                                <label for="feedback_text" class="form-label">Detailed Feedback (Optional)</label>
                                <textarea class="form-control" name="feedback_text" id="feedback_text" rows="4"
                                    placeholder="Mention what you liked or what needs improvement (e.g., taste, hygiene, variety, service)."></textarea>
                            </div>
                            
                            <button type="submit" class="btn btn-success w-100">
                                <i class="bi bi-send-fill"></i> Submit Feedback
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="text-center">
                <a href="students-dashboard.php" class="btn btn-outline-secondary mt-3">
                    ← Back to Dashboard
                </a>
            </div>

        </div>
    </div>

    <?php include 'includes/footer.php'; ?>
</div>

<!-- ✅ Star Rating JS -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const starContainer = document.getElementById('star-rating');
    const starIcons = starContainer.querySelectorAll('.star-icon');
    const ratingInput = document.getElementById('rating-input');

    starIcons.forEach(star => {
        star.addEventListener('click', function() {
            const currentRating = parseInt(this.getAttribute('data-rating'));
            ratingInput.value = currentRating;
            updateStars(currentRating);
        });

        star.addEventListener('mouseover', function() {
            const hoverRating = parseInt(this.getAttribute('data-rating'));
            updateStars(hoverRating, true);
        });

        starContainer.addEventListener('mouseleave', function() {
            updateStars(parseInt(ratingInput.value));
        });
    });

    function updateStars(rating) {
        starIcons.forEach(star => {
            const starValue = parseInt(star.getAttribute('data-rating'));
            if (starValue <= rating) {
                star.classList.remove('bi-star');
                star.classList.add('bi-star-fill');
            } else {
                star.classList.remove('bi-star-fill');
                star.classList.add('bi-star');
            }
        });
    }

    updateStars(parseInt(ratingInput.value));
});
</script>
