<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$page_title = 'Sign PDF - PDFConvert';
require_once __DIR__ . '/libraries/fpdf186/fpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';
$tool_title = 'Sign PDF';
$tool_subtitle = 'Draw, type, or upload your signature and place it anywhere on your PDF, just like iLovePDF.';
$tool_icon = 'fa-signature';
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
        $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "sign_prev_{$ts}.pdf";
        $tmpPng = $outDir . DIRECTORY_SEPARATOR . "sign_prev_{$ts}.png";
        if (!copy($file['tmp_name'], $tmpPdf)) {
            throw new RuntimeException('Could not read uploaded PDF.');
        }
        $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        $gs = get_gs_binary();
        $pageCount = 1;
        $imgBase64 = '';
        if ($gs && function_exists('exec')) {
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
// 2. Main Sign PDF Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'File upload failed. Please try again.';
    } else {
        $tmpPdf = null;
        $normalizedPdf = null;
        $sigPngPath = null;
        try {
            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }
            $sigDataUrl = $_POST['signature_data'] ?? '';
            if (strpos($sigDataUrl, 'data:image/png;base64,') !== 0) {
                throw new RuntimeException('Please create or draw your signature first.');
            }
            $pngBinary = base64_decode(substr($sigDataUrl, strlen('data:image/png;base64,')));
            if ($pngBinary === false || strlen($pngBinary) < 100) {
                throw new RuntimeException('Signature image is empty. Please draw, type, or upload a signature.');
            }
            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time() . '_' . mt_rand(100, 999);
            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "sign_src_{$ts}.pdf";
            $sigPngPath = $outDir . DIRECTORY_SEPARATOR . "sign_img_{$ts}.png";
            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF file.');
            }
            file_put_contents($sigPngPath, $pngBinary);
            $rx = max(0.0, min(0.95, (float)($_POST['sig_x_pct'] ?? 0.55)));
            $ry = max(0.0, min(0.95, (float)($_POST['sig_y_pct'] ?? 0.78)));
            $rw = max(0.05, min(1.0 - $rx, (float)($_POST['sig_w_pct'] ?? 0.30)));
            $rh = max(0.03, min(1.0 - $ry, (float)($_POST['sig_h_pct'] ?? 0.12)));
            $pageMode = $_POST['page_mode'] ?? 'current';
            $targetPageNum = max(1, (int)($_POST['target_page'] ?? 1));
            $sourceForFpdi = $tmpPdf;
            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            $gs = get_gs_binary();
            if ($gs && function_exists('exec')) {
                $normalizedPdf = $outDir . DIRECTORY_SEPARATOR . "sign_norm_{$ts}.pdf";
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
            if ($targetPageNum > $pageCount) {
                $targetPageNum = $pageCount;
            }
            for ($p = 1; $p <= $pageCount; $p++) {
                $tpl = $pdf->importPage($p);
                $size = $pdf->getTemplateSize($tpl);
                $w = $size['width'];
                $h = $size['height'];
                $pdf->AddPage($size['orientation'], [$w, $h]);
                $pdf->useTemplate($tpl, 0, 0, $w, $h);
                $shouldSign = false;
                if ($pageMode === 'all') {
                    $shouldSign = true;
                } elseif ($pageMode === 'last' && $p === $pageCount) {
                    $shouldSign = true;
                } elseif ($pageMode === 'current' && $p === $targetPageNum) {
                    $shouldSign = true;
                }
                if ($shouldSign) {
                    $sigX = $w * $rx;
                    $sigY = $h * $ry;
                    $sigW = $w * $rw;
                    $sigH = $h * $rh;
                    $pdf->Image($sigPngPath, $sigX, $sigY, $sigW, $sigH, 'PNG');
                }
            }
            $outName = "{$base}_signed_" . time() . ".pdf";
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;
            $pdf->Output('F', $outPath);
            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);
            if ($sigPngPath && file_exists($sigPngPath)) @unlink($sigPngPath);
            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'Sign PDF', $download_url);
        } catch (Throwable $e) {
            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);
            if ($sigPngPath && file_exists($sigPngPath)) @unlink($sigPngPath);
            $error_msg = 'Sign error: ' . $e->getMessage();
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
<link rel="preconnect" href="https://googleapis.com">
<link href="https://googleapis.com" rel="stylesheet">
<style>
.pc-sign-tabs {
    display: flex;
    gap: 8px;
    justify-content: center;
    margin-bottom: 14px;
    flex-wrap: wrap;
}
.pc-sign-tab {
    padding: 8px 16px;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    background: #fff;
    color: var(--navy);
    font-weight: 600;
    font-size: 0.88rem;
    cursor: pointer;
    transition: all 0.15s;
}
.pc-sign-tab.active {
    background: var(--purple);
    border-color: var(--purple);
    color: #fff;
}
.pc-pad-box {
    background: #fff;
    border: 2px dashed #cbd5e1;
    border-radius: 10px;
    padding: 10px;
    display: inline-block;
    max-width: 100%;
}
#pcDrawCanvas {
    background: #ffffff;
    border-radius: 6px;
    cursor: crosshair;
    touch-action: none;
    max-width: 100%;
}
.pc-color-dot {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    border: 2px solid #fff;
    box-shadow: 0 0 0 1.5px #cbd5e1;
    cursor: pointer;
    display: inline-block;
}
.pc-color-dot.active {
    box-shadow: 0 0 0 2.5px var(--purple);
    transform: scale(1.1);
}
.pc-sign-stage {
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
.pc-sign-stage img.pc-page-img {
    display: block;
    max-width: 500px;
    width: 100%;
    height: auto;
    pointer-events: none;
}
.pc-sig-overlay {
    position: absolute;
    border: 2px dashed #7c3aed;
    background: rgba(124, 58, 237, 0.08);
    cursor: move;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    justify-content: center;
}
.pc-sig-overlay img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    pointer-events: none;
}
.pc-sig-resize {
    position: absolute;
    right: -7px;
    bottom: -7px;
    width: 14px;
    height: 14px;
    background: #7c3aed;
    border: 2px solid #fff;
    border-radius: 50%;
    cursor: nwse-resize;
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
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">PDF Signed Successfully!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your signed file <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download Signed PDF</a>
                    <a href="sign_pdf.php" class="pc-btn pc-btn-outline">Sign Another PDF</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>
            <form id="pcSignForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcSignInput" id="pcDropzoneLabel" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select a PDF file to sign</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose PDF File</span>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                    </label>
                    <input type="file" id="pcSignInput" name="file" accept=".pdf" required style="display:none;">
                    <div id="pcPreviewLoading" style="display:none;padding:30px 0;text-align:center;">
                        <div class="spinner-border text-primary mb-2" role="status"></div>
                        <p style="color:var(--text-muted);font-weight:600;margin:0;">Rendering PDF page preview...</p>
                    </div>
                    <div id="pcSignWorkspace" style="display:none;text-align:center;">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;background:#f8fafc;padding:12px 16px;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:18px;">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <strong id="pcSelectedName" style="color:var(--purple);"></strong>
                                <span id="pcPageCountBadge" style="background:#ede9fe;color:var(--purple);font-size:0.8rem;font-weight:700;padding:3px 10px;border-radius:20px;"></span>
                            </div>
                            <label for="pcSignInput" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;margin:0;cursor:pointer;">Change PDF</label>
                        </div>
                        <div style="background:#f8fafc;padding:18px;border-radius:12px;border:1px solid #e2e8f0;margin-bottom:18px;">
                            <h4 style="font-weight:700;color:var(--navy);font-size:1rem;margin-bottom:12px;">1. Create Your Signature</h4>
                            <div class="pc-sign-tabs">
                                <button type="button" class="pc-sign-tab active" data-tab="draw"><i class="fas fa-pen"></i> Draw</button>
                                <button type="button" class="pc-sign-tab" data-tab="type"><i class="fas fa-font"></i> Type</button>
                                <button type="button" class="pc-sign-tab" data-tab="upload"><i class="fas fa-image"></i> Upload Image</button>
                            </div>
                            <div id="tabDraw">
                                <div class="pc-pad-box">
                                    <canvas id="pcDrawCanvas" width="420" height="130"></canvas>
                                </div>
                                <div style="display:flex;justify-content:center;align-items:center;gap:14px;margin-top:10px;">
                                    <span style="font-size:0.84rem;font-weight:600;color:var(--navy);">Ink Color:</span>
                                    <span class="pc-color-dot active" data-color="#1e1b4b" style="background:#1e1b4b;" title="Navy"></span>
                                    <span class="pc-color-dot" data-color="#1d4ed8" style="background:#1d4ed8;" title="Blue"></span>
                                    <span class="pc-color-dot" data-color="#0f172a" style="background:#0f172a;" title="Black"></span>
                                    <span class="pc-color-dot" data-color="#dc2626" style="background:#dc2626;" title="Red"></span>
                                    <button type="button" id="pcClearPadBtn" class="pc-btn pc-btn-outline" style="padding:4px 12px;font-size:0.82rem;">Clear Pad</button>
                                </div>
                            </div>
                            <div id="tabType" style="display:none;max-width:440px;margin:0 auto;">
                                <input type="text" id="pcTypeSigInput" placeholder="Type your full name..." style="width:100%;padding:10px 14px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:1rem;margin-bottom:10px;">
                                <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
                                    <select id="pcTypeFont" style="padding:7px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.88rem;">
                                        <option value="'Dancing Script', cursive">Dancing Script</option>
                                        <option value="'Great Vibes', cursive">Great Vibes</option>
                                        <option value="'Caveat', cursive">Caveat</option>
                                        <option value="Georgia, serif">Classic Serif</option>
                                    </select>
                                    <select id="pcTypeColor" style="padding:7px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.88rem;">
                                        <option value="#1e1b4b">Royal Navy</option>
                                        <option value="#1d4ed8">Blue Ink</option>
                                        <option value="#0f172a">Black Ink</option>
                                        <option value="#dc2626">Red Ink</option>
                                    </select>
                                </div>
                            </div>
                            <div id="tabUpload" style="display:none;max-width:420px;margin:0 auto;">
                                <input type="file" id="pcUploadSigFile" accept="image/png,image/jpeg,image/webp" class="form-control">
                                <div style="font-size:0.8rem;color:var(--text-muted);margin-top:6px;">Upload a transparent PNG or signature photo</div>
                            </div>
                        </div>
                        <h4 style="font-weight:700;color:var(--navy);font-size:1rem;margin-bottom:6px;">2. Drag &amp; Resize Signature on PDF Page</h4>
                        <p style="font-size:0.88rem;color:var(--text-muted);margin-bottom:14px;">
                            Drag the signature box to position it, or pull the bottom-right dot to resize:
                        </p>
                        <div style="background:#f1f5f9;padding:20px;border-radius:12px;border:1px solid #e2e8f0;overflow:auto;">
                            <div id="pcSignStage" class="pc-sign-stage">
                                <img id="pcPdfPreviewImg" class="pc-page-img" src="" alt="PDF Page Preview">
                                <div id="pcSigBox" class="pc-sig-overlay">
                                    <img id="pcSigOverlayImg" src="" alt="Signature" style="display:none;">
                                    <div id="pcSigResize" class="pc-sig-resize" title="Resize signature"></div>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="signature_data" id="pcSignatureData" value="">
                        <input type="hidden" name="sig_x_pct" id="sigXPct" value="0.55">
                        <input type="hidden" name="sig_y_pct" id="sigYPct" value="0.78">
                        <input type="hidden" name="sig_w_pct" id="sigWPct" value="0.30">
                        <input type="hidden" name="sig_h_pct" id="sigHPct" value="0.10">
                        <div style="margin-top:18px;background:#f8fafc;padding:14px 18px;border-radius:10px;border:1px solid #e2e8f0;display:flex;justify-content:center;align-items:center;gap:16px;flex-wrap:wrap;">
                            <strong style="color:var(--navy);font-size:0.9rem;">Place On:</strong>
                            <label style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer;font-weight:600;color:var(--navy);">
                                <input type="radio" name="page_mode" value="current" checked style="accent-color:var(--purple);">
                                Page <input type="number" id="pcTargetPage" name="target_page" value="1" min="1" style="width:62px;padding:4px 8px;border:1px solid #cbd5e1;border-radius:6px;text-align:center;">
                            </label>
                            <label style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer;font-weight:600;color:var(--navy);">
                                <input type="radio" name="page_mode" value="last" style="accent-color:var(--purple);">
                                Last page only
                            </label>
                            <label style="display:flex;align-items:center;gap:6px;margin:0;cursor:pointer;font-weight:600;color:var(--navy);">
                                <input type="radio" name="page_mode" value="all" style="accent-color:var(--purple);">
                                All pages
                            </label>
                        </div>
                        <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="width:100%;">Sign PDF <i class="fas fa-signature"></i></button>
                    </div>
                    <?php if (empty($_SESSION['user_id']) && empty($_SESSION['user']) && empty($_SESSION['email']) && empty($_SESSION['logged_in'])): ?>
                        <p style="margin-top:16px;font-size:0.88rem;color:var(--text-muted);text-align:center;">
                            Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:600;text-decoration:underline;">Sign in</a> before converting.
                        </p>
                    <?php endif; ?>
                </div>
                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;">Signing Your PDF...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we embed your signature onto the document.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>
<script>
(function () {
    const input = document.getElementById('pcSignInput');
    const dropzoneLabel = document.getElementById('pcDropzoneLabel');
    const previewLoading = document.getElementById('pcPreviewLoading');
    const workspace = document.getElementById('pcSignWorkspace');
    const nameEl = document.getElementById('pcSelectedName');
    const pageBadge = document.getElementById('pcPageCountBadge');
    const targetPageIn = document.getElementById('pcTargetPage');
    const stage = document.getElementById('pcSignStage');
    const previewImg = document.getElementById('pcPdfPreviewImg');
    const sigBox = document.getElementById('pcSigBox');
    const sigOverlayImg = document.getElementById('pcSigOverlayImg');
    const sigResize = document.getElementById('pcSigResize');
    const sigDataIn = document.getElementById('pcSignatureData');
    const xPctIn = document.getElementById('sigXPct');
    const yPctIn = document.getElementById('sigYPct');
    const wPctIn = document.getElementById('sigWPct');
    const hPctIn = document.getElementById('sigHPct');
    const drawCanvas = document.getElementById('pcDrawCanvas');
    const ctx = drawCanvas.getContext('2d');
    const clearPadBtn = document.getElementById('pcClearPadBtn');
    const typeInput = document.getElementById('pcTypeSigInput');
    const typeFont = document.getElementById('pcTypeFont');
    const typeColor = document.getElementById('pcTypeColor');
    const uploadSigFile = document.getElementById('pcUploadSigFile');
    const form = document.getElementById('pcSignForm');
    const uploadView = document.getElementById('pcUploadView');
    const procView = document.getElementById('pcProcessingView');
    const ring = document.getElementById('pcProgressRing');
    const pctText = document.getElementById('pcProgressText');
    const doneView = document.getElementById('pcCompletedView');
    const errBox = document.getElementById('pcErrorBox');
    const dlLink = document.getElementById('pcDownloadLink');
    const doneName = document.getElementById('pcDoneFileName');
    const endpoint = window.location.pathname.split('/').pop() || 'sign.php';
    let activeTab = 'draw';
    let inkColor = '#1e1b4b';
    let drawing = false;
    let hasDrawn = false;
    let uploadedDataUrl = '';
    let totalPdfPages = 1;
    let currentPreviewPage = 1;
    function updateSignaturePreview(dataUrl) {
        sigDataIn.value = dataUrl || '';
        if (dataUrl) {
            sigOverlayImg.src = dataUrl;
            sigOverlayImg.style.display = 'block';
        } else {
            sigOverlayImg.style.display = 'none';
        }
    }
    document.querySelectorAll('.pc-sign-tab').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.pc-sign-tab').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            activeTab = this.dataset.tab;
            document.getElementById('tabDraw').style.display = activeTab === 'draw' ? 'block' : 'none';
            document.getElementById('tabType').style.display = activeTab === 'type' ? 'block' : 'none';
            document.getElementById('tabUpload').style.display = activeTab === 'upload' ? 'block' : 'none';

            if (activeTab === 'draw') {
                updateSignaturePreview(hasDrawn ? drawCanvas.toDataURL('image/png') : '');
            } else if (activeTab === 'type') {
                renderTypedSignature();
            } else {
                updateSignaturePreview(uploadedDataUrl);
            }
        });
    });
    function getPadPos(e) {
        const rect = drawCanvas.getBoundingClientRect();
        const scaleX = drawCanvas.width / rect.width;
        const scaleY = drawCanvas.height / rect.height;
        const clientX = e.touches ? e.touches[0].clientX : e.clientX;
        const clientY = e.touches ? e.touches[0].clientY : e.clientY;
        return {
            x: (clientX - rect.left) * scaleX,
            y: (clientY - rect.top) * scaleY
        };
    }
    drawCanvas.addEventListener('mousedown', e => {
        drawing = true;
                hasDrawn = true;
        const pt = getPadPos(e);
        ctx.beginPath();
        ctx.moveTo(pt.x, pt.y);
    }, { passive: false });
    function moveDraw(e) {
        if (!drawing) return;
        if (e.touches) e.preventDefault();
        const pt = getPadPos(e);
        ctx.lineWidth = 3;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = inkColor;
        ctx.lineTo(pt.x, pt.y);
        ctx.stroke();
    }
    drawCanvas.addEventListener('mousemove', moveDraw);
    drawCanvas.addEventListener('touchmove', moveDraw, { passive: false });
    function endDraw() {
        if (!drawing) return;
        drawing = false;
        updateSignaturePreview(drawCanvas.toDataURL('image/png'));
    }
    window.addEventListener('mouseup', endDraw);
    window.addEventListener('touchend', endDraw);
    document.querySelectorAll('.pc-color-dot').forEach(dot => {
        dot.addEventListener('click', function () {
            document.querySelectorAll('.pc-color-dot').forEach(d => d.classList.remove('active'));
            this.classList.add('active');
            inkColor = this.dataset.color;
        });
    });
    clearPadBtn.addEventListener('click', function () {
        ctx.clearRect(0, 0, drawCanvas.width, drawCanvas.height);
        hasDrawn = false;
        updateSignaturePreview('');
    });
    function renderTypedSignature() {
        const text = typeInput.value.trim();
        if (!text) {
            updateSignaturePreview('');
            return;
        }
        const tempCanvas = document.createElement('canvas');
        tempCanvas.width = 480;
        tempCanvas.height = 140;
        const tctx = tempCanvas.getContext('2d');
        tctx.clearRect(0, 0, tempCanvas.width, tempCanvas.height);
        tctx.fillStyle = typeColor.value;
        tctx.font = '56px ' + typeFont.value;
        tctx.textAlign = 'center';
        tctx.textBaseline = 'middle';
        tctx.fillText(text, tempCanvas.width / 2, tempCanvas.height / 2);
        updateSignaturePreview(tempCanvas.toDataURL('image/png'));
    }
    typeInput.addEventListener('input', renderTypedSignature);
    typeFont.addEventListener('change', renderTypedSignature);
    typeColor.addEventListener('change', renderTypedSignature);
    uploadSigFile.addEventListener('change', function () {
        if (!this.files.length) return;
        const reader = new FileReader();
        reader.onload = function (ev) {
            const img = new Image();
            img.onload = function () {
                const c = document.createElement('canvas');
                c.width = img.width;
                c.height = img.height;
                c.getContext('2d').drawImage(img, 0, 0);
                uploadedDataUrl = c.toDataURL('image/png');
                updateSignaturePreview(uploadedDataUrl);
            };
            img.src = ev.target.result;
        };
        reader.readAsDataURL(this.files[0]);
    });
    let box = { x: 220, y: 380, w: 160, h: 58 };
    let dragMode = null;
    let startPt = { x: 0, y: 0 };
    let startBox = { x: 0, y: 0, w: 0, h: 0 };
    function syncSigBox() {
        const sw = stage.clientWidth;
        const sh = stage.clientHeight;
        if (!sw || !sh) return;
        sigBox.style.left = box.x + 'px';
        sigBox.style.top = box.y + 'px';
        sigBox.style.width = box.w + 'px';
        sigBox.style.height = box.h + 'px';
        xPctIn.value = (box.x / sw).toFixed(5);
        yPctIn.value = (box.y / sh).toFixed(5);
        wPctIn.value = (box.w / sw).toFixed(5);
        hPctIn.value = (box.h / sh).toFixed(5);
    }
    function resetSigPosition() {
        const sw = stage.clientWidth || 420;
        const sh = stage.clientHeight || 560;
        box = {
            x: Math.round(sw * 0.52),
            y: Math.round(sh * 0.78),
            w: Math.round(sw * 0.34),
            h: Math.round(sh * 0.10)
        };
        syncSigBox();
    }
    sigBox.addEventListener('mousedown', e => {
        e.preventDefault();
        dragMode = (e.target === sigResize) ? 'resize' : 'move';
        startPt = { x: e.clientX, y: e.clientY };
        startBox = { ...box };
    });
    sigBox.addEventListener('touchstart', e => {
        e.preventDefault();
        dragMode = (e.target === sigResize) ? 'resize' : 'move';
        startPt = { x: e.touches[0].clientX, y: e.touches[0].clientY };
        startBox = { ...box };
    }, { passive: false });
    function onBoxMove(e) {
        if (!dragMode) return;
        const cx = e.touches ? e.touches[0].clientX : e.clientX;
        const cy = e.touches ? e.touches[0].clientY : e.clientY;
        const dx = cx - startPt.x;
        const dy = cy - startPt.y;
        const sw = stage.clientWidth;
        const sh = stage.clientHeight;
        if (dragMode === 'move') {
            box.x = Math.max(0, Math.min(sw - startBox.w, startBox.x + dx));
            box.y = Math.max(0, Math.min(sh - startBox.h, startBox.y + dy));
        } else {
            box.w = Math.max(50, Math.min(sw - startBox.x, startBox.w + dx));
            box.h = Math.max(24, Math.min(sh - startBox.y, startBox.h + dy));
        }
        syncSigBox();
    }
    window.addEventListener('mousemove', onBoxMove);
    window.addEventListener('touchmove', onBoxMove, { passive: false });
    window.addEventListener('mouseup', () => { dragMode = null; });
    window.addEventListener('touchend', () => { dragMode = null; });
    function loadPreviewPage(pageNum, isInitial) {
        if (!input.files.length) return;
        errBox.style.display = 'none';
        if (isInitial) {
            dropzoneLabel.style.display = 'none';
            workspace.style.display = 'none';
            previewLoading.style.display = 'block';
        } else {
            previewImg.style.opacity = '0.45';
        }
        const fd = new FormData();
        fd.append('action', 'preview');
        fd.append('page', pageNum);
        fd.append('file', input.files[0]);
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
                    currentPreviewPage = res.current_page || 1;
                    targetPageIn.max = totalPdfPages;
                    targetPageIn.value = currentPreviewPage;
                    pageBadge.textContent = 'Page ' + currentPreviewPage + ' of ' + totalPdfPages;
                    previewImg.onload = function () {
                        workspace.style.display = 'block';
                        if (isInitial) resetSigPosition();
                        else syncSigBox();
                    };
                    previewImg.src = res.preview_url;
                } else {
                    if (isInitial) dropzoneLabel.style.display = 'block';
                    errBox.textContent = res.error || 'Could not preview PDF.';
                    errBox.style.display = 'block';
                }
            } catch (e) {
                if (isInitial) dropzoneLabel.style.display = 'block';
                errBox.textContent = 'Preview error occurred.';
                errBox.style.display = 'block';
            }
        };
        xhr.send(fd);
    }
    input.addEventListener('change', function () {
        if (!this.files.length) return;
        nameEl.textContent = this.files[0].name;
        loadPreviewPage(1, true);
    });
    targetPageIn.addEventListener('change', function () {
        const p = Math.max(1, Math.min(totalPdfPages, parseInt(this.value, 10) || 1));
        this.value = p;
        if (p !== currentPreviewPage) {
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
        if (!sigDataIn.value) {
            errBox.textContent = 'Please draw, type, or upload your signature before signing.';
            errBox.style.display = 'block';
            return;
        }
        syncSigBox();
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
                    errBox.textContent = res.error || 'Signing failed.';
                    errBox.style.display = 'block';
                }
            } catch (err) {
                procView.style.display = 'none';
                uploadView.style.display = 'block';
                errBox.textContent = 'Unexpected server response.';
                errBox.style.display = 'block';
}
};
xhr.send(new FormData(form));
});
})();
</script>
<?php include __DIR__ . '/layout/footer.php'; ?>
