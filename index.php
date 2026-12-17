<?php
$page_title = 'PDFConvert - Convert Your PDF Files Easily';
include __DIR__ . '/layout/header.php';
$featured_tools = array_slice($pdf_tools, 0, 6);
?>

<section class="pc-hero">
    <div class="pc-container pc-hero-grid">
        <div>
            <span class="pc-pill-badge">
                <i class="fas fa-arrow-left"></i> Fast &bull; Secure &bull; Free
            </span>
            <h1>Convert Your PDF Files Easily</h1>
            <p>Transform PDF to Word, Excel, JPG and more &mdash; quickly and securely, anytime, anywhere.</p>
            <div class="pc-hero-cta">
                <a href="tools.php" class="pc-btn pc-btn-primary">
                    Start Converting <i class="fas fa-arrow-right"></i>
                </a>
                <a href="about-us.php" class="pc-btn pc-btn-outline">
                    Learn More <i class="fas fa-play-circle" style="color:var(--purple);"></i>
                </a>
            </div>
        </div>

        <div class="pc-hero-visual">
            <img src="assets/images/uploaded/images/home/hero-illustration.png" alt="PDFConvert Hero" style="max-width:100%;height:auto;border-radius:20px;box-shadow:var(--shadow-lg);">
        </div>
    </div>
</section>

<section class="pc-feature-strip">
    <div class="pc-container pc-feature-grid">
        <div class="pc-feature-item">
            <div class="pc-feature-icon"><i class="fas fa-shield-alt"></i></div>
            <div>
                <h4>100% Secure</h4>
                <p>Your files are private</p>
            </div>
        </div>
        <div class="pc-feature-item">
            <div class="pc-feature-icon"><i class="fas fa-bolt"></i></div>
            <div>
                <h4>Super Fast</h4>
                <p>Convert in seconds</p>
            </div>
        </div>
        <div class="pc-feature-item">
            <div class="pc-feature-icon"><i class="fas fa-infinity"></i></div>
            <div>
                <h4>No Size Limit</h4>
                <p>Handle any file size</p>
            </div>
        </div>
        <div class="pc-feature-item">
            <div class="pc-feature-icon"><i class="fas fa-cloud"></i></div>
            <div>
                <h4>No Installation</h4>
                <p>Works online</p>
            </div>
        </div>
    </div>
</section>

<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <h1>PDF Conversion Tools</h1>
            <p>Choose a tool below and convert your files instantly.</p>
        </div>
        <div class="pc-banner-icon">
            <i class="fas fa-sync-alt"></i>
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container">
        <div class="pc-tools-grid">
            <?php foreach ($featured_tools as $tool): ?>
                <div class="pc-tool-card">
                    <div class="pc-tool-icon">
                        <i class="fas <?= htmlspecialchars($tool[1]) ?>"></i>
                    </div>
                    <h3><?= htmlspecialchars($tool[2]) ?></h3>
                    <p><?= htmlspecialchars($tool[3]) ?></p>
                    <a href="<?= htmlspecialchars($tool[0]) ?>" class="pc-btn pc-btn-primary" style="width:100%;">
                        Convert Now <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>

        <div style="text-align:center;margin-top:32px;">
            <a href="tools.php" class="pc-btn pc-btn-outline">
                View All <?= count($pdf_tools) ?> PDF Tools <i class="fas fa-th-large"></i>
            </a>
        </div>

        <div class="pc-trust-banner">
            <div style="display:flex;align-items:center;gap:16px;">
                <div class="pc-feature-icon" style="background:#dcfce7;color:#16a34a;">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <div>
                    <h4 style="margin:0 0 4px;font-weight:700;color:var(--navy);">Your Files are Safe with Us</h4>
                    <p style="margin:0;font-size:0.9rem;color:var(--text-muted);">We do not store your files. All files are deleted from our server after a short time.</p>
                </div>
            </div>
            <div class="pc-feature-icon" style="width:50px;height:50px;">
                <i class="fas fa-lock"></i>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/layout/footer.php'; ?>
