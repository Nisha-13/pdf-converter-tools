<?php
$page_title = 'Login - PDFConvert';
require_once __DIR__ . '/layout/connection.php';
require_once __DIR__ . '/layout/storage.php';

if (!empty($_SESSION['user_email'])) {
    header('Location: dashboard.php');
    exit;
}

$email_val = '';
$email_err = '';
$pass_err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email_val = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email_val === '') {
        $email_err = 'Please enter your email address.';
    } elseif (!filter_var($email_val, FILTER_VALIDATE_EMAIL)) {
        $email_err = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $pass_err = 'Please enter your password.';
    }

    if ($email_err === '' && $pass_err === '') {
        $res = pdfconvert_authenticate_user($email_val, $password);
        if ($res['ok']) {
            $_SESSION['user_name'] = $res['user']['name'];
            $_SESSION['user_email'] = $res['user']['email'];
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
            <h1>Welcome Back</h1>
            <p>Sign in to access your conversion history and saved files.</p>
        </div>
        <div class="pc-banner-icon">
            <i class="fas fa-sign-in-alt"></i>
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container" style="max-width:480px;">
        <div style="background:var(--white);border:1px solid var(--border-soft);border-radius:var(--radius-lg);padding:36px;box-shadow:var(--shadow-md);">
            <h2 style="font-weight:800;color:var(--navy);margin-bottom:6px;text-align:center;">Sign In to PDFConvert</h2>
            <p style="color:var(--text-muted);text-align:center;margin-bottom:24px;font-size:0.92rem;">Enter your credentials below</p>

            <form method="POST" action="login.php" novalidate>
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
                        <input type="password" id="loginPassword" name="password" class="form-control <?= $pass_err ? 'is-invalid' : '' ?>" placeholder="••••••••" required style="padding:12px 14px;border-radius:10px 0 0 10px;border-color:var(--border-soft);">
                        <button type="button" class="btn btn-outline-secondary" onclick="togglePass('loginPassword', this)" style="border-radius:0 10px 10px 0;border-color:var(--border-soft);color:var(--navy);">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <?php if ($pass_err): ?>
                        <div class="invalid-feedback d-block"><?= htmlspecialchars($pass_err) ?></div>
                    <?php endif; ?>
                </div>
                <button type="submit" class="pc-btn pc-btn-primary" style="width:100%;">
                    Sign In <i class="fas fa-arrow-right"></i>
                </button>
            </form>

            <div style="text-align:center;margin-top:20px;font-size:0.9rem;color:var(--text-muted);">
                Don't have an account? <a href="signup.php" style="color:var(--purple);font-weight:700;">Create one</a>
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
