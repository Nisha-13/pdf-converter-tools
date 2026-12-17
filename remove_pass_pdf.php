<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$page_title = 'Unlock PDF - PDFConvert';
require_once __DIR__ . '/libraries/fpdf186/fpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'Unlock PDF';
$tool_subtitle = 'Remove PDF password security, giving you the freedom to use your PDFs as you want.';
$tool_icon = 'fa-unlock';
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
        $outPath = null;
        try {
            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time();
            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "unlk_src_{$ts}.pdf";
            $outName = "{$base}_unlocked_{$ts}.pdf";
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;

            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF file.');
            }

            // Check if PDF has /Encrypt dictionary
            $rawHeader = file_get_contents($tmpPdf);
            $isEncrypted = ($rawHeader !== false && strpos($rawHeader, '/Encrypt') !== false);

            $pdfPassword = trim($_POST['pdf_password'] ?? '');
            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            $gs = get_gs_binary();
            $unlocked = false;

            if ($gs && function_exists('exec')) {
                $passArg = '';
                if ($pdfPassword !== '') {
                    if ($isWin) {
                        $safePass = str_replace('"', '""', $pdfPassword);
                        $passArg = '"-sPDFPassword=' . $safePass . '" ';
                    } else {
                        $passArg = escapeshellarg('-sPDFPassword=' . $pdfPassword) . ' ';
                    }
                }

                // Step 1: Verify password and read page count (without -dQUIET so password errors are caught)
                if ($isWin) {
                    $checkCmd = '"' . $gs . '" -dNODISPLAY -dNOSAFER -dBATCH -dNOPAUSE '
                              . $passArg
                              . '-c "(' . str_replace('\\', '/', $tmpPdf) . ') (r) file runpdfbegin pdfpagecount == quit" 2>&1';
                } else {
                    $checkCmd = escapeshellarg($gs) . ' -dNODISPLAY -dNOSAFER -dBATCH -dNOPAUSE '
                              . $passArg
                              . '-c ' . escapeshellarg('(' . $tmpPdf . ') (r) file runpdfbegin pdfpagecount == quit') . ' 2>&1';
                }

                $checkOut = [];
                $checkCode = 0;
                exec($checkCmd, $checkOut, $checkCode);
                $checkText = strtolower(implode(' ', $checkOut));

                $validPageCount = 0;
                foreach ($checkOut as $line) {
                    if (ctype_digit(trim($line))) {
                        $validPageCount = (int)trim($line);
                    }
                }

                if ($checkCode !== 0 || $validPageCount < 1 || strpos($checkText, 'password') !== false || strpos($checkText, 'error') !== false) {
                    if ($pdfPassword === '') {
                        throw new RuntimeException('This PDF is password-protected. Please enter the correct password first.');
                    } else {
                        throw new RuntimeException('Incorrect password. Please enter the correct PDF password to unlock.');
                    }
                }

                // Step 2: Password verified -> write unlocked PDF
                if ($isWin) {
                    $cmd = '"' . $gs . '" -sDEVICE=pdfwrite -dNOPAUSE -dQUIET -dBATCH '
                         . $passArg
                         . '"-sOutputFile=' . $outPath . '" "' . $tmpPdf . '" 2>&1';
                } else {
                    $cmd = escapeshellarg($gs) . ' -sDEVICE=pdfwrite -dNOPAUSE -dQUIET -dBATCH '
                         . $passArg
                         . escapeshellarg('-sOutputFile=' . $outPath) . ' ' . escapeshellarg($tmpPdf) . ' 2>&1';
                }

                $gsOutput = [];
                $exitCode = 0;
                exec($cmd, $gsOutput, $exitCode);

                if ($exitCode === 0 && file_exists($outPath) && filesize($outPath) > 0) {
                    $unlocked = true;
                } else {
                    if (file_exists($outPath)) @unlink($outPath);
                    throw new RuntimeException('Incorrect password or failed to decrypt PDF.');
                }
            }

            // Fallback via FPDI ONLY if PDF is NOT encrypted and Ghostscript wasn't available
            if (!$unlocked) {
                if ($isEncrypted) {
                    throw new RuntimeException('Ghostscript is required to unlock password-protected PDFs.');
                }
                $pdf = new \setasign\Fpdi\Fpdi();
                $pdf->SetAutoPageBreak(false, 0);
                $pageCount = $pdf->setSourceFile($tmpPdf);
                for ($p = 1; $p <= $pageCount; $p++) {
                    $tpl = $pdf->importPage($p);
                    $size = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($tpl);
                }
                $pdf->Output('F', $outPath);
            }

            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'Unlock PDF', $download_url);
        } catch (Throwable $e) {
            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($outPath && file_exists($outPath)) @unlink($outPath);
            $msg = $e->getMessage();
            if (stripos($msg, 'encrypted') !== false || stripos($msg, 'compression') !== false) {
                $msg = 'Incorrect password or encrypted PDF cannot be unlocked without the valid password.';
            }
            $error_msg = $msg;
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
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">PDF Unlocked Successfully!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your unlocked file <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download Unlocked PDF</a>
                    <a href="remove_pass_pdf.php" class="pc-btn pc-btn-outline">Unlock Another PDF</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>

            <form id="pcUnlockForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcUnlkInput" id="pcDropzoneLabel" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select a PDF file to unlock</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose PDF File</span>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                    </label>
                    <input type="file" id="pcUnlkInput" name="file" accept=".pdf" required style="display:none;">

                    <div id="pcUnlkWorkspace" style="display:none;">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;background:#f8fafc;padding:12px 16px;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:20px;">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <i class="fas fa-file-pdf" style="color:#ef4444;font-size:1.2rem;"></i>
                                <strong id="pcSelectedName" style="color:var(--purple);"></strong>
                                <span id="pcFileSizeBadge" style="background:#ede9fe;color:var(--purple);font-size:0.78rem;font-weight:700;padding:3px 10px;border-radius:20px;"></span>
                            </div>
                            <label for="pcUnlkInput" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;margin:0;cursor:pointer;">Change PDF</label>
                        </div>

                        <div style="max-width:480px;margin:0 auto;text-align:left;background:#f8fafc;padding:22px;border-radius:12px;border:1px solid #e2e8f0;">
                            <h4 style="font-weight:700;color:var(--navy);margin-bottom:4px;font-size:1.05rem;">Enter PDF Password (If Protected)</h4>
                            <p style="font-size:0.86rem;color:var(--text-muted);margin-bottom:16px;">If the PDF requires a password to open, type it below. If it only has print/copy restrictions, leave this blank.</p>

                            <div style="margin-bottom:10px;">
                                <label for="pcUnlkPass" style="font-weight:600;color:var(--navy);font-size:0.88rem;margin-bottom:6px;display:block;">PDF Password</label>
                                <div class="pc-pass-wrap">
                                    <input type="password" id="pcUnlkPass" name="pdf_password" placeholder="Enter PDF password (optional)">
                                    <button type="button" id="pcToggleUnlkPass" class="pc-pass-toggle" title="Show/Hide"><i class="fas fa-eye"></i></button>
                                </div>
                            </div>
                        </div>

                        <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="width:100%;">Unlock PDF <i class="fas fa-unlock"></i></button>
                    </div>

                    <?php if (empty($_SESSION['user_id']) && empty($_SESSION['user']) && empty($_SESSION['email']) && empty($_SESSION['logged_in'])): ?>
                        <p style="margin-top:16px;font-size:0.88rem;color:var(--text-muted);text-align:center;">
                            Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:600;text-decoration:underline;">Sign in</a> before converting.
                        </p>
                    <?php endif; ?>
                </div>

                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;">Unlocking Your PDF...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we remove password &amp; restrictions.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>

<script>
(function () {
    const input = document.getElementById('pcUnlkInput');
    const dropzoneLabel = document.getElementById('pcDropzoneLabel');
    const workspace = document.getElementById('pcUnlkWorkspace');
    const nameEl = document.getElementById('pcSelectedName');
    const sizeBadge = document.getElementById('pcFileSizeBadge');

    const passInput = document.getElementById('pcUnlkPass');
    const toggleBtn = document.getElementById('pcToggleUnlkPass');

    const form = document.getElementById('pcUnlockForm');
    const uploadView = document.getElementById('pcUploadView');
    const procView = document.getElementById('pcProcessingView');
    const ring = document.getElementById('pcProgressRing');
    const pctText = document.getElementById('pcProgressText');
    const doneView = document.getElementById('pcCompletedView');
    const errBox = document.getElementById('pcErrorBox');
    const dlLink = document.getElementById('pcDownloadLink');
    const doneName = document.getElementById('pcDoneFileName');

    const endpoint = window.location.pathname.split('/').pop() || 'unlock.php';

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
        passInput.focus();
    });

    toggleBtn.addEventListener('click', function () {
        const icon = this.querySelector('i');
        if (passInput.type === 'password') {
            passInput.type = 'text';
            icon.classList.replace('fa-eye', 'fa-eye-slash');
        } else {
            passInput.type = 'password';
            icon.classList.replace('fa-eye-slash', 'fa-eye');
        }
    });

    function setProgress(pct) {
        ring.style.background = `conic-gradient(#16a34a ${Math.round((pct/100)*360)}deg, #dcfce7 0deg)`;
        pctText.textContent = pct + '%';
        pctText.style.color = '#16a34a';
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        errBox.style.display = 'none';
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
                    errBox.textContent = res.error || 'Unlock failed.';
                    errBox.style.display = 'block';
                    passInput.focus();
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
