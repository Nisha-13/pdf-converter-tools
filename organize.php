<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$page_title = 'Organize PDF - PDFConvert';
require_once __DIR__ . '/libraries/fpdf186/fpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'Organize PDF';
$tool_subtitle = 'Sort, add and delete PDF pages. Drag and drop page thumbnails just like iLovePDF.';
$tool_icon = 'fa-sort-alpha-down';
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
        $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "org_prev_{$ts}.pdf";
        $pattern = $outDir . DIRECTORY_SEPARATOR . "org_page_{$ts}_%d.png";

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
                $pngFile = $outDir . DIRECTORY_SEPARATOR . "org_page_{$ts}_{$i}.png";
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

// 2. Main Organize Handler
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
            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "org_src_{$ts}.pdf";

            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF.');
            }

            $orderJson = $_POST['page_order'] ?? '[]';
            $orderList = json_decode($orderJson, true);
            if (!is_array($orderList) || empty($orderList)) {
                throw new RuntimeException('At least one page must remain in the PDF.');
            }

            $sourceForFpdi = $tmpPdf;
            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            $gs = get_gs_binary();

            if ($gs && function_exists('exec')) {
                $normalizedPdf = $outDir . DIRECTORY_SEPARATOR . "org_norm_{$ts}.pdf";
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

            // Default reference size from page 1 for blank pages
            $firstTpl = $pdf->importPage(1);
            $defaultSize = $pdf->getTemplateSize($firstTpl);

            foreach ($orderList as $item) {
                if ($item === 'blank') {
                    $pdf->AddPage($defaultSize['orientation'], [$defaultSize['width'], $defaultSize['height']]);
                } else {
                    $pNum = (int)$item;
                    if ($pNum < 1 || $pNum > $pageCount) {
                        continue;
                    }
                    $tpl = $pdf->importPage($pNum);
                    $size = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($tpl);
                }
            }

            $outName = "{$base}_organized_{$ts}.pdf";
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;
            $pdf->Output('F', $outPath);

            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'Organize PDF', $download_url);
        } catch (Throwable $e) {
            if ($tmpPdf && file_exists($tmpPdf)) @unlink($tmpPdf);
            if ($normalizedPdf && file_exists($normalizedPdf)) @unlink($normalizedPdf);
            $error_msg = 'Organize error: ' . $e->getMessage();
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
.pc-org-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(155px, 1fr));
    gap: 16px;
    background: #f1f5f9;
    padding: 20px;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    max-height: 560px;
    overflow-y: auto;
}
.pc-org-card {
    position: relative;
    background: #fff;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    padding: 10px;
    cursor: grab;
    transition: transform 0.15s, border-color 0.15s, box-shadow 0.15s;
    user-select: none;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.pc-org-card:hover {
    border-color: #7c3aed;
    box-shadow: 0 6px 18px rgba(124, 58, 237, 0.14);
}
.pc-org-card.dragging {
    opacity: 0.45;
    transform: scale(0.96);
}
.pc-org-thumb {
    width: 100%;
    aspect-ratio: 1 / 1.38;
    object-fit: contain;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    pointer-events: none;
}
.pc-org-blank {
    width: 100%;
    aspect-ratio: 1 / 1.38;
    background: #ffffff;
    border: 1px dashed #94a3b8;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #64748b;
    font-size: 0.82rem;
    font-weight: 600;
}
.pc-org-badge {
    margin-top: 8px;
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--navy);
}
.pc-org-actions {
    position: absolute;
    top: 6px;
    right: 6px;
    display: flex;
    gap: 4px;
}
.pc-org-icon-btn {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    border: none;
    background: rgba(15, 23, 42, 0.75);
    color: #fff;
    font-size: 0.72rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background 0.15s;
}
.pc-org-icon-btn:hover {
    background: #ef4444;
}
.pc-org-icon-btn.add-btn:hover {
    background: #7c3aed;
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
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">PDF Organized Successfully!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your file <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download Organized PDF</a>
                    <a href="organize.php" class="pc-btn pc-btn-outline">Organize Another PDF</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>

            <form id="pcOrganizeForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcOrgInput" id="pcDropzoneLabel" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select a PDF file to organize</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose PDF File</span>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                    </label>
                    <input type="file" id="pcOrgInput" name="file" accept=".pdf" required style="display:none;">
                    <input type="hidden" id="pcPageOrderInput" name="page_order" value="[]">

                    <div id="pcPreviewLoading" style="display:none;padding:30px 0;text-align:center;">
                        <div class="spinner-border text-primary mb-2" role="status"></div>
                        <p style="color:var(--text-muted);font-weight:600;margin:0;">Loading PDF pages...</p>
                    </div>

                    <div id="pcOrgWorkspace" style="display:none;text-align:center;">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;background:#f8fafc;padding:12px 16px;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:16px;">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <strong id="pcSelectedName" style="color:var(--purple);"></strong>
                                <span id="pcPageCountBadge" style="background:#ede9fe;color:var(--purple);font-size:0.8rem;font-weight:700;padding:3px 10px;border-radius:20px;"></span>
                            </div>
                            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                <button type="button" id="pcAddBlankBtn" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;"><i class="fas fa-plus"></i> Add Blank Page</button>
                                <button type="button" id="pcReverseBtn" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;"><i class="fas fa-exchange-alt"></i> Reverse Order</button>
                                <button type="button" id="pcResetBtn" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;">Reset</button>
                                <label for="pcOrgInput" class="pc-btn pc-btn-outline" style="padding:6px 12px;font-size:0.85rem;margin:0;cursor:pointer;">Change PDF</label>
                            </div>
                        </div>

                        <p style="font-size:0.9rem;color:var(--text-muted);margin-bottom:14px;">
                            Drag and drop pages to reorder them, click <strong>+</strong> to insert a blank page after, or <strong>×</strong> to delete a page:
                        </p>

                        <div id="pcOrgGrid" class="pc-org-grid"></div>

                        <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="width:100%;">Organize PDF <i class="fas fa-arrow-right"></i></button>
                    </div>

                    <?php if (empty($_SESSION['user_id']) && empty($_SESSION['user']) && empty($_SESSION['email']) && empty($_SESSION['logged_in'])): ?>
                        <p style="margin-top:16px;font-size:0.88rem;color:var(--text-muted);text-align:center;">
                            Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:600;text-decoration:underline;">Sign in</a> before converting.
                        </p>
                    <?php endif; ?>
                </div>

                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;">Organizing Your PDF...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we rebuild your pages in the new order.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>

<script>
(function () {
    const input = document.getElementById('pcOrgInput');
    const dropzoneLabel = document.getElementById('pcDropzoneLabel');
    const previewLoading = document.getElementById('pcPreviewLoading');
    const workspace = document.getElementById('pcOrgWorkspace');
    const nameEl = document.getElementById('pcSelectedName');
    const pageBadge = document.getElementById('pcPageCountBadge');
    const grid = document.getElementById('pcOrgGrid');
    const orderInput = document.getElementById('pcPageOrderInput');

    const addBlankBtn = document.getElementById('pcAddBlankBtn');
    const reverseBtn = document.getElementById('pcReverseBtn');
    const resetBtn = document.getElementById('pcResetBtn');

    const form = document.getElementById('pcOrganizeForm');
    const uploadView = document.getElementById('pcUploadView');
    const procView = document.getElementById('pcProcessingView');
    const ring = document.getElementById('pcProgressRing');
    const pctText = document.getElementById('pcProgressText');
    const doneView = document.getElementById('pcCompletedView');
    const errBox = document.getElementById('pcErrorBox');
    const dlLink = document.getElementById('pcDownloadLink');
    const doneName = document.getElementById('pcDoneFileName');

    const endpoint = window.location.pathname.split('/').pop() || 'organize.php';

    let originalPages = [];
    let currentItems = [];
    let dragIndex = null;

    function syncOrder() {
        orderInput.value = JSON.stringify(currentItems.map(item => item.type === 'blank' ? 'blank' : item.page));
        pageBadge.textContent = currentItems.length + (currentItems.length === 1 ? ' page' : ' pages');
    }

    function renderGrid() {
        grid.innerHTML = '';
        currentItems.forEach((item, idx) => {
            const card = document.createElement('div');
            card.className = 'pc-org-card';
            card.draggable = true;
            card.dataset.index = idx;

            const actions = document.createElement('div');
            actions.className = 'pc-org-actions';

            const addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'pc-org-icon-btn add-btn';
            addBtn.title = 'Insert blank page after';
            addBtn.innerHTML = '<i class="fas fa-plus"></i>';
            addBtn.onclick = function (e) {
                e.stopPropagation();
                currentItems.splice(idx + 1, 0, { type: 'blank' });
                renderGrid();
            };

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'pc-org-icon-btn';
            delBtn.title = 'Remove page';
            delBtn.innerHTML = '<i class="fas fa-times"></i>';
            delBtn.onclick = function (e) {
                e.stopPropagation();
                if (currentItems.length <= 1) {
                    alert('At least one page must remain in the PDF.');
                    return;
                }
                currentItems.splice(idx, 1);
                renderGrid();
            };

            actions.appendChild(addBtn);
            actions.appendChild(delBtn);
            card.appendChild(actions);

            if (item.type === 'blank') {
                const blankDiv = document.createElement('div');
                blankDiv.className = 'pc-org-blank';
                blankDiv.textContent = 'Blank Page';
                card.appendChild(blankDiv);
            } else {
                const img = document.createElement('img');
                img.className = 'pc-org-thumb';
                img.src = item.thumb;
                img.alt = 'Page ' + item.page;
                card.appendChild(img);
                            }

            const badge = document.createElement('div');
            badge.className = 'pc-org-badge';
            badge.textContent = item.type === 'blank' ? (idx + 1) + ' (Blank)' : (idx + 1) + ' (Orig #' + item.page + ')';
            card.appendChild(badge);

            card.addEventListener('dragstart', function () {
                dragIndex = idx;
                card.classList.add('dragging');
            });

            card.addEventListener('dragend', function () {
                dragIndex = null;
                card.classList.remove('dragging');
            });

            card.addEventListener('dragover', function (e) {
                e.preventDefault();
            });

            card.addEventListener('drop', function (e) {
                e.preventDefault();
                const targetIndex = parseInt(this.dataset.index, 10);
                if (dragIndex === null || dragIndex === targetIndex) return;
                const moved = currentItems.splice(dragIndex, 1)[0];
                currentItems.splice(targetIndex, 0, moved);
                renderGrid();
            });

            grid.appendChild(card);
        });
        syncOrder();
    }

    addBlankBtn.addEventListener('click', function () {
        currentItems.push({ type: 'blank' });
        renderGrid();
    });

    reverseBtn.addEventListener('click', function () {
        currentItems.reverse();
        renderGrid();
    });

    resetBtn.addEventListener('click', function () {
        currentItems = originalPages.map(p => ({ ...p }));
        renderGrid();
    });

    input.addEventListener('change', function () {
        errBox.style.display = 'none';
        if (!this.files.length) return;

        const file = this.files[0];
        nameEl.textContent = file.name;
        dropzoneLabel.style.display = 'none';
        workspace.style.display = 'none';
        previewLoading.style.display = 'block';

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
                    originalPages = res.pages.map(p => ({ type: 'page', page: p.page, thumb: p.thumb }));
                    currentItems = originalPages.map(p => ({ ...p }));
                    workspace.style.display = 'block';
                    renderGrid();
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
        syncOrder();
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
                    errBox.textContent = res.error || 'Organize failed.';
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

