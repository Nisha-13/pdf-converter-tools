<?php
$review_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pc_review_submit'])) {
    $r_name = trim($_POST['reviewer_name'] ?? 'Anonymous');
    $r_rating = (int)($_POST['rating'] ?? 5);
    $r_comment = trim($_POST['comment'] ?? '');
    if ($r_comment !== '') {
        global $conn;
        if (isset($conn) && $conn instanceof mysqli && !$conn->connect_errno) {
            $uid = (int)($_SESSION['user_id'] ?? 1);
            $stmt = @$conn->prepare("INSERT INTO reviews (user_id, rating, `comment`, created_at) VALUES (?, ?, ?, NOW())");
            if ($stmt) {
                $stmt->bind_param("iis", $uid, $r_rating, $r_comment);
                $stmt->execute();
                $stmt->close();
            }
        }
        $review_msg = 'Thank you for your review!';
    }
}
?>
<div style="max-width:720px;margin:32px auto 0;background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-lg);padding:28px;box-shadow:var(--shadow-sm);">
    <h4 style="font-weight:800;color:var(--navy);margin-bottom:6px;">Rate This Tool</h4>
    <p style="color:var(--text-muted);font-size:0.9rem;margin-bottom:16px;">Share your experience with PDFConvert.</p>
    <?php if ($review_msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($review_msg) ?></div>
    <?php endif; ?>
    <form method="POST">
        <input type="hidden" name="pc_review_submit" value="1">
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <input type="text" name="reviewer_name" class="form-control" placeholder="Your Name" required style="border-radius:10px;border-color:var(--border-soft);">
            </div>
            <div class="col-md-6">
                <select name="rating" class="form-select" style="border-radius:10px;border-color:var(--border-soft);">
                    <option value="5">★★★★★ (5/5) Excellent</option>
                    <option value="4">★★★★☆ (4/5) Good</option>
                    <option value="3">★★★☆☆ (3/5) Average</option>
                    <option value="2">★★☆☆☆ (2/5) Poor</option>
                    <option value="1">★☆☆☆☆ (1/5) Bad</option>
                </select>
            </div>
        </div>
        <div class="mb-3">
            <textarea name="comment" rows="2" class="form-control" placeholder="Write your feedback..." required style="border-radius:10px;border-color:var(--border-soft);"></textarea>
        </div>
        <button type="submit" class="pc-btn pc-btn-outline" style="padding:8px 20px;">Submit Review</button>
    </form>
</div>

