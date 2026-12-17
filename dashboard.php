<?php
$page_title = 'My Conversions - PDFConvert';
require_once __DIR__ . '/layout/storage.php';

if (empty($_SESSION['user_email'])) {
    header('Location: login.php');
    exit;
}

$user_name = $_SESSION['user_name'] ?? 'User';
$user_email = $_SESSION['user_email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_history'])) {
    pdfconvert_clear_history($user_email);
    header('Location: dashboard.php');
    exit;
}

$history = pdfconvert_get_history($user_email);

include __DIR__ . '/layout/header.php';
?>

<section class="pc-section">
    <div class="pc-container">
        <div class="pc-dash-layout">
            <aside class="pc-dash-sidebar">
                <div style="display:flex;align-items:center;gap:12px;padding:8px 10px 20px;border-bottom:1px solid var(--border-soft);margin-bottom:14px;">
                    <div class="pc-avatar-btn" style="width:44px;height:44px;background:var(--purple);color:#fff;">
                        <i class="fas fa-user"></i>
                    </div>
                    <div style="overflow:hidden;">
                        <div style="font-weight:700;color:var(--navy);font-size:0.95rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                            <?= htmlspecialchars($user_name) ?>
                        </div>
                        <div style="font-size:0.78rem;color:var(--text-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                            <?= htmlspecialchars($user_email) ?>
                        </div>
                    </div>
                </div>

                <nav class="pc-dash-nav">
                    <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                    <a href="dashboard.php" class="active"><i class="fas fa-history"></i> My Conversions</a>
                    <a href="tools.php"><i class="fas fa-tools"></i> All PDF Tools</a>
                    <a href="pricing.php"><i class="fas fa-crown"></i> Upgrade Plan</a>
                    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </nav>
            </aside>

            <main class="pc-dash-main">
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:22px;">
                    <div>
                        <h2 style="font-weight:800;color:var(--navy);margin:0 0 4px;">My Conversions</h2>
                        <p style="color:var(--text-muted);margin:0;font-size:0.92rem;">Your recent conversion history.</p>
                    </div>
                    <form method="POST">
                        <button type="submit" name="clear_history" value="1" class="pc-btn pc-btn-outline" style="padding:8px 16px;font-size:0.86rem;">
                            Clear History
                        </button>
                    </form>
                </div>

                <?php if (empty($history)): ?>
                    <div style="text-align:center;padding:48px 20px;background:var(--lavender-light);border-radius:12px;">
                        <i class="fas fa-folder-open" style="font-size:2.5rem;color:var(--purple);margin-bottom:12px;"></i>
                        <h4 style="font-weight:700;color:var(--navy);margin-bottom:6px;">No conversions yet</h4>
                        <p style="color:var(--text-muted);margin-bottom:18px;">Convert a PDF file to see it appear in your history.</p>
                        <a href="tools.php" class="pc-btn pc-btn-primary">Start Converting</a>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="pc-table">
                            <thead>
                                <tr>
                                    <th>File Name</th>
                                    <th>Tool</th>
                                    <th>Date</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($history as $item): ?>
                                    <tr>
                                        <td style="font-weight:600;color:var(--navy);"><?= htmlspecialchars($item['file_name']) ?></td>
                                        <td><?= htmlspecialchars($item['tool']) ?></td>
                                        <td style="color:var(--text-muted);"><?= htmlspecialchars($item['date']) ?></td>
                                        <td>
                                            <a href="<?= htmlspecialchars($item['download_url']) ?>" download class="pc-btn pc-btn-primary" style="padding:6px 14px;font-size:0.82rem;">
                                                Download
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>
</section>

<?php include __DIR__ . '/layout/footer.php'; ?>

