<?php
$page_title = 'PDF Conversion Tools - PDFConvert';
include __DIR__ . '/layout/header.php';
?>

<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <h1>PDF Conversion Tools</h1>
            <p>Choose a tool below and convert your files instantly.</p>
        </div>
        <div class="pc-banner-icon">
            <i class="fas fa-tools"></i>
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container">
        <div class="pc-tools-grid">
            <?php foreach ($pdf_tools as $tool): ?>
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
