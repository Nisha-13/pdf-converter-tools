<?php
$page_title = 'Frequently Asked Questions - PDFConvert';
include __DIR__ . '/layout/header.php';
$faqs = [
    ['Is PDFConvert free to use?', 'Yes! All core PDF conversion tools on PDFConvert are completely free to use with no registration required.'],
    ['Are my files secure?', 'Absolutely. All file transfers are protected and your uploaded files are processed securely without unauthorized access.'],
    ['How long are files stored?', 'We do not permanently store your files. Uploaded and converted files are automatically removed from our server after a short time.'],
    ['What file formats are supported?', 'PDFConvert supports PDF, Word (.docx), Excel (.xlsx), JPG, PNG, and more.'],
    ['Can I use this tool on mobile?', 'Yes, PDFConvert is fully responsive and works smoothly on smartphones, tablets, and desktop browsers.'],
    ['Do I need to create an account?', 'No account is needed to convert files. However, creating a free account lets you view your conversion history in your dashboard.'],
];
?>

<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <h1>Frequently Asked Questions</h1>
            <p>Find answers to common questions.</p>
        </div>
        <div class="pc-banner-icon" style="width:100px;height:100px;padding:12px;">
            <img src="assets/images/uploaded/images/faq/hero-illustration.png" alt="FAQ" style="max-width:100%;max-height:100%;object-fit:contain;">
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container" style="max-width:860px;">
        <div id="faqAccordion">
            <?php foreach ($faqs as $idx => $faq): ?>
                <div style="border:1px solid var(--border-soft);border-radius:12px;margin-bottom:14px;overflow:hidden;background:var(--white);">
                    <button type="button" onclick="toggleFaq(<?= $idx ?>, this)" style="width:100%;text-align:left;border:none;font-weight:700;color:var(--navy);background:var(--white);padding:18px 22px;display:flex;align-items:center;justify-content:space-between;cursor:pointer;font-size:1rem;">
                        <span><?= htmlspecialchars($faq[0]) ?></span>
                        <i class="fas fa-chevron-down" style="color:var(--purple);transition:transform 0.2s;<?= $idx === 0 ? 'transform:rotate(180deg);' : '' ?>"></i>
                    </button>
                    <div id="faqAns<?= $idx ?>" style="color:var(--text-muted);padding:0 22px 18px;<?= $idx === 0 ? 'display:block;' : 'display:none;' ?>">
                        <?= htmlspecialchars($faq[1]) ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <script>
        function toggleFaq(idx, btn) {
            const ans = document.getElementById('faqAns' + idx);
            const icon = btn.querySelector('i');
            const isOpen = ans.style.display === 'block';
            document.querySelectorAll('[id^="faqAns"]').forEach(el => { el.style.display = 'none'; });
            document.querySelectorAll('#faqAccordion button i').forEach(ic => { ic.style.transform = 'rotate(0deg)'; });
            if (!isOpen) {
                ans.style.display = 'block';
                icon.style.transform = 'rotate(180deg)';
            }
        }
        </script>

        <div class="pc-trust-banner">
            <div style="display:flex;align-items:center;gap:14px;">
                <div class="pc-feature-icon"><i class="fas fa-headset"></i></div>
                <div>
                    <h4 style="margin:0 0 2px;font-weight:700;color:var(--navy);">Still have questions?</h4>
                    <p style="margin:0;font-size:0.9rem;color:var(--text-muted);">Feel free to contact us anytime.</p>
                </div>
            </div>
            <a href="contact.php" class="pc-btn pc-btn-primary">Contact Us</a>
        </div>
    </div>
</section>

<?php include __DIR__ . '/layout/footer.php'; ?>
