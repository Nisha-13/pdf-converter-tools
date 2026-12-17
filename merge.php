<?php
$page_title = 'Merge PDF - PDFConvert';
require_once __DIR__ . '/libraries/fpdf186/fpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'Merge PDF Files';
$tool_subtitle = 'Combine multiple PDF documents into a single file.';
$tool_icon = 'fa-object-group';
$accept_attr = '.pdf';
$supported_text = 'Supported: Multiple PDF files up to 50MB';
$download_url = '';
$error_msg = '';
$file_name = '';

$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['files'])) {
    $files = $_FILES['files'];
    $count = is_array($files['name']) ? count($files['name']) : 0;

    $validTmpFiles = [];
    for ($i = 0; $i < $count; $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_OK && is_uploaded_file($files['tmp_name'][$i])) {
            $validTmpFiles[] = $files['tmp_name'][$i];
        }
    }

    if (count($validTmpFiles) < 2) {
        $error_msg = 'Please select at least 2 valid PDF files to merge.';
    } else {
        $copiedInputs = [];
        try {
            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $ts = time();
            $outName = 'merged_' . $ts . '.pdf';
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;
            $mergedSuccess = false;

            foreach ($validTmpFiles as $idx => $tmp) {
                $dest = $outDir . DIRECTORY_SEPARATOR . "merge_in_{$ts}_{$idx}.pdf";
                if (copy($tmp, $dest)) {
                    $copiedInputs[] = $dest;
                }
            }

            // 1. Primary Method: Ghostscript (Har PDF version ko bina compression error merge karta hai)
            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            $gs = null;
            if ($isWin) {
                $gsMatches = glob('C:\\Program Files\\gs\\gs*\\bin\\gswin64c.exe') ?: glob('C:\\Program Files (x86)\\gs\\gs*\\bin\\gswin32c.exe');
                if (!empty($gsMatches)) {
                    rsort($gsMatches);
                    $gs = $gsMatches[0];
                }
            } else {
                $gs = 'gs';
            }

            if ($gs && function_exists('exec') && count($copiedInputs) >= 2) {
                if ($isWin) {
                    $quotedInputs = array_map(fn($p) => '"' . $p . '"', $copiedInputs);
                    $cmd = '"' . $gs . '" -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite '
                         . '"-sOutputFile=' . $outPath . '" '
                         . implode(' ', $quotedInputs) . ' 2>&1';
                } else {
                    $quotedInputs = array_map('escapeshellarg', $copiedInputs);
                    $cmd = escapeshellarg($gs) . ' -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite '
                         . escapeshellarg('-sOutputFile=' . $outPath) . ' '
                         . implode(' ', $quotedInputs) . ' 2>&1';
                }
                exec($cmd, $gsOut, $gsCode);
                if (file_exists($outPath) && filesize($outPath) > 0) {
                    $mergedSuccess = true;
                }
            }

            // 2. Fallback Method: FPDI
            if (!$mergedSuccess) {
                $pdf = new \setasign\Fpdi\Fpdi();
                foreach ($copiedInputs as $inFile) {
                    $pageCount = $pdf->setSourceFile($inFile);
                    for ($p = 1; $p <= $pageCount; $p++) {
                        $tpl = $pdf->importPage($p);
                        $size = $pdf->getTemplateSize($tpl);
                        $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                        $pdf->useTemplate($tpl);
                    }
                }
                $pdf->Output('F', $outPath);
                $mergedSuccess = file_exists($outPath) && filesize($outPath) > 0;
            }

            foreach ($copiedInputs as $inFile) {
                if (file_exists($inFile)) {
                    @unlink($inFile);
                }
            }

            if (!$mergedSuccess) {
                throw new RuntimeException('Could not merge the selected PDF files.');
            }

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($outName, 'Merge PDF', $download_url);
        } catch (Throwable $e) {
            foreach ($copiedInputs as $inFile) {
                if (file_exists($inFile)) {
                    @unlink($inFile);
                }
            }
            $error_msg = 'Merge error: ' . $e->getMessage();
        }
    }

    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode([
            'ok' => $error_msg === '' && $download_url !== '',
            'download_url' => $download_url,
            'file_name' => $file_name,
            'error' => $error_msg,
        ]);
        exit;
    }
}

include __DIR__ . '/layout/header.php';
?>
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
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">Merge Completed!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your merged PDF <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download File</a>
                    <a href="merge.php" class="pc-btn pc-btn-outline">Merge More Files</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>

            <form id="pcMergeForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcMergeInput" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select 2 or more PDF files</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose PDF Files</span>
                        <div id="pcSelectedName" style="margin-top:14px;font-weight:600;color:var(--purple);"></div>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                        <input type="file" id="pcMergeInput" name="files[]" accept=".pdf" multiple required style="display:none;">
                    </label>
                    <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="display:none;width:100%;">Merge PDFs <i class="fas fa-arrow-right"></i></button>
                </div>
                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;" id="pcProcessingTitle">Uploading Your Files...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we merge your PDFs.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>
<script>
(function () {
    const input = document.getElementById('pcMergeInput');
    const nameEl = document.getElementById('pcSelectedName');
    const submitBtn = document.getElementById('pcSubmitBtn');
    const form = document.getElementById('pcMergeForm');
    const uploadView = document.getElementById('pcUploadView');
    const procView = document.getElementById('pcProcessingView');
    const ring = document.getElementById('pcProgressRing');
    const pctText = document.getElementById('pcProgressText');
    const doneView = document.getElementById('pcCompletedView');
    const errBox = document.getElementById('pcErrorBox');
    const dlLink = document.getElementById('pcDownloadLink');
    const doneName = document.getElementById('pcDoneFileName');

    function setProgress(pct) {
        ring.style.background = `conic-gradient(#16a34a ${Math.round((pct/100)*360)}deg, #dcfce7 0deg)`;
        pctText.textContent = pct + '%';
        pctText.style.color = '#16a34a';
    }

    input.addEventListener('change', function () {
        errBox.style.display = 'none';
        if (this.files.length >= 2) {
            nameEl.textContent = this.files.length + ' file(s) selected';
            nameEl.style.color = 'var(--purple)';
            submitBtn.style.display = 'inline-flex';
} else if (this.files.length === 1) {
nameEl.textContent = '1 file selected — please select at least 2 PDF files';
nameEl.style.color = '#dc2626';
submitBtn.style.display = 'none';
} else {
nameEl.textContent = '';
submitBtn.style.display = 'none';
}
});
form.addEventListener('submit', function (e) {
e.preventDefault();
errBox.style.display = 'none';
uploadView.style.display = 'none';
procView.style.display = 'block';
setProgress(25);
const xhr = new XMLHttpRequest();
xhr.open('POST', 'merge.php', true);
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
errBox.textContent = res.error || 'Merge failed.';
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

