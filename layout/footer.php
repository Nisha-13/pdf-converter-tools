<footer class="pc-footer">
    <div class="pc-container">
        <div class="pc-footer-grid">
            <div>
                <a href="index.php" class="pc-brand" style="color:#fff;margin-bottom:12px;">
                    <span class="pc-brand-icon"><i class="fas fa-file-pdf"></i></span>
                    <span>PDFConvert</span>
                </a>
                <p style="color:#cbd5e1;font-size:0.9rem;max-width:290px;">
                    Fast, secure, and free online PDF conversion tools. Transform PDF to Word, Excel, JPG, PNG and more anytime, anywhere.
                </p>
            </div>
            <div>
                <h5 style="font-weight:700;margin-bottom:14px;">Popular Tools</h5>
                <a href="pdf-to-word.php">PDF to Word</a>
                <a href="pdf-to-excel.php">PDF to Excel</a>
                <a href="pdf-to-jpg.php">PDF to JPG</a>
                <a href="pdf-to-png.php">PDF to PNG</a>
                <a href="merge.php">Merge PDF</a>
                <a href="split.php">Split PDF</a>
            </div>
            <div>
                <h5 style="font-weight:700;margin-bottom:14px;">Company</h5>
                <a href="about-us.php">About Us</a>
                <a href="pricing.php">Pricing</a>
                <a href="faq.php">FAQ</a>
                <a href="contact.php">Contact</a>
                <a href="Privacy_policy.php">Privacy Policy</a>
            </div>
            <div>
                <h5 style="font-weight:700;margin-bottom:14px;">Account</h5>
                <?php if (!empty($_SESSION['user_email'])): ?>
                    <a href="dashboard.php">My Conversions</a>
                    <a href="logout.php">Logout</a>
                <?php else: ?>
                    <a href="login.php">Login</a>
                    <a href="signup.php">Sign Up</a>
                <?php endif; ?>
                <a href="tools.php">All Tools</a>
            </div>
        </div>
        <div style="border-top:1px solid rgba(255,255,255,0.12);padding-top:20px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px;font-size:0.85rem;color:#94a3b8;">
            <span>&copy; <?= date('Y') ?> PDFConvert. All rights reserved.</span>
            <span>Made with <i class="fas fa-heart" style="color:#B9AEFF;"></i> for fast PDF workflows</span>
        </div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
