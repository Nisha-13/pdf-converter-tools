<?php
$page_title = 'Sign Up - PDFConvert';
require_once __DIR__ . '/layout/connection.php';
require_once __DIR__ . '/layout/storage.php';

if (!empty($_SESSION['user_email'])) {
    header('Location: dashboard.php');
    exit;
}

$name_val = '';
$email_val = '';
$name_err = '';
$email_err = '';
$pass_err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name_val = trim($_POST['name'] ?? '');
    $email_val = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($name_val === '') {
        $name_err = 'Please enter your full name.';
    }
    if ($email_val === '') {
        $email_err = 'Please enter your email address.';
    } elseif (!filter_var($email_val, FILTER_VALIDATE_EMAIL)) {
        $email_err = 'Please enter a valid email address.';
    }
    if (strlen($password) < 4) {
        $pass_err = 'Password must be at least 4 characters.';
    }

    if ($name_err === '' && $email_err === '' && $pass_err === '') {
        $res = pdfconvert_register_user($name_val, $email_val, $password);
        if ($res['ok']) {
            $_SESSION['user_name'] = $name_val;
            $_SESSION['user_email'] = strtolower($email_val);
            header('Location: dashboard.php');
            exit;
        } else {
            if (($res['field'] ?? '') === 'password') {
                $pass_err = $res['error'];
            } else {
                $email_err = $res['error'];
            }
        }
    }
}

include __DIR__ . '/layout/header.php';
?>

<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <h1>Create Your Account</h1>
            <p>Join PDFConvert to save and manage your converted files.</p>
        </div>
        <div class="pc-banner-icon">
            <i class="fas fa-user-plus"></i>
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container" style="max-width:480px;">
        <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-lg);padding:36px;box-shadow:var(--shadow-md);">
            <h2 style="font-weight:800;color:var(--navy);margin-bottom:6px;text-align:center;">Sign Up Free</h2>
            <p style="color:var(--text-muted);text-align:center;margin-bottom:24px;font-size:0.92rem;">Start converting in seconds</p>

            <form method="POST" action="signup.php" novalidate>
                <div class="mb-3">
                    <label class="form-label" style="font-weight:600;color:var(--navy);">Full Name</label>
                    <input type="text" name="name" value="<?= htmlspecialchars($name_val) ?>" class="form-control <?= $name_err ? 'is-invalid' : '' ?>" placeholder="Nisha Ghaffar" required style="padding:12px 14px;border-radius:10px;border-color:var(--border-soft);">
                    <?php if ($name_err): ?>
                        <div class="invalid-feedback d-block"><?= htmlspecialchars($name_err) ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label" style="font-weight:600;color:var(--navy);">Email Address</label>
                    <input type="email" name="email" value="<?= htmlspecialchars($email_val) ?>" class="form-control <?= $email_err ? 'is-invalid' : '' ?>" placeholder="you@example.com" required style="padding:12px 14px;border-radius:10px;border-color:var(--border-soft);">
                    <?php if ($email_err): ?>
                        <div class="invalid-feedback d-block"><?= htmlspecialchars($email_err) ?></div>
                    <?php endif; ?>
                </div>
                <div class="mb-4">
                    <label class="form-label" style="font-weight:600;color:var(--navy);">Password</label>
                    <div class="input-group">
                        <input type="password" id="signupPassword" name="password" class="form-control <?= $pass_err ? 'is-invalid' : '' ?>" placeholder="••••••••" required style="padding:12px 14px;border-radius:10px 0 0 10px;border-color:var(--border-soft);">
                        <button type="button" class="btn btn-outline-secondary" onclick="togglePass('signupPassword', this)" style="border-radius:0 10px 10px 0;border-color:var(--border-soft);color:var(--navy);">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <?php if ($pass_err): ?>
                        <div class="invalid-feedback d-block"><?= htmlspecialchars($pass_err) ?></div>
                    <?php endif; ?>
                </div>
                <button type="submit" class="pc-btn pc-btn-primary" style="width:100%;">
                    Create Account <i class="fas fa-arrow-right"></i>
                </button>
            </form>

            <div style="text-align:center;margin-top:20px;font-size:0.9rem;color:var(--text-muted);">
                Already have an account? <a href="login.php" style="color:var(--purple);font-weight:700;">Sign In</a>
            </div>
        </div>
    </div>
</section>

<script>
function togglePass(id, btn) {
    const input = document.getElementById(id);
    const icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}
</script>

<?php include __DIR__ . '/layout/footer.php'; ?>
