<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$page_title = 'Crop PDF - PDFConvert';
require_once __DIR__ . '/libraries/fpdf186/fpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';
$tool_title = 'Crop PDF';
$tool_subtitle = 'Drag and resize the crop area visually on your PDF page, just like iLovePDF.';
$tool_icon = 'fa-crop';
$accept_attr = '.pdf';
$supported_text = 'Supported: PDF up to 50MB';
$download_url = '';
$error_msg = '';
$file_name = '';
$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
// Ghostscript path helper
function get_ghostscript_path(): ?string {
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
// 1. AJAX Preview Handler: Requested page ki asli image bana kar bhejta hai
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'preview' && isset($_FILES['file'])) {
    header('Content-Type: application/json');
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['ok' => false, 'error' => 'Failed to load PDF for preview.']);
        exit;
    }

    $reqPage = max(1, (int)($_POST['page'] ?? 1));
    $tmpPdf = null;
    $tmpPng = null;
    try {
        $outDir = __DIR__ . '/converted';
        if (!is_dir($outDir)) {
            @mkdir($outDir, 0777, true);
        }

        $ts = time() . '_' . mt_rand(100, 999);
        $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "prev_{$ts}.pdf";
        $tmpPng = $outDir . DIRECTORY_SEPARATOR . "prev_{$ts}.png";

        if (!copy($file['tmp_name'], $tmpPdf)) {
            throw new RuntimeException('Could not read uploaded PDF.');
        }

        $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        $gs = get_ghostscript_path();
        $pageCount = 1;
        $imgBase64 = '';

        if ($gs && function_exists('exec')) {
            // Total pages count
            $cmdCount = ($isWin ? '"' . $gs . '"' : escapeshellarg($gs))
                      . ' -q -dNODISPLAY -dNOSAFER -c '
                      . ($isWin
                          ? '"(' . str_replace('\\', '/', $tmpPdf) . ') (r) file runpdfbegin pdfpagecount = quit"'
                          : escapeshellarg('(' . $tmpPdf . ') (r) file runpdfbegin pdfpagecount = quit'))
                      . ' 2>&1';
            exec($cmdCount, $cntOut);
            foreach ($cntOut as $line) {
                if (ctype_digit(trim($line))) {
                    $pageCount = (int)trim($line);
                    break;
                }
            }

            if ($reqPage > $pageCount) {
                $reqPage = $pageCount;
            }

            // Render requested page to PNG at 120 DPI
            if ($isWin) {
                $cmdImg = '"' . $gs . '" -sDEVICE=png16m -r120 -dFirstPage=' . $reqPage . ' -dLastPage=' . $reqPage . ' -dNOPAUSE -dQUIET -dBATCH '
                        . '"-sOutputFile=' . $tmpPng . '" "' . $tmpPdf . '" 2>&1';
            } else {
                $cmdImg = escapeshellarg($gs) . ' -sDEVICE=png16m -r120 -dFirstPage=' . $reqPage . ' -dLastPage=' . $reqPage . ' -dNOPAUSE -dQUIET -dBATCH '
                        . escapeshellarg('-sOutputFile=' . $tmpPng) . ' ' . escapeshellarg($tmpPdf) . ' 2>&1';
            }
            exec($cmdImg);

            if (file_exists($tmpPng) && filesize($tmpPng) > 0) {
                $imgBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($tmpPng));
            }
        }
        if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
        if ($tmpPng && file_exists($tmpPng)) @unlink($tmpPng);
        echo json_encode([
            'ok' => $imgBase64 !== '',
            'preview_url' => $imgBase64,
            'page_count' => $pageCount,
            'current_page' => $reqPage
        ]);
    } catch (Throwable $e) {
        if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
        if ($tmpPng && file_exists($tmpPng)) @unlink($tmpPng);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
// 2. Main Crop Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'File upload failed. Please try again.';
    } else {
        $tmpPdf = null;
        $normalizedPdf = null;
        try {
            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time();
            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "src_crop_{$ts}.pdf";

            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF file.');
            }

            $rx = max(0.0, min(0.95, (float)($_POST['crop_x_pct'] ?? 0.05)));
            $ry = max(0.0, min(0.95, (float)($_POST['crop_y_pct'] ?? 0.05)));
            $rw = max(0.05, min(1.0 - $rx, (float)($_POST['crop_w_pct'] ?? 0.90)));
            $rh = max(0.05, min(1.0 - $ry, (float)($_POST['crop_h_pct'] ?? 0.90)));

            $applyMode = $_POST['apply_mode'] ?? 'all';
            $customPagesStr = trim($_POST['custom_pages'] ?? '');

            $sourceForFpdi = $tmpPdf;
            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            $gs = get_ghostscript_path();

            if ($gs && function_exists('exec')) {
                $normalizedPdf = $outDir . DIRECTORY_SEPARATOR . "norm_crop_{$ts}.pdf";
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

            $pdf = new \setasign\Fpdi\Fpdi();
            $pdf->SetAutoPageBreak(false, 0);
            $pageCount = $pdf->setSourceFile($sourceForFpdi);

            $targetPages = [];
            if ($applyMode === 'custom') {
                if ($customPagesStr === '') {
                    throw new RuntimeException('Please enter page numbers to crop (e.g. 1, 3-5).');
                }
                foreach (explode(',', $customPagesStr) as $part) {
                    $part = trim($part);
                    if (strpos($part, '-') !== false) {
                        [$s, $e] = array_map('intval', explode('-', $part, 2));
                        if ($s < 1 || $e < $s || $e > $pageCount) {
                            throw new RuntimeException("Invalid page range '{$part}'. Total pages: {$pageCount}.");
                        }
                        for ($k = $s; $k <= $e; $k++) {
                            $targetPages[$k] = true;
                        }
                    } else {
                        $pNum = (int)$part;
                        if ($pNum < 1 || $pNum > $pageCount) {
                            throw new RuntimeException("Invalid page number '{$part}'. Total pages: {$pageCount}.");
                        }
                        $targetPages[$pNum] = true;
                    }
                }
            }

            for ($p = 1; $p <= $pageCount; $p++) {
                $tpl = $pdf->importPage($p);
                $size = $pdf->getTemplateSize($tpl);
                $origW = $size['width'];
                $origH = $size['height'];

                $shouldCrop = ($applyMode === 'all') || isset($targetPages[$p]);

                if ($shouldCrop) {
                    $cropLeft = $origW * $rx;
                    $cropTop  = $origH * $ry;
                    $newW     = $origW * $rw;
                    $newH     = $origH * $rh;

                    if ($newW < 10 || $newH < 10) {
                        throw new RuntimeException("Selected crop area is too small on page {$p}.");
                    }

                    $orientation = ($newW > $newH) ? 'L' : 'P';
                    $pdf->AddPage($orientation, [$newW, $newH]);
                    $pdf->useTemplate($tpl, -$cropLeft, -$cropTop, $origW, $origH);
                } else {
                    $pdf->AddPage($size['orientation'], [$origW, $origH]);
                    $pdf->useTemplate($tpl, 0, 0, $origW, $origH);
                }
            }

            $outName = "{$base}_cropped_{$ts}.pdf";
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;
            $pdf->Output('F', $outPath);

            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'Crop PDF', $download_url);
        } catch (Throwable $e) {
            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);
            $error_msg = 'Crop error: ' . $e->getMessage();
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
.pc-crop-stage {
    position: relative;
    display: inline-block;
    user-select: none;
    touch-action: none;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.15);
    border-radius: 6px;
    overflow: hidden;
    background: #fff;
    max-width: 100%;
}
.pc-crop-stage img {
    display: block;
    max-width: 520px;
    width: 100%;
    height: auto;
    pointer-events: none;
}
.pc-crop-selection {
    position: absolute;
    border: 2px solid #7c3aed;
    box-shadow: 0 0 0 9999px rgba(15, 23, 42, 0.52);
    cursor: move;
    box-sizing: border-box;
}
.pc-crop-grid {
    position: absolute;
    inset: 0;
    pointer-events: none;
    background-image:
        linear-gradient(to right, rgba(124, 58, 237, 0.35) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(124, 58, 237, 0.35) 1px, transparent 1px);
    background-size: 33.33% 33.33%;
}
.pc-handle {
    position: absolute;
    width: 12px;
    height: 12px;
    background: #fff;
    border: 2px solid #7c3aed;
    border-radius: 2px;
    z-index: 5;
}
.pc-handle.nw { top: -6px; left: -6px; cursor: nwse-resize; }
.pc-handle.ne { top: -6px; right: -6px; cursor: nesw-resize; }
.pc-handle.sw { bottom: -6px; left: -6px; cursor: nesw-resize; }
.pc-handle.se { bottom: -6px; right: -6px; cursor: nwse-resize; }
.pc-handle.n  { top: -6px; left: 50%; transform: translateX(-50%); cursor: ns-resize; }
.pc-handle.s  { bottom: -6px; left: 50%; transform: translateX(-50%); cursor: ns-resize; }
.pc-handle.w  { top: 50%; left: -6px; transform: translateY(-50%); cursor: ew-resize; }
.pc-handle.e  { top: 50%; right: -6px; transform: translateY(-50%); cursor: ew-resize; }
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
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">PDF Cropped Successfully!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your file <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download Cropped PDF</a>
                    <a href="crop-pdf.php" class="pc-btn pc-btn-outline">Crop Another PDF</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>
            <form id="pcCropForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcCropInput" id="pcDropzoneLabel" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select a PDF file to crop</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose PDF File</span>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                    </label>
                    <input type="file" id="pcCropInput" name="file" accept=".pdf" required style="display:none;">
                    <div id="pcPreviewLoading" style="display:none;padding:30px 0;text-align:center;">
                        <div class="spinner-border text-primary mb-2" role="status"></div>
                        <p style="color:var(--text-muted);font-weight:600;margin:0;">Rendering PDF page preview...</p>
                    </div>
                    <div id="pcCropWorkspace" style="display:none;text-align:center;">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;background:#f8fafc;padding:12px 16px;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:16px;">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <strong id="pcSelectedName" style="color:var(--purple);"></strong>
                                <span id="pcPageCountBadge" style="background:#ede9fe;color:var(--purple);font-size:0.8rem;font-weight:700;padding:3px 10px;border-radius:20px;"></span>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <button type="button" id="pcResetBoxBtn" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;">Reset Selection</button>
                                <label for="pcCropInput" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;margin:0;cursor:pointer;">Change PDF</label>
                            </div>
                        </div>
                        <p style="font-size:0.9rem;color:var(--text-muted);margin-bottom:14px;">
                            Drag the box or pull any corner/edge handle to select the exact area you want to keep:
                        </p>
                        <div style="background:#f1f5f9;padding:20px;border-radius:12px;border:1px solid #e2e8f0;overflow:auto;">
                            <div id="pcCropStage" class="pc-crop-stage">
                                <img id="pcPdfPreviewImg" src="" alt="PDF Page Preview">
                                <div id="pcCropBox" class="pc-crop-selection">
                                    <div class="pc-crop-grid"></div>
                                    <div class="pc-handle nw" data-dir="nw"></div>
                                    <div class="pc-handle ne" data-dir="ne"></div>
                                    <div class="pc-handle sw" data-dir="sw"></div>
                                    <div class="pc-handle se" data-dir="se"></div>
                                    <div class="pc-handle n" data-dir="n"></div>
                                    <div class="pc-handle s" data-dir="s"></div>
                                    <div class="pc-handle w" data-dir="w"></div>
                                    <div class="pc-handle e" data-dir="e"></div>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="crop_x_pct" id="cropXPct" value="0.08">
                        <input type="hidden" name="crop_y_pct" id="cropYPct" value="0.08">
                        <input type="hidden" name="crop_w_pct" id="cropWPct" value="0.84">
                        <input type="hidden" name="crop_h_pct" id="cropHPct" value="0.84">
                        <div style="margin-top:18px;background:#f8fafc;padding:14px 18px;border-radius:10px;border:1px solid #e2e8f0;display:flex;justify-content:center;align-items:center;gap:18px;flex-wrap:wrap;">
                            <strong style="color:var(--navy);font-size:0.92rem;">Apply Crop To:</strong>
                            <label style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer;font-weight:600;color:var(--navy);">
                                <input type="radio" id="modeAll" name="apply_mode" value="all" checked style="accent-color:var(--purple);">
                                All pages
                            </label>
                            <label style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer;font-weight:600;color:var(--navy);">
                                <input type="radio" id="modeCustom" name="apply_mode" value="custom" style="accent-color:var(--purple);">
                                Specific pages:
                            </label>
                            <input type="text" id="inCustomPages" name="custom_pages" placeholder="e.g. 1, 3-5" disabled style="width:140px;padding:6px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.88rem;">
                        </div>
                        <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="width:100%;">Crop PDF <i class="fas fa-arrow-right"></i></button>
                    </div>
                    <?php if (empty($_SESSION['user_id']) && empty($_SESSION['user']) && empty($_SESSION['email']) && empty($_SESSION['logged_in'])): ?>
                        <p style="margin-top:16px;font-size:0.88rem;color:var(--text-muted);text-align:center;">
                            Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:600;text-decoration:underline;">Sign in</a> before converting.
                        </p>
                    <?php endif; ?>
                </div>
                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;">Cropping Your PDF...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we crop your selected area.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>
<script>
(function () {
    const input = document.getElementById('pcCropInput');
    const dropzoneLabel = document.getElementById('pcDropzoneLabel');
    const previewLoading = document.getElementById('pcPreviewLoading');
    const workspace = document.getElementById('pcCropWorkspace');
    const nameEl = document.getElementById('pcSelectedName');
    const pageBadge = document.getElementById('pcPageCountBadge');
    const resetBtn = document.getElementById('pcResetBoxBtn');
    const stage = document.getElementById('pcCropStage');
    const previewImg = document.getElementById('pcPdfPreviewImg');
    const cropBox = document.getElementById('pcCropBox');
    const xPctIn = document.getElementById('cropXPct');
    const yPctIn = document.getElementById('cropYPct');
    const wPctIn = document.getElementById('cropWPct');
    const hPctIn = document.getElementById('cropHPct');
    const modeAll = document.getElementById('modeAll');
    const modeCustom = document.getElementById('modeCustom');
    const inCustomPages = document.getElementById('inCustomPages');
    const form = document.getElementById('pcCropForm');
    const uploadView = document.getElementById('pcUploadView');
    const procView = document.getElementById('pcProcessingView');
    const ring = document.getElementById('pcProgressRing');
    const pctText = document.getElementById('pcProgressText');
    const doneView = document.getElementById('pcCompletedView');
    const errBox = document.getElementById('pcErrorBox');
    const dlLink = document.getElementById('pcDownloadLink');
    const doneName = document.getElementById('pcDoneFileName');
    const endpoint = window.location.pathname.split('/').pop() || 'crop.php';
    let box = { x: 30, y: 30, w: 240, h: 320 };
    let action = null;
    let startPt = { x: 0, y: 0 };
    let startBox = { x: 0, y: 0, w: 0, h: 0 };
    function syncBoxUI() {
        const sw = stage.clientWidth;
        const sh = stage.clientHeight;
        if (!sw || !sh) return;
        cropBox.style.left = box.x + 'px';
        cropBox.style.top = box.y + 'px';
        cropBox.style.width = box.w + 'px';
        cropBox.style.height = box.h + 'px';
        xPctIn.value = (box.x / sw).toFixed(5);
        yPctIn.value = (box.y / sh).toFixed(5);
        wPctIn.value = (box.w / sw).toFixed(5);
        hPctIn.value = (box.h / sh).toFixed(5);
    }
    function resetBox() {
        const sw = stage.clientWidth || 400;
        const sh = stage.clientHeight || 550;
        const padX = Math.round(sw * 0.08);
        const padY = Math.round(sh * 0.08);
        box = {
            x: padX,
            y: padY,
            w: Math.max(40, sw - padX * 2),
            h: Math.max(40, sh - padY * 2)
        };
        syncBoxUI();
    }
    resetBtn.addEventListener('click', resetBox);
    function getClientPos(e) {
        if (e.touches && e.touches.length) {
            return { x: e.touches[0].clientX, y: e.touches[0].clientY };
        }
        return { x: e.clientX, y: e.clientY };
    }
    function onPointerDown(e) {
        const target = e.target;
        if (target.classList.contains('pc-handle')) {
            action = target.getAttribute('data-dir');
        } else if (target === cropBox || cropBox.contains(target)) {
            action = 'move';
        } else {
            return;
        }
        e.preventDefault();
        startPt = getClientPos(e);
        startBox = { ...box };
    }
    function onPointerMove(e) {
        if (!action) return;
        e.preventDefault();
        const pt = getClientPos(e);
        const dx = pt.x - startPt.x;
        const dy = pt.y - startPt.y;
        const sw = stage.clientWidth;
        const sh = stage.clientHeight;
        const minSize = 30;
        if (action === 'move') {
            box.x = Math.max(0, Math.min(sw - startBox.w, startBox.x + dx));
            box.y = Math.max(0, Math.min(sh - startBox.h, startBox.y + dy));
        } else {
            let { x, y, w, h } = startBox;
            if (action.includes('e')) {
                w = Math.max(minSize, Math.min(sw - x, w + dx));
            }
            if (action.includes('s')) {
                h = Math.max(minSize, Math.min(sh - y, h + dy));
            }
            if (action.includes('w')) {
                const maxDx = w - minSize;
                const clampedDx = Math.max(-x, Math.min(maxDx, dx));
                x += clampedDx;
                w -= clampedDx;
            }
            if (action.includes('n')) {
                const maxDy = h - minSize;
                const clampedDy = Math.max(-y, Math.min(maxDy, dy));
                y += clampedDy;
                h -= clampedDy;
            }
            box = { x, y, w, h };
        }
        syncBoxUI();
    }
    function onPointerUp() {
        action = null;
    }
    cropBox.addEventListener('mousedown', onPointerDown);
    cropBox.addEventListener('touchstart', onPointerDown, { passive: false });
    window.addEventListener('mousemove', onPointerMove);
    window.addEventListener('touchmove', onPointerMove, { passive: false });
    window.addEventListener('mouseup', onPointerUp);
    window.addEventListener('touchend', onPointerUp);
    let currentPreviewPage = 1;
    let totalPdfPages = 1;
    let pageTimer = null;
    function loadPreviewPage(pageNum, resetSelection) {
        if (!input.files.length) return;
        const file = input.files[0];
        const targetPage = Math.max(1, Math.min(totalPdfPages || 9999, parseInt(pageNum, 10) || 1));
        errBox.style.display = 'none';
        if (resetSelection) {
            dropzoneLabel.style.display = 'none';
            workspace.style.display = 'none';
            previewLoading.style.display = 'block';
        } else {
            previewImg.style.opacity = '0.45';
        }
        const fd = new FormData();
        fd.append('action', 'preview');
        fd.append('page', targetPage);
        fd.append('file', file);
        const xhr = new XMLHttpRequest();
        xhr.open('POST', endpoint, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.onload = function () {
            previewLoading.style.display = 'none';
            previewImg.style.opacity = '1';
            try {
                const res = JSON.parse(xhr.responseText);
                if (res.ok && res.preview_url) {
                    totalPdfPages = res.page_count || 1;
                    currentPreviewPage = res.current_page || targetPage;
                    pageBadge.textContent = 'Page ' + currentPreviewPage + ' of ' + totalPdfPages;
                    previewImg.onload = function () {
                        workspace.style.display = 'block';
                        if (resetSelection) {
                            resetBox();
                        } else {
                            syncBoxUI();
                        }
                    };
                    previewImg.src = res.preview_url;
                } else {
                    if (resetSelection) dropzoneLabel.style.display = 'block';
                    errBox.textContent = res.error || 'Could not preview PDF.';
                    errBox.style.display = 'block';
                }
            } catch (e) {
                if (resetSelection) dropzoneLabel.style.display = 'block';
                errBox.textContent = 'Preview error occurred.';
                errBox.style.display = 'block';
            }
        };
        xhr.onerror = function () {
            previewLoading.style.display = 'none';
            previewImg.style.opacity = '1';
            if (resetSelection) dropzoneLabel.style.display = 'block';
            errBox.textContent = 'Network error while loading preview.';
            errBox.style.display = 'block';
        };
        xhr.send(fd);
    }
    input.addEventListener('change', function () {
        if (!this.files.length) return;
        nameEl.textContent = this.files[0].name;
        totalPdfPages = 1;
        currentPreviewPage = 1;
        loadPreviewPage(1, true);
    });

    function parseFirstPageFromInput(val) {
        const match = String(val || '').match(/\d+/);
        return match ? parseInt(match[0], 10) : 1;
    }
    inCustomPages.addEventListener('input', function () {
        clearTimeout(pageTimer);
        const p = parseFirstPageFromInput(this.value);
        if (p >= 1 && p <= totalPdfPages && p !== currentPreviewPage) {
            pageTimer = setTimeout(function () {
                loadPreviewPage(p, false);
            }, 400);
        }
    });

    modeAll.addEventListener('change', function () {
        inCustomPages.disabled = true;
        inCustomPages.required = false;
        if (currentPreviewPage !== 1) {
            loadPreviewPage(1, false);
        }
    });
    modeCustom.addEventListener('change', function () {
        inCustomPages.disabled = false;
        inCustomPages.required = true;
        inCustomPages.focus();
        const p = parseFirstPageFromInput(inCustomPages.value);
        if (p >= 1 && p <= totalPdfPages && p !== currentPreviewPage) {
            loadPreviewPage(p, false);
        }
    });

    function setProgress(pct) {
        ring.style.background = `conic-gradient(#16a34a ${Math.round((pct/100)*360)}deg, #dcfce7 0deg)`;
        pctText.textContent = pct + '%';
        pctText.style.color = '#16a34a';
    }
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        syncBoxUI();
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
                    errBox.textContent = res.error || 'Crop failed.';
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
