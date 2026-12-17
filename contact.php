<?php
$page_title = 'Contact Us - PDFConvert';
require_once __DIR__ . '/layout/storage.php';

$success_msg = '';
$error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $email === '' || $message === '') {
        $error_msg = 'Please fill in all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_msg = 'Please enter a valid email address.';
    } else {
        pdfconvert_save_message($name, $email, $message);
        $success_msg = 'Thank you! Your message has been sent successfully.';
    }
}

include __DIR__ . '/layout/header.php';
?>

<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <h1>Get in Touch</h1>
            <p>We'd love to hear from you!</p>
        </div>
        <div class="pc-banner-icon" style="width:100px;height:100px;padding:12px;">
            <img src="assets/images/uploaded/images/contact/hero-envelope.png" alt="Contact Us" style="max-width:100%;max-height:100%;object-fit:contain;">
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container">
        <div style="display:grid;grid-template-columns:0.9fr 1.1fr;gap:28px;">
            <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-lg);padding:32px;box-shadow:var(--shadow-sm);">
                <h3 style="font-weight:800;color:var(--navy);margin-bottom:24px;">Contact Information</h3>
                <div style="display:flex;align-items:center;gap:14px;margin-bottom:20px;">
                    <div class="pc-feature-icon"><i class="fas fa-envelope"></i></div>
                    <div>
                        <div style="font-weight:700;color:var(--navy);">Email</div>
                        <div style="color:var(--text-muted);font-size:0.92rem;">support@pdfconvert.com</div>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:14px;margin-bottom:28px;">
                    <div class="pc-feature-icon"><i class="fas fa-map-marker-alt"></i></div>
                    <div>
                        <div style="font-weight:700;color:var(--navy);">Location</div>
                        <div style="color:var(--text-muted);font-size:0.92rem;">Faisalabad, Pakistan</div>
                    </div>
                </div>
                <div style="font-weight:700;color:var(--navy);margin-bottom:12px;">Follow Us</div>
                <div style="display:flex;gap:10px;">
                    <a href="#" class="pc-avatar-btn" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" class="pc-avatar-btn" aria-label="X"><i class="fab fa-x-twitter"></i></a>
                    <a href="#" class="pc-avatar-btn" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="#" class="pc-avatar-btn" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>

            <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-lg);padding:32px;box-shadow:var(--shadow-sm);">
                <h3 style="font-weight:800;color:var(--navy);margin-bottom:20px;">Send a Message</h3>
                <?php if ($success_msg): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($success_msg) ?></div>
                <?php endif; ?>
                <?php if ($error_msg): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error_msg) ?></div>
                <?php endif; ?>
                <form method="POST" action="contact.php">
                    <div class="mb-3">
                        <input type="text" name="name" class="form-control" placeholder="Your Name" required style="padding:12px 14px;border-radius:10px;border-color:var(--border-soft);">
                    </div>
                    <div class="mb-3">
                        <input type="email" name="email" class="form-control" placeholder="Your Email" required style="padding:12px 14px;border-radius:10px;border-color:var(--border-soft);">
                    </div>
                    <div class="mb-3">
                        <textarea name="message" rows="4" class="form-control" placeholder="Your Message" required style="padding:12px 14px;border-radius:10px;border-color:var(--border-soft);"></textarea>
                    </div>
                    <button type="submit" class="pc-btn pc-btn-primary" style="width:100%;">Send Message</button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/layout/footer.php'; ?>
