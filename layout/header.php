<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/tools-data.php';
$current_page = basename($_SERVER['PHP_SELF'] ?? 'index.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title ?? 'PDFConvert - Convert Your PDF Files Easily') ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { corePlugins: { preflight: false } };</script>
    <link rel="stylesheet" href="assets/css/pdfconvert.css">
</head>
<body>
<header class="pc-navbar">
    <div class="pc-container pc-nav-inner">
        <a href="index.php" class="pc-brand">
            <span class="pc-brand-icon"><i class="fas fa-file-pdf"></i></span>
            <span>PDFConvert</span>
        </a>

        <ul class="pc-nav-links">
            <li><a href="index.php" class="<?= $current_page === 'index.php' ? 'active' : '' ?>">Home</a></li>
            <li class="pc-dropdown" id="pcToolsDropdown">
                <a href="#" id="pcToolsToggle" class="<?= $current_page === 'tools.php' ? 'active' : '' ?>">Tools <i class="fas fa-chevron-down ms-1" style="font-size:0.72rem;"></i></a>
                <div class="pc-dropdown-menu">
                    <?php foreach ($pdf_tools as $t): ?>
                        <a href="<?= htmlspecialchars($t[0]) ?>" class="pc-dropdown-item">
                            <i class="fas <?= htmlspecialchars($t[1]) ?>"></i>
                            <span><?= htmlspecialchars($t[2]) ?></span>
                        </a>
                    <?php endforeach; ?>
                    <a href="tools.php" class="pc-dropdown-item" style="grid-column:1 / -1;justify-content:center;background:var(--lavender-light);color:var(--purple);margin-top:4px;">
                        <i class="fas fa-th-large"></i>
                        <span>View All Tools</span>
                    </a>
                </div>
            </li>
            <li><a href="pricing.php" class="<?= $current_page === 'pricing.php' ? 'active' : '' ?>">Pricing</a></li>
            <li><a href="about-us.php" class="<?= $current_page === 'about-us.php' ? 'active' : '' ?>">About</a></li>
            <li><a href="faq.php" class="<?= $current_page === 'faq.php' ? 'active' : '' ?>">FAQ</a></li>
            <li><a href="contact.php" class="<?= $current_page === 'contact.php' ? 'active' : '' ?>">Contact</a></li>
        </ul>

        <div class="pc-nav-actions">
            <?php if (!empty($_SESSION['user_email'])): ?>
                <a href="dashboard.php" class="pc-avatar-btn" title="<?= htmlspecialchars($_SESSION['user_name'] ?? 'Dashboard') ?>" style="background:var(--purple);color:#fff;">
                    <i class="fas fa-user"></i>
                </a>
            <?php else: ?>
                <a href="login.php" class="pc-avatar-btn" title="Sign In">
                    <i class="fas fa-user"></i>
                </a>
            <?php endif; ?>
            <a href="tools.php" class="pc-btn pc-btn-primary">
                Start Converting <i class="fas fa-arrow-right"></i>
            </a>
        </div>
    </div>
</header>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const dd = document.getElementById('pcToolsDropdown');
    const toggle = document.getElementById('pcToolsToggle');
    if (dd && toggle) {
        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            dd.classList.toggle('open');
        });
        document.addEventListener('click', function (e) {
            if (!dd.contains(e.target)) dd.classList.remove('open');
        });
    }
});
</script>
