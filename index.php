<?php
// =====================================================================
// === 1. PHP Backend Logic (Database Handling) ===
// =====================================================================

/**
 * !!! IMPORTANT !!!
 * This line includes the config file where the database connection ($conn) 
 * should be established and credentials should be defined.
 * Make sure the file exists at 'includes/config.php' and is configured correctly.
 */
include 'includes/config.php'; 

// --- Debugging Tip: Temporarily uncomment the next three lines if you still get HTTP 500 errors ---
// error_reporting(E_ALL); 
// ini_set('display_errors', 1);
// ------------------------------------------------------------------------------------------------

// Start database processing only if a POST request is received
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. Connection Check (Using $conn created in config.php)
    // The @ symbol in config.php suppresses direct error output, so we check here.
    if (!isset($conn) || $conn->connect_error) {
        // If connection failed or $conn was never set, show an error.
        echo "<script>alert('Error: Database connection failed. Please check includes/config.php credentials.');</script>";
    } else {
        
        // 2. Safely get form data
        $name = $_POST['name'] ?? '';
        $email = $_POST['email'] ?? '';
        $phone = $_POST['phone'] ?? '';
        $message = $_POST['message'] ?? '';
        
        $created_at = date('Y-m-d H:i:s'); // Uses timezone set in config.php

        // 3. SQL: Insert data using the established $conn
        $sql = "INSERT INTO enquiries (name, email, phone, message, created_at) VALUES (?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        
        // Bind parameters
        $stmt->bind_param("sssss", $name, $email, $phone, $message, $created_at);

        // 4. Execute the statement
        if ($stmt->execute()) {
            // Success: Show alert and redirect to prevent form resubmission
            echo "<script>
                    alert('Thank you for your enquiry! We will contact you soon.'); 
                    window.location.replace(window.location.pathname);
                  </script>";
            exit(); 
        } else {
            // Failure: Display error 
            echo "<script>alert('Error submitting enquiry: " . $stmt->error . "');</script>";
        }

        // Close statement and connection
        $stmt->close();
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dnyanashree | Secure Girls Hostel & Academic Coaching</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&family=Poppins:wght@400;500;700&display=swap" rel="stylesheet">
    
    <style>
        /* --- 1. Global Styles, Variables, and Reset --- */
        :root {
            --primary-color: #008080; /* Deep Teal */
            --accent-color: #FF7F50;  /* Soft Coral */
            --background-light: #F8FBFD; 
            --text-dark: #2C3E50;
            --font-heading: 'Poppins', sans-serif;
            --font-body: 'Montserrat', sans-serif;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: var(--font-body);
            color: var(--text-dark);
            background-color: white;
            line-height: 1.6;
        }

        .container {
            width: 90%;
            max-width: 1280px;
            margin: 0 auto;
        }

        h1, h2, h3 {
            font-family: var(--font-heading);
            color: var(--primary-color);
            font-weight: 700;
        }

        .section-title {
            text-align: center;
            font-size: 2.8em;
            margin-bottom: 50px;
            position: relative;
        }
        
        .section-title::after {
            content: '';
            display: block;
            width: 70px;
            height: 4px;
            background: var(--accent-color);
            margin: 10px auto 0;
            border-radius: 2px;
        }

        /* --- 2. Button & CTA Styles --- */
        .cta-button {
            display: inline-block;
            padding: 12px 28px;
            border-radius: 50px; /* Pill shape */
            text-decoration: none;
            font-weight: 600;
            font-family: var(--font-heading);
            transition: transform 0.3s ease, box-shadow 0.3s ease, background-color 0.3s;
            text-align: center;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }

        .cta-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.2);
        }

        .primary-btn {
            background-color: var(--accent-color);
            color: white;
        }
        .primary-btn:hover {
            background-color: #ff6e3c; 
        }

        .secondary-btn {
            background-color: var(--primary-color);
            color: white;
        }
        .secondary-btn:hover {
            background-color: #006666; 
        }

        /* Login Links inside Nav */
        .login-link {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
            padding: 8px 15px;
            border: 1px solid var(--primary-color);
            border-radius: 20px;
            margin-left: 10px;
            transition: all 0.2s;
            display: inline-block; /* Ensure it respects margin-left */
        }
        .login-link:hover {
            background-color: var(--primary-color);
            color: white;
        }

        /* --- 3. Header & Navigation --- */
        header {
            background-color: white;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.08);
            padding: 10px 0;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo-container {
            display: flex;
            align-items: center;
            gap: 10px; 
        }
        
        /* Updated Logo Image Styling */
        .logo-image {
            width: 70px; 
            height: 70px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%; 
            overflow: hidden;
        }
        .logo-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .logo-text {
            font-family: var(--font-heading);
            font-size: 1.3em; 
            color: var(--primary-color);
            font-weight: 700;
            line-height: 1.2;
        }
        
        /* Desktop Navigation */
        .desktop-nav a {
            color: var(--text-dark);
            text-decoration: none;
            margin-left: 25px;
            font-weight: 500;
            transition: color 0.2s ease;
            position: relative;
        }
        
        .desktop-nav a:hover {
            color: var(--accent-color);
        }

        /* Hamburger Icon */
        .hamburger-menu {
            font-size: 2em;
            cursor: pointer;
            display: none; 
            color: var(--primary-color);
            padding: 5px;
        }
        
        /* Mobile Menu (Responsive Slide-in) */
        .mobile-nav {
            position: fixed;
            top: 0;
            right: 0;
            width: 280px; 
            height: 100%;
            background-color: var(--primary-color);
            box-shadow: -5px 0 15px rgba(0, 0, 0, 0.2);
            transform: translateX(100%); 
            transition: transform 0.4s ease-in-out;
            z-index: 1001;
            padding-top: 80px;
        }

        .mobile-nav.open {
            transform: translateX(0); 
        }

        .mobile-nav .close-btn {
            position: absolute;
            top: 20px;
            right: 25px;
            font-size: 2em;
            color: white;
            cursor: pointer;
        }

        .mobile-nav .nav-link { 
            display: block;
            padding: 15px 25px;
            text-decoration: none;
            color: white;
            font-weight: 600;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            transition: background-color 0.2s;
        }

        .mobile-nav .nav-link:hover {
            background-color: rgba(255, 255, 255, 0.1);
        }

        /* Fix for mobile login links */
        .mobile-nav .login-btn-container {
            padding: 10px 25px; 
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }

        .mobile-nav .login-btn { 
            display: block; 
            width: 100%;
            padding: 12px;
            margin: 10px 0; 
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            font-family: var(--font-heading);
            transition: background-color 0.2s;
        }
        
        .mobile-nav .student-login-btn {
            background-color: var(--accent-color);
            color: white;
        }
        .mobile-nav .hostel-login-btn {
            background-color: white;
            color: var(--primary-color);
            border: 1px solid var(--primary-color);
        }

        .mobile-nav .primary-btn {
            margin: 20px 25px;
            text-align: center;
            display: block;
            width: calc(100% - 50px); 
        }

        /* Overlay to darken background when mobile menu is open */
        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            display: none;
        }


        /* --- 4. Hero Section --- */
        .hero-section {
            background-color: var(--background-light);
            padding: 100px 0;
            min-height: 650px;
            display: flex;
            align-items: center;
            position: relative;
        }

        .hero-content {
            z-index: 2;
            text-align: left;
            max-width: 600px;
        }

        .hero-content h1 {
            font-size: 3.8em;
            line-height: 1.1;
            margin-bottom: 20px;
            color: var(--text-dark);
        }
        
        .hero-content h1 span {
            color: var(--accent-color);
        }

        .hero-content p {
            font-size: 1.25em;
            margin-bottom: 40px;
            color: #555;
        }

        .secondary-cta {
            color: var(--primary-color);
            text-decoration: none;
            margin-left: 30px;
            font-weight: 600;
            transition: color 0.2s ease;
        }
        .secondary-cta:hover {
            color: var(--accent-color);
        }

        .hero-image-placeholder {
            position: absolute;
            top: 50%;
            right: 0;
            transform: translateY(-50%);
            width: 50%;
            height: 100%;
            background-color: #e6f7f7; 
            clip-path: polygon(20% 0, 100% 0, 100% 100%, 0% 100%);
            z-index: 1;
        }
        
        /* --- 5. Trust Bar (Simplified and Modern) --- */
        .trust-bar {
            background-color: white;
            padding: 30px 0;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            margin-bottom: 80px;
        }

        .trust-bar .container {
            display: flex;
            justify-content: space-around;
            flex-wrap: wrap;
            text-align: center;
        }

        .trust-item {
            font-weight: 600;
            color: var(--primary-color);
            flex-basis: 20%;
            padding: 10px;
            font-size: 1em;
            display: flex;
            align-items: center;
            gap: 8px;
            justify-content: center;
        }
        .trust-item span {
            font-size: 1.5em;
            color: var(--accent-color);
        }

        /* --- 6. Features & Academics (Grid Section) --- */
        .features-section, .academics-section {
            padding: 80px 0;
            background-color: var(--background-light);
        }
        .academics-section {
            background-color: white;
        }

        .bento-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 30px;
        }

        .bento-item {
            background-color: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            border-top: 5px solid var(--accent-color);
            transition: border-color 0.3s, transform 0.3s;
        }

        .bento-item:hover {
            transform: translateY(-5px);
            border-top-color: var(--primary-color);
        }

        .icon-box {
            font-size: 3em;
            margin-bottom: 15px;
            color: var(--accent-color);
        }

        .bento-item h3 {
            font-size: 1.8em;
            margin-bottom: 10px;
            color: var(--text-dark);
        }
        .bento-item h3 span {
             color: var(--primary-color);
        }

        /* UPDATED: Image Container and Image Sizing */
        .bento-img-container {
            /* This div wraps the image and ensures uniform size */
            height: 200px; /* Set a fixed height for all images */
            margin-top: 20px;
            border-radius: 8px;
            overflow: hidden; /* Important to clip the image to the border-radius */
        }
        
        .bento-item img {
            /* Apply styles to the image itself */
            width: 100%; 
            height: 100%;
            object-fit: cover; /* Ensures image covers the container without distortion (cropping may occur) */
            display: block;
            border-radius: 8px;
            transition: transform 0.5s ease;
        }
        
        .bento-item img:hover {
             transform: scale(1.05); /* Slight zoom on hover */
        }

        /* --- 7. Testimonials (Card Slider Look) --- */
        .testimonials-section {
            background: linear-gradient(135deg, var(--primary-color), #004d4d);
            padding: 100px 0;
            color: white;
            text-align: center;
            text-align: center;
        }

        .testimonials-section h2 {
            color: white;
        }

        .testimonial-grid {
            display: flex;
            gap: 30px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .testimonial-card {
            background-color: rgba(255, 255, 255, 0.1); 
            padding: 35px;
            border-radius: 12px;
            flex-basis: 45%;
            max-width: 550px;
            margin: 20px 0;
            text-align: left;
            border-left: 4px solid var(--accent-color);
        }

        .testimonial-card p {
            font-style: italic;
            margin-bottom: 15px;
        }

        .author {
            font-weight: 700;
            color: var(--accent-color);
        }

        .results-highlight {
            margin-top: 50px;
            font-size: 1.5em;
            font-family: var(--font-heading);
            font-weight: 700;
        }

        /* --- 8. Final CTA & Form (Contact Section) --- */
        .final-cta {
            background-color: var(--background-light);
            padding: 80px 0;
            text-align: center;
            color: var(--text-dark);
        }

        .final-cta h2 {
            font-size: 3em;
            margin-bottom: 20px;
        }

        .cta-subtitle {
            font-size: 1.1em;
            margin-bottom: 30px;
        }

        .lead-form {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            max-width: 650px;
            margin: 0 auto;
            margin-top: 30px; 
        }

        .lead-form input {
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #ccc;
            font-size: 1em;
            font-family: var(--font-body);
        }
        
        /* Textarea Styling for Message */
        .lead-form textarea {
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #ccc;
            font-size: 1em;
            font-family: var(--font-body);
            grid-column: 1 / -1; /* Full width */
            resize: vertical;
        }

        .lead-form button {
            grid-column: 1 / -1; /* Full width */
            margin-top: 10px;
        }


        /* --- 9. Footer --- */
        footer {
            background-color: var(--text-dark);
            color: white;
            padding: 40px 0 20px;
            font-size: 0.9em;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 40px;
        }

        .footer-col h3 {
            color: var(--accent-color);
            margin-bottom: 15px;
            font-size: 1.4em;
            font-family: var(--font-heading);
        }
        
        .footer-col p {
            margin-bottom: 10px;
        }

        .footer-col a {
            color: #ddd;
            text-decoration: none;
            display: block;
            margin-bottom: 8px;
            transition: color 0.2s ease;
        }

        .footer-col a:hover {
            color: var(--accent-color);
        }

        .copyright {
            text-align: center;
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        /* --- 10. Mobile Responsiveness (Media Queries) --- */
        @media (max-width: 1100px) {
            .logo-text {
                font-size: 1.1em;
            }
        }
        
        @media (max-width: 992px) {
            .hero-image-placeholder {
                display: none; 
            }
            .hero-content {
                max-width: 100%;
                text-align: center;
            }
            .hero-content h1 {
                font-size: 3em;
            }
            
            /* FIX APPLIED HERE: Only hide the CTA button inside header, not the form button */
            .desktop-nav, header .cta-button {
                display: none;
            }
            
            .hamburger-menu {
                display: block;
            }
            
            .trust-bar .container {
                justify-content: space-around;
            }
            .trust-item {
                flex-basis: 45%;
                margin-bottom: 15px;
            }
            
            .footer-grid {
                grid-template-columns: 1fr 1fr;
            }
            .footer-col:first-child {
                grid-column: 1 / -1;
                text-align: center;
            }
        }

        @media (max-width: 600px) {
            .section-title {
                font-size: 2em;
            }
            .hero-content h1 {
                font-size: 2.5em;
            }
            .hero-section {
                padding: 60px 0;
            }
            .bento-grid {
                grid-template-columns: 1fr;
            }
            .testimonial-card {
                flex-basis: 100%;
                margin: 15px 0;
            }
            
            .lead-form {
                grid-template-columns: 1fr;
                max-width: 90%;
            }

            /* FIX APPLIED HERE: Ensure form button is full width and visible */
            .lead-form button {
                width: 100%;
                margin-top: 20px;
            }
            
            .footer-grid {
                grid-template-columns: 1fr;
                text-align: center;
            }
            .trust-item {
                flex-basis: 100%;
            }
            .bento-img-container {
                 height: 150px; /* Smaller height on mobile */
            }
        }
    </style>
</head>
<body>

    <div class="overlay" id="overlay"></div>

    <header>
        <div class="container header-content">
            <div class="logo-container">
                <div class="logo-image">
                    <img src="assets/img/logo.png" alt="Dnyanashree Logo">
                </div> 
                <div class="logo-text">Dnyanashree Hostel</div>
            </div>

            <nav class="desktop-nav">
                <a href="#home">Home</a>
                <a href="#facilities">Hostel Facilities</a>
                <a href="#academics">Academics</a>
                <a href="#results">Results</a>
                
                <a href="student-login.php" class="login-link">Student Login</a>
                <a href="staff-login.php" class="login-link">Hostel Login</a>
            </nav>
            
            <a href="#contact-form" class="cta-button primary-btn">Book A Virtual Tour</a>
            <div class="hamburger-menu" id="hamburger">☰</div>
        </div>
        
        <div class="mobile-nav" id="mobileMenu">
            <div class="close-btn" id="close-btn">×</div>
            <a href="#home" class="nav-link">Home</a>
            <a href="#facilities" class="nav-link">Hostel Facilities</a>
            <a href="#academics" class="nav-link">Academics</a>
            <a href="#results" class="nav-link">Results</a>
            <a href="#contact-form" class="nav-link">Contact</a>
            
            <div class="login-btn-container">
                <a href="student-login.php" class="login-btn student-login-btn">Student Login</a>
                <a href="staff-login.php" class="login-btn hostel-login-btn">Hostel Login</a>
            </div>
            
            <a href="#contact-form" class="cta-button primary-btn">Book A Virtual Tour</a>
        </div>
    </header>

    <section id="home" class="hero-section">
        <div class="hero-image-placeholder"></div>
        <div class="container hero-content">
            <h1>Your Safe Haven, Your Path to <span>Success</span>.</h1>
            <p>A specialized Girls' Hostel and Coaching Academy providing a **secure, home-like environment** paired with **expert academic guidance**.</p>
            <a href="#contact-form" class="cta-button secondary-btn">Inquire for Seats & Course Enrollment</a>
            <a href="#" class="secondary-cta">View Hostel Gallery →</a>
        </div>
    </section>

    <section class="trust-bar">
        <div class="container">
            <div class="trust-item"><span>🔒</span> 24/7 High Security</div>
            <div class="trust-item"><span>🏆</span> 95%+ Success Rate</div>
            <div class="trust-item"><span>🍽️</span> Nutritious Meals</div>
            <div class="trust-item"><span>📚</span> Top Faculty</div>
        </div>
    </section>

    <section id="facilities" class="features-section">
        <div class="container">
            <h2 class="section-title">More Than a Hostel: A Secure Home.</h2>
            <div class="bento-grid">
                <div class="bento-item">
                    <div class="icon-box">🛡️</div>
                    <h3><span>Security</span> & Safety</h3>
                    <p>Biometric entry, full CCTV coverage, and 24-hour female warden supervision for peace of mind.</p>
                    <div class="bento-img-container">
                        <img src="assets/img/security.jpg" alt="High Security System">
                    </div>
                </div>
                <div class="bento-item">
                    <div class="icon-box">🛌</div>
                    <h3>Comfortable <span>Living</span></h3>
                    <p>Clean, well-ventilated rooms with personal wardrobes, comfortable beds, and regular sanitization.</p>
                    <div class="bento-img-container">
                        <img src="assets/img/beds.jpg" alt="Comfortable Hostel Beds">
                    </div>
                </div>
                <div class="bento-item">
                    <div class="icon-box">🍎</div>
                    <h3>Health & <span>Nutrition</span></h3>
                    <p>Hygienic mess with balanced diet plans and routine doctor-on-call facility for emergencies.</p>
                    <div class="bento-img-container">
                        <img src="assets/img/meal.jpg" alt="Nutritious Meal">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="academics" class="academics-section">
        <div class="container">
            <h2 class="section-title">Academic Excellence: Guaranteed Results.</h2>
            <div class="bento-grid">
                <div class="bento-item">
                    <div class="icon-box">🎓</div>
                    <h3>Targeted <span>Preparation</span></h3>
                    <p>Specialized coaching for **JEE/NEET** and **Board Exams** with dedicated doubt-solving sessions.</p>
                    <div class="bento-img-container">
                        <img src="assets/img/Coaching.jpeg" alt="Students in Coaching Class">
                    </div>
                </div>
                <div class="bento-item">
                    <div class="icon-box">📖</div>
                    <h3>Dedicated <span>Study Space</span></h3>
                    <p>Access to peaceful study halls and a well-stocked library, designed for deep concentration.</p>
                    <div class="bento-img-container">
                        <img src="assets/img/study-room.jpeg" alt="Dedicated Study Hall">
                    </div>
                </div>
                <div class="bento-item">
                    <div class="icon-box">🧠</div>
                    <h3>Progress <span>Mentoring</span></h3>
                    <p>Weekly performance analysis, regular tests, and individual mentoring to ensure consistent growth.</p>
                    <div class="bento-img-container">
                        <img src="assets/img/progrees.jpeg" alt="Progress Chart and Mentoring">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="results" class="testimonials-section">
        <div class="container">
            <h2 class="section-title">Hear From Our Students & Parents.</h2>
            <div class="testimonial-grid">
                <div class="testimonial-card">
                    <p>"This place is my second home. The teacher's support and secure environment help me **study without any worries**."</p>
                    <div class="author">- Sakshi Kumari, Student (JEE Aspirant)</div>
                </div>
                <div class="testimonial-card">
                    <p>"We were worried about our daughter's safety and studies. Dnyanashree took responsibility for both, and she **scored 95%** on her board exams. Thank you!"</p>
                    <div class="author">- Mrs. Sharma, Parent</div>
                </div>
            </div>
            <div class="results-highlight">
                <p>Over **95%** of our students achieved stellar results last year!</p>
            </div>
        </div>
    </section>

    <section id="contact-form" class="final-cta">
        <div class="container">
            <h2>Get In Touch: Secure Your Spot Now.</h2>
            <p class="cta-subtitle">Have questions about the hostel or coaching? Send us a message directly and we'll reply within 24 hours.</p>
            
            <form class="lead-form" action="index.php" method="POST">
                <input type="text" name="name" placeholder="Your Full Name (name)" required>
                <input type="tel" name="phone" placeholder="Mobile Number (phone)" required>
                <input type="email" name="email" placeholder="Email ID (email) (Optional)">
                
                <div style="visibility: hidden;"></div> 
                
                <textarea name="message" placeholder="Your detailed enquiry (message)" rows="4" required></textarea>

                <button type="submit" class="cta-button primary-btn">Send Enquiry</button>
            </form>
            </div>
    </section>

    <footer>
        <div class="container footer-grid">
            <div class="footer-col">
                <h3>Dnyanashree</h3>
                <p>A safe, results-oriented residential and academic institute for female students.</p>
                <p>Designed for safety, committed to success.</p>
            </div>
            <div class="footer-col">
                <h3>Contact Us</h3>
                <p>Address: Plot No - 04 N S Sector F Shivajinagar, Gharkheda Parisar, Chattrapati Sambhajinagar - 431009</p>
                <p>Phone: <a href="tel:+919423204077">+91 9423204077</a></p>
                <p>Email: <a href="mailto:info@dnyanashree.com">info@dnyanashree.com</a></p>
            </div>
            <div class="footer-col">
                <h3>Quick Links</h3>
                <a href="#facilities">Hostel</a>
                <a href="#academics">Academics</a>
                <a href="#">Privacy Policy</a>
                <a href="#">Login Access</a>
            </div>
        </div>
        <div class="copyright">
            &copy; 2025 Dnyanashree Girls Hostel & Academics. All Rights Reserved.
        </div>
    </footer>

    <script>
        // Mobile Menu Logic
        document.addEventListener('DOMContentLoaded', () => {
            const hamburger = document.getElementById('hamburger');
            const mobileMenu = document.getElementById('mobileMenu');
            const closeBtn = document.getElementById('close-btn');
            const overlay = document.getElementById('overlay');

            function toggleMenu() {
                mobileMenu.classList.toggle('open');
                overlay.style.display = mobileMenu.classList.contains('open') ? 'block' : 'none';
                document.body.style.overflow = mobileMenu.classList.contains('open') ? 'hidden' : 'auto'; // Prevent scrolling
            }

            hamburger.addEventListener('click', toggleMenu);
            closeBtn.addEventListener('click', toggleMenu);
            overlay.addEventListener('click', toggleMenu); // Close when clicking outside

            // Close menu when a standard nav link is clicked
            const links = mobileMenu.querySelectorAll('.nav-link');
            links.forEach(link => {
                link.addEventListener('click', toggleMenu);
            });
            
            // Close menu when main CTA is clicked
            mobileMenu.querySelector('.primary-btn').addEventListener('click', toggleMenu);

        });
    </script>
</body>
</html>