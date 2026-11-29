</div><!-- END Main Content -->

<footer class="footer mt-auto" role="contentinfo">
    <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center py-2" style="text-align:center;">
        <p class="mb-0 footer-text text-center">
            &copy; <?php echo date("Y"); ?> Dnyanashree Girls Hostel & Academics. All rights reserved.
        </p>
        <div class="footer-links mt-2 mt-md-0">
            <a href="#" class="social-link" aria-label="Facebook"><i class="bi bi-facebook" aria-hidden="true"></i><span class="visually-hidden">Facebook</span></a>
            <a href="#" class="social-link" aria-label="Instagram"><i class="bi bi-instagram" aria-hidden="true"></i><span class="visually-hidden">Instagram</span></a>
            <a href="#" class="social-link" aria-label="LinkedIn"><i class="bi bi-linkedin" aria-hidden="true"></i><span class="visually-hidden">LinkedIn</span></a>
            <a href="#" class="social-link" aria-label="Twitter"><i class="bi bi-twitter" aria-hidden="true"></i><span class="visually-hidden">Twitter</span></a>
        </div>
    </div>
</footer>

<style>
.footer {
    flex-shrink: 0;
    width: 100%;
    background: #1a1a2e; /* Dark modern */
    color: #ffffff;
    padding: 10px 0;
    font-family: 'Poppins', sans-serif;
    box-shadow: 0 -3px 12px rgba(0,0,0,0.4);
    border-top: 1px solid rgba(255,255,255,0.1);
}

/* Use container flex spacing rather than hard margins */
.footer .container {
    gap: 8px;
}

/* Allow footer text to flex and align properly across breakpoints */
.footer-text {
    font-size: 0.95rem;
    margin: 0;               /* removed fixed left margin */
    flex: 1 1 auto;
    letter-spacing: 0.4px;
    text-align: left;
    min-width: 0;            /* prevent overflow in flex */
}

/* Highlight inside text if used */
.footer-text .highlight {
    color: #00f5ff;
    font-weight: 600;
    text-shadow: 0 0 8px rgba(0,245,255,0.7);
}

/* Social links: bigger touch targets, centered icons */
.footer-links {
    display: flex;
    align-items: center;
    gap: 8px;
}
.footer-links a {
    color: #00f5ff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 8px;
    background: rgba(255,255,255,0.02);
    font-size: 1.25rem;
    transition: transform 0.18s ease, color 0.18s ease, background-color 0.18s ease;
    text-decoration: none;
    outline: none;
    border: none;
}
.footer-links a:first-child { margin-left: 0; }

.footer-links a:hover,
.footer-links a:focus {
    color: #00ffff;
    transform: translateY(-3px) scale(1.08);
    text-shadow: 0 0 10px rgba(0,255,255,0.85);
    background: rgba(0,255,255,0.03);
    box-shadow: 0 6px 18px rgba(0,0,0,0.35);
}
.footer-links a:focus {
    box-shadow: 0 0 0 3px rgba(0,245,255,0.08);
    border-radius: 10px;
}

/* Responsive adjustments */
@media (max-width: 991.98px) { /* md and below */
    .footer-text { font-size: 0.92rem; }
    .footer-links a { width: 44px; height: 44px; font-size: 1.4rem; }
}

@media (max-width: 768px) {
    .footer { text-align: center; padding: 12px 8px; }
    .footer .container { flex-direction: column; align-items: center; gap: 10px; }
    .footer-text { text-align: center; padding: 0 8px; }
    .footer-links { margin-top: 4px; }
    .footer-links a { margin: 0 6px; font-size: 1.6rem; width: 50px; height: 50px; border-radius: 12px; }
    .footer-text { font-size: 0.95rem; }
}

/* small screens */
@media (max-width: 480px) {
    .footer-text { font-size: 0.88rem; }
    .footer-links a { width: 48px; height: 48px; font-size: 1.6rem; }
}

/* Utility: visually-hidden for accessibility if Bootstrap not present */
.visually-hidden {
    position: absolute !important;
    height: 1px; width: 1px;
    overflow: hidden;
    clip: rect(1px, 1px, 1px, 1px);
    white-space: nowrap; /* added line */
}
</style>
</body>
</html>
