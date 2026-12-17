<?php
$page_title = 'JPG to PDF Converter - PDFConvert';
require_once __DIR__ . '/libraries/tcpdf/tcpdf.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'JPG to PDF Converter';
$tool_subtitle = 'Convert single or multiple JPG and PNG images into one PDF document.';
$tool_icon = 'fa-file-pdf';
$accept_attr = '.jpg,.jpeg,.png';
$supported_text = 'Supported: JPG, JPEG, PNG up to 50MB (single or multiple images)';
$download_url = '';
$error_msg = '';
$file_name = '';

$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['files'])) {
    $files = $_FILES['files'];
    $count = is_array($files['name']) ? count($files['name']) : 0;

    $validImages = [];
    for ($i = 0; $i < $count; $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_OK && is_uploaded_file($files['tmp_name'][$i])) {
            $info = @getimagesize($files['tmp_name'][$i]);
            if ($info !== false && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                $validImages[] = [
                    'tmp' => $files['tmp_name'][$i],
                    'name' => $files['name'][$i],
                    'width' => $info[0],
                    'height' => $info[1]
                ];
            }
        }
    }

    if (empty($validImages)) {
        $error_msg = 'Please select at least 1 valid JPG, JPEG, or PNG image.';
    } else {
        try {
            $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->SetPrintHeader(false);
            $pdf->SetPrintFooter(false);
            $pdf->SetMargins(0, 0, 0);
            $pdf->SetAutoPageBreak(false, 0);

            foreach ($validImages as $img) {
                $imgW = $img['width'];
                $imgH = $img['height'];
                $orientation = ($imgW > $imgH) ? 'L' : 'P';

                $pdf->AddPage($orientation, 'A4');

                $pageW = $pdf->getPageWidth();
                $pageH = $pdf->getPageHeight();
                $margin = 10;

                $maxW = $pageW - ($margin * 2);
                $maxH = $pageH - ($margin * 2);

                $ratio = min($maxW / $imgW, $maxH / $imgH);
                $finalW = $imgW * $ratio;
                $finalH = $imgH * $ratio;

                $posX = ($pageW - $finalW) / 2;
                $posY = ($pageH - $finalH) / 2;

                $pdf->Image($img['tmp'], $posX, $posY, $finalW, $finalH, '', '', '', true, 300, '', false, false, 0, false, false, false);
            }

            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $firstBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($validImages[0]['name'], PATHINFO_FILENAME));
            $prefix = (count($validImages) === 1) ? $firstBase : ($firstBase . '_images');
            $outName = $prefix . '_' . time() . '.pdf';
            $outPath = $outDir . '/' . $outName;
            $pdf->Output($outPath, 'F');

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($outName, 'JPG to PDF', $download_url);
        } catch (Throwable $e) {
            $error_msg = 'Conversion error: ' . $e->getMessage();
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
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">Conversion Completed!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your PDF <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download PDF</a>
                    <a href="jpg-to-pdf.php" class="pc-btn pc-btn-outline">Convert More Images</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>

            <form id="pcImgForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcImgInput" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select one or multiple images</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose Images</span>
                        <div id="pcSelectedName" style="margin-top:14px;font-weight:600;color:var(--purple);"></div>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                        <input type="file" id="pcImgInput" name="files[]" accept=".jpg,.jpeg,.png" multiple required style="display:none;">
                    </label>
                    <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="display:none;width:100%;">Convert to PDF <i class="fas fa-arrow-right"></i></button>
                </div>

                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;">Creating Your PDF...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we combine your images into a PDF.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>

<script>
(function () {
    const input = document.getElementById('pcImgInput');
    const nameEl = document.getElementById('pcSelectedName');
    const submitBtn = document.getElementById('pcSubmitBtn');
    const form = document.getElementById('pcImgForm');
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
        if (this.files.length === 1) {
            nameEl.textContent = this.files[0].name;
            submitBtn.style.display = 'inline-flex';
        } else if (this.files.length > 1) {
            nameEl.textContent = this.files.length + ' images selected';
            submitBtn.style.display = 'inline-flex';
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
        xhr.open('POST', window.location.pathname.split('/').pop() || 'jpg-to-pdf.php', true);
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
errBox.textContent = res.error || 'Conversion failed.';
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
