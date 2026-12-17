<?php
$page_title = 'Simple & Flexible Pricing - PDFConvert';
include __DIR__ . '/layout/header.php';
?>

<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <a href="tools.php" class="pc-banner-back"><i class="fas fa-arrow-left"></i> Back to Tools</a>
            <h1>Simple &amp; Flexible Pricing</h1>
            <p>Choose the plan that fits your needs.</p>
        </div>
        <div class="pc-banner-icon" style="width:100px;height:100px;padding:12px;">
            <img src="assets/images/uploaded/images/pricing/crown.png" alt="Pricing" style="max-width:100%;max-height:100%;object-fit:contain;">
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container">
        <div class="pc-pricing-grid">
            <div class="pc-price-card">
                <h3 style="font-weight:800;color:var(--navy);margin:0;">Free Plan</h3>
                <p style="color:var(--text-muted);font-size:0.9rem;margin:4px 0 0;">Perfect for basic use</p>
                <div class="pc-price-amount">$0 <span>/forever</span></div>
                <ul class="pc-price-list">
                    <li><i class="fas fa-check"></i> Convert basic files</li>
                    <li><i class="fas fa-check"></i> No registration</li>
                    <li><i class="fas fa-check"></i> Full features</li>
                </ul>
                <a href="tools.php" class="pc-btn pc-btn-outline" style="width:100%;">Get Started</a>
            </div>

            <div class="pc-price-card popular">
                <span class="pc-popular-badge">Most Popular</span>
                <h3 style="font-weight:800;color:var(--navy);margin:0;">Pro Plan</h3>
                <p style="color:var(--text-muted);font-size:0.9rem;margin:4px 0 0;">For regular users</p>
                <div class="pc-price-amount">$4.99 <span>/month</span></div>
                <ul class="pc-price-list">
                    <li><i class="fas fa-check"></i> Unlimited conversions</li>
                    <li><i class="fas fa-check"></i> No ads</li>
                    <li><i class="fas fa-check"></i> Priority support</li>
                </ul>
                <a href="signup.php?plan=pro" class="pc-btn pc-btn-primary" style="width:100%;">Go Pro</a>
            </div>

            <div class="pc-price-card">
                <h3 style="font-weight:800;color:var(--navy);margin:0;">Business Plan</h3>
                <p style="color:var(--text-muted);font-size:0.9rem;margin:4px 0 0;">For teams &amp; businesses</p>
                <div class="pc-price-amount">$12.99 <span>/month</span></div>
                <ul class="pc-price-list">
                    <li><i class="fas fa-check"></i> Bulk conversion</li>
                    <li><i class="fas fa-check"></i> Dedicated support</li>
                    <li><i class="fas fa-check"></i> Advanced features</li>
                </ul>
                <a href="contact.php" class="pc-btn pc-btn-outline" style="width:100%;">Contact Us</a>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/layout/footer.php'; ?>

