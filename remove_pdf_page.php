<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$page_title = 'Remove PDF Pages - PDFConvert';
require_once __DIR__ . '/libraries/fpdf186/fpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'Remove PDF Pages';
$tool_subtitle = 'Click on pages or enter page numbers to remove them from your PDF, just like iLovePDF.';
$tool_icon = 'fa-trash-alt';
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

// 1. AJAX Preview Handler: Har page ka asli thumbnail render karke bhejta hai
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'preview' && isset($_FILES['file'])) {
    header('Content-Type: application/json');
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['ok' => false, 'error' => 'Failed to upload PDF for preview.']);
        exit;
    }

    $tmpPdf = null;
    $pattern = '';
    try {
        $outDir = __DIR__ . '/converted';
        if (!is_dir($outDir)) {
            @mkdir($outDir, 0777, true);
        }

        $ts = time() . '_' . mt_rand(100, 999);
        $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "rem_prev_{$ts}.pdf";
        $pattern = $outDir . DIRECTORY_SEPARATOR . "rem_page_{$ts}_%d.png";

        if (!copy($file['tmp_name'], $tmpPdf)) {
            throw new RuntimeException('Could not process uploaded PDF.');
        }

        $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        $gs = get_gs_binary();
        $pages = [];

        if ($gs && function_exists('exec')) {
            if ($isWin) {
                $cmd = '"' . $gs . '" -sDEVICE=png16m -r72 -dNOPAUSE -dQUIET -dBATCH '
                     . '"-sOutputFile=' . $pattern . '" "' . $tmpPdf . '" 2>&1';
            } else {
                $cmd = escapeshellarg($gs) . ' -sDEVICE=png16m -r72 -dNOPAUSE -dQUIET -dBATCH '
                     . escapeshellarg('-sOutputFile=' . $pattern) . ' ' . escapeshellarg($tmpPdf) . ' 2>&1';
            }
            exec($cmd);

            $i = 1;
            while (true) {
                $pngFile = $outDir . DIRECTORY_SEPARATOR . "rem_page_{$ts}_{$i}.png";
                if (!file_exists($pngFile)) {
                    break;
                }
                $pages[] = [
                    'page' => $i,
                    'thumb' => 'data:image/png;base64,' . base64_encode(file_get_contents($pngFile))
                ];
                @unlink($pngFile);
                $i++;
            }
        }

        if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);

        if (empty($pages)) {
            throw new RuntimeException('Could not render PDF thumbnails. Ensure Ghostscript is installed.');
        }

        echo json_encode([
            'ok' => true,
            'pages' => $pages
        ]);
    } catch (Throwable $e) {
        if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 2. Main Remove Pages Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'File upload failed.';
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
            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "rem_src_{$ts}.pdf";

            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF.');
            }

            $removeStr = trim($_POST['pages_to_remove'] ?? '');
            if ($removeStr === '') {
                throw new RuntimeException('Please select or enter at least one page to remove.');
            }

            $sourceForFpdi = $tmpPdf;
            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            $gs = get_gs_binary();

            if ($gs && function_exists('exec')) {
                $normalizedPdf = $outDir . DIRECTORY_SEPARATOR . "rem_norm_{$ts}.pdf";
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

            // Parse pages to remove (e.g. "1, 3-5")
            $toRemove = [];
            foreach (explode(',', $removeStr) as $part) {
                $part = trim($part);
                if ($part === '') continue;
                if (strpos($part, '-') !== false) {
                    [$s, $e] = array_map('intval', explode('-', $part, 2));
                    if ($s < 1 || $e < $s || $e > $pageCount) {
                        throw new RuntimeException("Invalid page range '{$part}'. Total pages: {$pageCount}.");
                    }
                    for ($k = $s; $k <= $e; $k++) {
                        $toRemove[$k] = true;
                    }
                } else {
                    $pNum = (int)$part;
                    if ($pNum < 1 || $pNum > $pageCount) {
                        throw new RuntimeException("Invalid page number '{$part}'. Total pages: {$pageCount}.");
                    }
                    $toRemove[$pNum] = true;
                }
            }

            if (empty($toRemove)) {
                throw new RuntimeException('Please select valid pages to remove.');
            }
            if (count($toRemove) >= $pageCount) {
                throw new RuntimeException('You cannot remove all pages. At least one page must remain.');
            }

            for ($p = 1; $p <= $pageCount; $p++) {
                if (isset($toRemove[$p])) {
                    continue;
                }
                $tpl = $pdf->importPage($p);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }

            $outName = "{$base}_removed_pages_{$ts}.pdf";
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;
            $pdf->Output('F', $outPath);

            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'Remove PDF Pages', $download_url);
        } catch (Throwable $e) {
            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);
            $error_msg = 'Error: ' . $e->getMessage();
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
.pc-rem-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 16px;
    background: #f1f5f9;
    padding: 20px;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    max-height: 540px;
    overflow-y: auto;
}
.pc-rem-card {
    position: relative;
    background: #fff;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    padding: 10px;
    cursor: pointer;
    transition: transform 0.15s, border-color 0.15s, box-shadow 0.15s;
    user-select: none;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.pc-rem-card:hover {
    border-color: #ef4444;
    box-shadow: 0 6px 18px rgba(239, 68, 68, 0.14);
}
.pc-rem-card.selected {
    border-color: #ef4444;
    background: #fef2f2;
}
.pc-rem-card.selected .pc-rem-thumb {
    opacity: 0.35;
}
.pc-rem-thumb {
    width: 100%;
    aspect-ratio: 1 / 1.38;
    object-fit: contain;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    transition: opacity 0.15s;
}
.pc-rem-overlay {
    display: none;
    position: absolute;
    inset: 10px 10px 34px 10px;
    align-items: center;
    justify-content: center;
    pointer-events: none;
}
.pc-rem-card.selected .pc-rem-overlay {
    display: flex;
}
.pc-rem-cross {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #ef4444;
    color: #fff;
    font-size: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
}
.pc-rem-badge {
    margin-top: 8px;
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--navy);
}
.pc-rem-card.selected .pc-rem-badge {
    color: #dc2626;
    text-decoration: line-through;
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
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">Pages Removed Successfully!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your file <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download Updated PDF</a>
                    <a href="remove_pdf_page.php" class="pc-btn pc-btn-outline">Edit Another PDF</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>

            <form id="pcRemoveForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcRemInput" id="pcDropzoneLabel" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select a PDF file</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose PDF File</span>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                    </label>
                    <input type="file" id="pcRemInput" name="file" accept=".pdf" required style="display:none;">

                    <div id="pcPreviewLoading" style="display:none;padding:30px 0;text-align:center;">
                        <div class="spinner-border text-primary mb-2" role="status"></div>
                        <p style="color:var(--text-muted);font-weight:600;margin:0;">Loading PDF pages...</p>
                    </div>

                    <div id="pcRemWorkspace" style="display:none;text-align:center;">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;background:#f8fafc;padding:12px 16px;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:16px;">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <strong id="pcSelectedName" style="color:var(--purple);"></strong>
                                <span id="pcPageCountBadge" style="background:#ede9fe;color:var(--purple);font-size:0.8rem;font-weight:700;padding:3px 10px;border-radius:20px;"></span>
                            </div>
                            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                <button type="button" id="pcClearSelBtn" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;">Clear Selection</button>
                                <label for="pcRemInput" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;margin:0;cursor:pointer;">Change PDF</label>
                            </div>
                        </div>

                        <div style="background:#f8fafc;padding:12px 16px;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:14px;display:flex;justify-content:center;align-items:center;gap:12px;flex-wrap:wrap;">
                            <label for="pcPagesToRemoveInput" style="font-weight:700;color:var(--navy);margin:0;">Pages to remove:</label>
                            <input type="text" id="pcPagesToRemoveInput" name="pages_to_remove" placeholder="e.g. 1, 3-5" required style="width:200px;padding:6px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.9rem;">
                            <span id="pcRemoveSummary" style="font-size:0.85rem;font-weight:600;color:#dc2626;">0 pages selected</span>
                        </div>

                        <p style="font-size:0.9rem;color:var(--text-muted);margin-bottom:14px;">
                            Click on the pages you want to remove (or type page numbers above):
                        </p>

                        <div id="pcRemGrid" class="pc-rem-grid"></div>

                        <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="width:100%;">Remove Selected Pages <i class="fas fa-arrow-right"></i></button>
                    </div>

                    <?php if (empty($_SESSION['user_id']) && empty($_SESSION['user']) && empty($_SESSION['email']) && empty($_SESSION['logged_in'])): ?>
                        <p style="margin-top:16px;font-size:0.88rem;color:var(--text-muted);text-align:center;">
                            Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:600;text-decoration:underline;">Sign in</a> before converting.
                        </p>
                    <?php endif; ?>
                </div>

                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;">Removing Selected Pages...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we create your updated PDF.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>

<script>
(function () {
    const input = document.getElementById('pcRemInput');
    const dropzoneLabel = document.getElementById('pcDropzoneLabel');
    const previewLoading = document.getElementById('pcPreviewLoading');
    const workspace = document.getElementById('pcRemWorkspace');
    const nameEl = document.getElementById('pcSelectedName');
    const pageBadge = document.getElementById('pcPageCountBadge');
    const grid = document.getElementById('pcRemGrid');
    const pagesInput = document.getElementById('pcPagesToRemoveInput');
    const summaryEl = document.getElementById('pcRemoveSummary');
    const clearBtn = document.getElementById('pcClearSelBtn');

    const form = document.getElementById('pcRemoveForm');
    const uploadView = document.getElementById('pcUploadView');
    const procView = document.getElementById('pcProcessingView');
    const ring = document.getElementById('pcProgressRing');
    const pctText = document.getElementById('pcProgressText');
    const doneView = document.getElementById('pcCompletedView');
    const errBox = document.getElementById('pcErrorBox');
    const dlLink = document.getElementById('pcDownloadLink');
    const doneName = document.getElementById('pcDoneFileName');

    const endpoint = window.location.pathname.split('/').pop() || 'remove-pages.php';

    let totalPages = 0;
    let selectedSet = new Set();

    function formatRanges(set) {
        const arr = Array.from(set).sort((a, b) => a - b);
        if (!arr.length) return '';
        const ranges = [];
        let start = arr[0];
        let prev = arr[0];
        for (let i = 1; i < arr.length; i++) {
            if (arr[i] === prev + 1) {
                prev = arr[i];
            } else {
                ranges.push(start === prev ? `${start}` : `${start}-${prev}`);
                start = prev = arr[i];
            }
        }
        ranges.push(start === prev ? `${start}` : `${start}-${prev}`);
        return ranges.join(', ');
    }

    function syncCardsAndSummary(updateTextInput) {
        document.querySelectorAll('.pc-rem-card').forEach(card => {
            const p = parseInt(card.dataset.page, 10);
            if (selectedSet.has(p)) {
                card.classList.add('selected');
            } else {
                card.classList.remove('selected');
            }
        });
        if (updateTextInput) {
            pagesInput.value = formatRanges(selectedSet);
        }
        const count = selectedSet.size;
        summaryEl.textContent = count + (count === 1 ? ' page selected to remove' : ' pages selected to remove');
    }

    pagesInput.addEventListener('input', function () {
        const newSet = new Set();
        const parts = this.value.split(',');
        parts.forEach(part => {
            part = part.trim();
            if (!part) return;
            if (part.includes('-')) {
                const [sStr, eStr] = part.split('-', 2);
                const s = parseInt(sStr, 10);
                const e = parseInt(eStr, 10);
                if (!isNaN(s) && !isNaN(e) && s >= 1 && e >= s && e <= totalPages) {
                    for (let k = s; k <= e; k++) newSet.add(k);
                }
            } else {
                const p = parseInt(part, 10);
                if (!isNaN(p) && p >= 1 && p <= totalPages) {
                    newSet.add(p);
                }
            }
        });
        selectedSet = newSet;
        syncCardsAndSummary(false);
    });

    clearBtn.addEventListener('click', function () {
        selectedSet.clear();
        syncCardsAndSummary(true);
    });

    function renderGrid(pages) {
        grid.innerHTML = '';
        pages.forEach(item => {
            const card = document.createElement('div');
            card.className = 'pc-rem-card';
            card.dataset.page = item.page;

            const img = document.createElement('img');
            img.className = 'pc-rem-thumb';
            img.src = item.thumb;
            img.alt = 'Page ' + item.page;

            const overlay = document.createElement('div');
            overlay.className = 'pc-rem-overlay';
            overlay.innerHTML = '<div class="pc-rem-cross"><i class="fas fa-times"></i></div>';

            const badge = document.createElement('div');
            badge.className = 'pc-rem-badge';
            badge.textContent = 'Page ' + item.page;

            card.appendChild(img);
            card.appendChild(overlay);
            card.appendChild(badge);

            card.addEventListener('click', function () {
                const p = item.page;
                if (selectedSet.has(p)) {
                    selectedSet.delete(p);
                } else {
                    if (selectedSet.size + 1 >= totalPages) {
                        alert('You cannot remove all pages. At least one page must remain.');
                        return;
                    }
                    selectedSet.add(p);
                }
                syncCardsAndSummary(true);
            });

            grid.appendChild(card);
        });
        syncCardsAndSummary(true);
    }

    input.addEventListener('change', function () {
        errBox.style.display = 'none';
        if (!this.files.length) return;

        const file = this.files[0];
        nameEl.textContent = file.name;
        dropzoneLabel.style.display = 'none';
        workspace.style.display = 'none';
        previewLoading.style.display = 'block';
        selectedSet.clear();

        const fd = new FormData();
        fd.append('action', 'preview');
        fd.append('file', file);

        const xhr = new XMLHttpRequest();
        xhr.open('POST', endpoint, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.onload = function () {
            previewLoading.style.display = 'none';
            try {
                const res = JSON.parse(xhr.responseText);
                if (res.ok && Array.isArray(res.pages)) {
                    totalPages = res.pages.length;
                    pageBadge.textContent = totalPages + (totalPages === 1 ? ' page' : ' pages');
                    workspace.style.display = 'block';
                    renderGrid(res.pages);
                } else {
                    dropzoneLabel.style.display = 'block';
                    errBox.textContent = res.error || 'Could not load PDF pages.';
                    errBox.style.display = 'block';
                }
            } catch (e) {
                dropzoneLabel.style.display = 'block';
                errBox.textContent = 'Preview error occurred.';
                errBox.style.display = 'block';
            }
        };
        xhr.onerror = function () {
            previewLoading.style.display = 'none';
            dropzoneLabel.style.display = 'block';
            errBox.textContent = 'Network error while loading pages.';
            errBox.style.display = 'block';
        };
        xhr.send(fd);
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
                    errBox.textContent = res.error || 'Failed to remove pages.';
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
