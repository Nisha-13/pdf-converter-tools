<?php
$page_title = 'About PDFConvert';
include __DIR__ . '/layout/header.php';
?>

<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <h1>About PDFConvert</h1>
            <p>Making PDF conversion simple for everyone.</p>
        </div>
        <div class="pc-banner-icon" style="width:110px;height:110px;padding:10px;">
            <img src="assets/images/uploaded/images/about/hero-illustration.png" alt="About PDFConvert" style="max-width:100%;max-height:100%;object-fit:contain;">
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container">
        <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-lg);padding:36px;display:grid;grid-template-columns:1.1fr 0.9fr;gap:32px;align-items:center;box-shadow:var(--shadow-sm);">
            <div>
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:14px;">Our Mission</h2>
                <p style="color:var(--text-muted);font-size:1.02rem;line-height:1.75;margin-bottom:16px;">
                    At PDFConvert, our mission is to provide a fast, secure, and easy-to-use tool for converting PDF files. We believe in simplifying digital tasks and saving your time.
                </p>
                <p style="color:var(--text-muted);font-size:1.02rem;line-height:1.75;margin:0;">
                    Whether you need to convert PDF to Word, Excel, JPG, PNG, or merge and split documents, our platform works directly in your browser with zero installation.
                </p>
            </div>
            <div style="background:var(--lavender-light);border-radius:16px;padding:24px;text-align:center;">
                <img src="assets/images/uploaded/images/about/mission-image.png" alt="Our Mission" style="max-width:100%;height:auto;border-radius:12px;">
            </div>
        </div>

        <h2 style="font-weight:800;color:var(--navy);margin:48px 0 24px;text-align:center;">Why Choose Us?</h2>
        <div class="pc-feature-grid">
            <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-md);padding:24px;text-align:center;">
                <div class="pc-feature-icon" style="margin:0 auto 12px;"><i class="fas fa-hand-pointer"></i></div>
                <h4 style="margin:0 0 6px;font-weight:700;color:var(--navy);">Easy to Use</h4>
                <p style="margin:0;font-size:0.88rem;color:var(--text-muted);">Simple interface</p>
            </div>
            <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-md);padding:24px;text-align:center;">
                <div class="pc-feature-icon" style="margin:0 auto 12px;"><i class="fas fa-shield-alt"></i></div>
                <h4 style="margin:0 0 6px;font-weight:700;color:var(--navy);">Secure &amp; Private</h4>
                <p style="margin:0;font-size:0.88rem;color:var(--text-muted);">Your data is safe</p>
            </div>
            <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-md);padding:24px;text-align:center;">
                <div class="pc-feature-icon" style="margin:0 auto 12px;"><i class="fas fa-tachometer-alt"></i></div>
                <h4 style="margin:0 0 6px;font-weight:700;color:var(--navy);">High Speed</h4>
                <p style="margin:0;font-size:0.88rem;color:var(--text-muted);">Instant results</p>
            </div>
            <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-md);padding:24px;text-align:center;">
                <div class="pc-feature-icon" style="margin:0 auto 12px;"><i class="fas fa-gift"></i></div>
                <h4 style="margin:0 0 6px;font-weight:700;color:var(--navy);">Always Free</h4>
                <p style="margin:0;font-size:0.88rem;color:var(--text-muted);">No hidden charges</p>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/layout/footer.php'; ?>
