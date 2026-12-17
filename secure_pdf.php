<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$page_title = 'Protect PDF - PDFConvert';
require_once __DIR__ . '/libraries/tcpdf/tcpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'Protect PDF';
$tool_subtitle = 'Encrypt your PDF with a password to prevent unauthorized access, just like iLovePDF.';
$tool_icon = 'fa-lock';
$accept_attr = '.pdf';
$supported_text = 'Supported: PDF up to 50MB';
$download_url = '';
$error_msg = '';
$file_name = '';

$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

function get_gs_binary(): ?string {
    $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    if ($isWin) {
        $gsMatches = glob('C:\\Program Files\\gs\\gs*\\bin\\gswin64c.exe') ?: glob('C:\\Program Files (x86)\\gs\\gs*\\bin\\gswin32c.exe');
        if (!empty($gsMatches)) {
            rsort($gsMatches);
            return $gsMatches[0];
        }
        return null;
    }
    return 'gs';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'File upload failed. Please try again.';
    } else {
        $tmpPdf = null;
        $normalizedPdf = null;
        try {
            $password = $_POST['pdf_password'] ?? '';
            $confirmPassword = $_POST['pdf_password_confirm'] ?? '';

            if ($password === '') {
                throw new RuntimeException('Please enter a password to protect your PDF.');
            }
            if ($password !== $confirmPassword) {
                throw new RuntimeException('Passwords do not match. Please re-enter carefully.');
            }
            if (strlen($password) < 4) {
                throw new RuntimeException('Password must be at least 4 characters long.');
            }

            // Permissions selection
            $permissions = [];
            if (!empty($_POST['allow_print'])) {
                $permissions[] = 'print';
            }
            if (!empty($_POST['allow_copy'])) {
                $permissions[] = 'copy';
            }
            if (!empty($_POST['allow_modify'])) {
                $permissions[] = 'modify';
            }

            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time();
            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "prot_src_{$ts}.pdf";

            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF file.');
            }

            // Normalize PDF to 1.4 via Ghostscript so FPDI + TCPDF can encrypt any modern PDF
            $sourceForFpdi = $tmpPdf;
            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            $gs = get_gs_binary();

            if ($gs && function_exists('exec')) {
                $normalizedPdf = $outDir . DIRECTORY_SEPARATOR . "prot_norm_{$ts}.pdf";
                if ($isWin) {
                    $cmd = '"' . $gs . '" -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dNOPAUSE -dQUIET -dBATCH '
                         . '"-sOutputFile=' . $normalizedPdf . '" "' . $tmpPdf . '" 2>&1';
                } else {
                    $cmd = escapeshellarg($gs) . ' -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dNOPAUSE -dQUIET -dBATCH '
                         . escapeshellarg('-sOutputFile=' . $normalizedPdf) . ' ' . escapeshellarg($tmpPdf) . ' 2>&1';
                }
                exec($cmd);
                if (file_exists($normalizedPdf) && filesize($normalizedPdf) > 0) {
                    $sourceForFpdi = $normalizedPdf;
                }
            }

            $pdf = new \setasign\Fpdi\Tcpdf\Fpdi();
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetAutoPageBreak(false, 0);

            // Owner password unique banayein taake permissions enforce rahein
            $ownerPass = $password . '_owner_' . mt_rand(1000, 9999);
            $pdf->SetProtection($permissions, $password, $ownerPass, 1, null);

            $pageCount = $pdf->setSourceFile($sourceForFpdi);
            for ($p = 1; $p <= $pageCount; $p++) {
                $tpl = $pdf->importPage($p);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }

            $outName = "{$base}_protected_{$ts}.pdf";
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;
            $pdf->Output($outPath, 'F');

            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'Protect PDF', $download_url);
        } catch (Throwable $e) {
            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);
            $error_msg = 'Protect error: ' . $e->getMessage();
        }
    }

    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode([
            'ok' => $error_msg === '' && $download_url !== '',
            'download_url' => $download_url,
            'file_name' => $file_name,
            'error' => $error_msg
        ]);
        exit;
    }
}

include __DIR__ . '/layout/header.php';
?>
<style>
.pc-pass-wrap {
    position: relative;
    display: flex;
    align-items: center;
}
.pc-pass-wrap input {
    width: 100%;
    padding: 11px 42px 11px 14px;
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    font-size: 0.95rem;
    outline: none;
    transition: border-color 0.15s;
}
.pc-pass-wrap input:focus {
    border-color: var(--purple);
}
.pc-pass-toggle {
    position: absolute;
    right: 12px;
    background: none;
    border: none;
    color: #64748b;
    cursor: pointer;
    padding: 4px;
    font-size: 0.95rem;
}
.pc-strength-bar {
    height: 6px;
    background: #e2e8f0;
    border-radius: 99px;
    overflow: hidden;
    margin-top: 8px;
}
.pc-strength-fill {
    height: 100%;
    width: 0%;
    background: #ef4444;
    transition: width 0.2s, background 0.2s;
}
</style>

<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <a href="tools.php" class="pc-banner-back"><i class="fas fa-arrow-left"></i> Back to Tools</a>
            <h1><?= htmlspecialchars($tool_title) ?></h1>
            <p><?= htmlspecialchars($tool_subtitle) ?></p>
        </div>
        <div class="pc-banner-icon"><i class="fas <?= htmlspecialchars($tool_icon) ?>"></i></div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container">
        <div class="pc-workspace-card">
            <div id="pcErrorBox" class="alert alert-danger mb-4" style="<?= $error_msg ? '' : 'display:none;' ?>"><?= htmlspecialchars($error_msg) ?></div>

            <div id="pcCompletedView" style="<?= $download_url ? '' : 'display:none;' ?>">
                <div class="pc-success-circle"><i class="fas fa-check"></i></div>
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">PDF Protected Successfully!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your encrypted file <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download Protected PDF</a>
                    <a href="secure_pdf.php" class="pc-btn pc-btn-outline">Protect Another PDF</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>

            <form id="pcProtectForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcProtInput" id="pcDropzoneLabel" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select a PDF file to protect</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose PDF File</span>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                    </label>
                    <input type="file" id="pcProtInput" name="file" accept=".pdf" required style="display:none;">

                    <div id="pcProtWorkspace" style="display:none;">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;background:#f8fafc;padding:12px 16px;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:20px;">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <i class="fas fa-file-pdf" style="color:#ef4444;font-size:1.2rem;"></i>
                                <strong id="pcSelectedName" style="color:var(--purple);"></strong>
                                <span id="pcFileSizeBadge" style="background:#ede9fe;color:var(--purple);font-size:0.8rem;font-weight:700;padding:3px 10px;border-radius:20px;"></span>
                            </div>
                            <label for="pcProtInput" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;margin:0;cursor:pointer;">Change PDF</label>
                        </div>

                        <div style="max-width:480px;margin:0 auto;text-align:left;">
                            <h3 style="font-weight:800;color:var(--navy);font-size:1.15rem;margin-bottom:6px;text-align:center;">Set a password to protect your PDF</h3>
                            <p style="color:var(--text-muted);font-size:0.88rem;margin-bottom:20px;text-align:center;">Anyone opening this PDF will need to enter this password.</p>

                            <div style="margin-bottom:16px;">
                                <label for="pcPass1" style="font-weight:700;color:var(--navy);font-size:0.9rem;margin-bottom:6px;display:block;">Type Password</label>
                                <div class="pc-pass-wrap">
                                    <input type="password" id="pcPass1" name="pdf_password" placeholder="Enter strong password" required minlength="4">
                                    <button type="button" class="pc-pass-toggle" data-target="pcPass1" title="Show/Hide Password"><i class="fas fa-eye"></i></button>
                                </div>
                                <div class="pc-strength-bar"><div id="pcStrengthFill" class="pc-strength-fill"></div></div>
                                <div id="pcStrengthText" style="font-size:0.78rem;color:var(--text-muted);margin-top:4px;font-weight:600;">Minimum 4 characters</div>
                            </div>

                            <div style="margin-bottom:18px;">
                                <label for="pcPass2" style="font-weight:700;color:var(--navy);font-size:0.9rem;margin-bottom:6px;display:block;">Repeat Password</label>
                                <div class="pc-pass-wrap">
                                    <input type="password" id="pcPass2" name="pdf_password_confirm" placeholder="Repeat password" required minlength="4">
                                    <button type="button" class="pc-pass-toggle" data-target="pcPass2" title="Show/Hide Password"><i class="fas fa-eye"></i></button>
                                </div>
                                <div id="pcMatchHint" style="font-size:0.8rem;margin-top:5px;font-weight:600;"></div>
                            </div>

                            <div style="background:#f8fafc;padding:14px 16px;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:20px;">
                                <strong style="display:block;font-size:0.88rem;color:var(--navy);margin-bottom:10px;">Document Permissions (Optional):</strong>
                                <div style="display:flex;gap:16px;flex-wrap:wrap;font-size:0.86rem;color:var(--navy);">
                                    <label style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer;">
                                        <input type="checkbox" name="allow_print" value="1" checked style="accent-color:var(--purple);"> Allow Printing
                                    </label>
                                    <label style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer;">
                                        <input type="checkbox" name="allow_copy" value="1" checked style="accent-color:var(--purple);"> Allow Copy Text
                                    </label>
                                    <label style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer;">
                                        <input type="checkbox" name="allow_modify" value="1" style="accent-color:var(--purple);"> Allow Editing
                                    </label>
                                </div>
                            </div>

                            <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary" style="width:100%;">Protect PDF <i class="fas fa-lock"></i></button>
                        </div>
                    </div>

                    <?php if (empty($_SESSION['user_id']) && empty($_SESSION['user']) && empty($_SESSION['email']) && empty($_SESSION['logged_in'])): ?>
                        <p style="margin-top:16px;font-size:0.88rem;color:var(--text-muted);text-align:center;">
                            Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:600;text-decoration:underline;">Sign in</a> before converting.
                        </p>
                    <?php endif; ?>
                </div>

                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;">Encrypting Your PDF...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we apply password protection.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>

<script>
(function () {
    const input = document.getElementById('pcProtInput');
    const dropzoneLabel = document.getElementById('pcDropzoneLabel');
    const workspace = document.getElementById('pcProtWorkspace');
    const nameEl = document.getElementById('pcSelectedName');
    const sizeBadge = document.getElementById('pcFileSizeBadge');

    const pass1 = document.getElementById('pcPass1');
    const pass2 = document.getElementById('pcPass2');
    const strengthFill = document.getElementById('pcStrengthFill');
    const strengthText = document.getElementById('pcStrengthText');
    const matchHint = document.getElementById('pcMatchHint');

    const form = document.getElementById('pcProtectForm');
    const uploadView = document.getElementById('pcUploadView');
    const procView = document.getElementById('pcProcessingView');
    const ring = document.getElementById('pcProgressRing');
    const pctText = document.getElementById('pcProgressText');
    const doneView = document.getElementById('pcCompletedView');
    const errBox = document.getElementById('pcErrorBox');
    const dlLink = document.getElementById('pcDownloadLink');
    const doneName = document.getElementById('pcDoneFileName');

    const endpoint = window.location.pathname.split('/').pop() || 'protect.php';

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(2) + ' MB';
    }

    input.addEventListener('change', function () {
        errBox.style.display = 'none';
        if (!this.files.length) return;
        const file = this.files[0];
        nameEl.textContent = file.name;
        sizeBadge.textContent = formatBytes(file.size);
        dropzoneLabel.style.display = 'none';
        workspace.style.display = 'block';
        pass1.focus();
    });

    document.querySelectorAll('.pc-pass-toggle').forEach(btn => {
        btn.addEventListener('click', function () {
            const target = document.getElementById(this.dataset.target);
            const icon = this.querySelector('i');
            if (target.type === 'password') {
                target.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                target.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        });
    });

    function checkMatch() {
        if (!pass2.value) {
            matchHint.textContent = '';
            return;
        }
        if (pass1.value === pass2.value) {
            matchHint.textContent = 'Passwords match';
            matchHint.style.color = '#16a34a';
        } else {
            matchHint.textContent = 'Passwords do not match';
            matchHint.style.color = '#dc2626';
        }
    }

    pass1.addEventListener('input', function () {
        const val = this.value;
        let score = 0;
        if (val.length >= 4) score++;
        if (val.length >= 8) score++;
        if (/[A-Z]/.test(val) && /[0-9]/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;

        if (!val.length) {
            strengthFill.style.width = '0%';
            strengthText.textContent = 'Minimum 4 characters';
            strengthText.style.color = 'var(--text-muted)';
        } else if (score <= 1) {
            strengthFill.style.width = '30%';
            strengthFill.style.background = '#ef4444';
            strengthText.textContent = 'Weak password';
            strengthText.style.color = '#ef4444';
        } else if (score <= 2) {
            strengthFill.style.width = '65%';
            strengthFill.style.background = '#f59e0b';
            strengthText.textContent = 'Medium strength';
            strengthText.style.color = '#d97706';
        } else {
            strengthFill.style.width = '100%';
            strengthFill.style.background = '#16a34a';
            strengthText.textContent = 'Strong password';
            strengthText.style.color = '#16a34a';
        }
        checkMatch();
    });

    pass2.addEventListener('input', checkMatch);

    function setProgress(pct) {
        ring.style.background = `conic-gradient(#16a34a ${Math.round((pct/100)*360)}deg, #dcfce7 0deg)`;
        pctText.textContent = pct + '%';
        pctText.style.color = '#16a34a';
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        errBox.style.display = 'none';

        if (pass1.value !== pass2.value) {
            errBox.textContent = 'Passwords do not match. Please re-enter carefully.';
            errBox.style.display = 'block';
            pass2.focus();
            return;
        }

        uploadView.style.display = 'none';
        procView.style.display = 'block';
        setProgress(25);

        const xhr = new XMLHttpRequest();
        xhr.open('POST', endpoint, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.onprogress = function (ev) {
            if (ev.lengthComputable) {
                setProgress(Math.min(75, Math.round((ev.loaded / ev.total) * 75)));
            }
        };
        xhr.onload = function () {
            setProgress(100);
            try {
                const res = JSON.parse(xhr.responseText);
                if (res.ok) {
                    form.style.display = 'none';
                    doneName.textContent = res.file_name;
                    dlLink.href = res.download_url;
                    dlLink.download = res.file_name;
                    doneView.style.display = 'block';
                } else {
                    procView.style.display = 'none';
                    uploadView.style.display = 'block';
                    errBox.textContent = res.error || 'Protection failed.';
                    errBox.style.display = 'block';
                }
            } catch (err) {
                procView.style.display = 'none';
                uploadView.style.display = 'block';
                errBox.textContent = 'Unexpected server response.';
                errBox.style.display = 'block';
            }
        };
        xhr.onerror = function () {
            procView.style.display = 'none';
            uploadView.style.display = 'block';
            errBox.textContent = 'Network error occurred during upload.';
            errBox.style.display = 'block';
        };
        xhr.send(new FormData(form));
    });
})();
</script>
<?php include __DIR__ . '/layout/footer.php'; ?>
