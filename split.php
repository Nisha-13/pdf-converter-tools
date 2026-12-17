<?php
$page_title = 'Split PDF - PDFConvert';
require_once __DIR__ . '/libraries/fpdf186/fpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'Split PDF File';
$tool_subtitle = 'Separate one page or a whole set of custom page ranges into independent PDF files.';
$tool_icon = 'fa-cut';
$accept_attr = '.pdf';
$supported_text = 'Supported: PDF up to 50MB';
$download_url = '';
$error_msg = '';
$file_name = '';

$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'File upload failed. Please try again.';
    } else {
        $tmpPdf = null;
        $createdFiles = [];
        try {
            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time();
            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "src_split_{$ts}.pdf";

            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF file.');
            }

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

            // Total pages detect karein (Ghostscript se ya FPDI se)
            $totalPages = 0;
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
                        $totalPages = (int)trim($line);
                        break;
                    }
                }
            }
            if ($totalPages <= 0) {
                $probe = new \setasign\Fpdi\Fpdi();
                $totalPages = $probe->setSourceFile($tmpPdf);
            }

            $splitMode = $_POST['split_mode'] ?? 'range';
            $mergeRanges = !empty($_POST['merge_ranges']);
            $ranges = [];

            if ($splitMode === 'all') {
                for ($p = 1; $p <= $totalPages; $p++) {
                    $ranges[] = [$p, $p];
                }
            } else {
                $fromArr = $_POST['from_page'] ?? [];
                $toArr = $_POST['to_page'] ?? [];
                $rCount = max(count($fromArr), count($toArr));

                for ($i = 0; $i < $rCount; $i++) {
                    $from = isset($fromArr[$i]) ? (int)$fromArr[$i] : 0;
                    $to = isset($toArr[$i]) ? (int)$toArr[$i] : 0;

                    if ($from < 1 || $to < 1) {
                        throw new RuntimeException("Range #" . ($i + 1) . ": Page numbers must be 1 or greater.");
                    }
                    if ($from > $to) {
                        throw new RuntimeException("Range #" . ($i + 1) . ": 'From' page ({$from}) cannot be greater than 'To' page ({$to}).");
                    }
                    if ($to > $totalPages) {
                        throw new RuntimeException("Range #" . ($i + 1) . ": 'To' page ({$to}) exceeds total PDF pages ({$totalPages}).");
                    }
                    $ranges[] = [$from, $to];
                }

                if (empty($ranges)) {
                    throw new RuntimeException('Please specify at least one valid page range.');
                }
            }

            // Helper: Ek range (From -> To) ko separate PDF banana
            $extractRangeToFile = function (int $from, int $to, string $destPath) use ($gs, $isWin, $tmpPdf): bool {
                if ($gs && function_exists('exec')) {
                    if ($isWin) {
                        $cmd = '"' . $gs . '" -sDEVICE=pdfwrite -dNOPAUSE -dBATCH -dSAFER'
                             . " -dFirstPage={$from} -dLastPage={$to}"
                             . ' "-sOutputFile=' . $destPath . '" "' . $tmpPdf . '" 2>&1';
                    } else {
                        $cmd = escapeshellarg($gs) . ' -sDEVICE=pdfwrite -dNOPAUSE -dBATCH -dSAFER'
                             . " -dFirstPage={$from} -dLastPage={$to}"
                             . ' ' . escapeshellarg('-sOutputFile=' . $destPath) . ' ' . escapeshellarg($tmpPdf) . ' 2>&1';
                    }
                    exec($cmd);
                    if (file_exists($destPath) && filesize($destPath) > 0) {
                        return true;
                    }
                }

                // Fallback: FPDI
                $pdf = new \setasign\Fpdi\Fpdi();
                $pdf->setSourceFile($tmpPdf);
                for ($p = $from; $p <= $to; $p++) {
                    $tpl = $pdf->importPage($p);
                    $size = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($tpl);
                }
                $pdf->Output('F', $destPath);
                return file_exists($destPath) && filesize($destPath) > 0;
            };

            // Har range ko extract karein
            foreach ($ranges as $idx => [$from, $to]) {
                $label = ($from === $to) ? "page_{$from}" : "pages_{$from}_to_{$to}";
                $partPath = $outDir . DIRECTORY_SEPARATOR . "{$base}_{$label}_{$ts}_" . ($idx + 1) . ".pdf";
                if (!$extractRangeToFile($from, $to, $partPath)) {
                    throw new RuntimeException("Failed to extract pages {$from} to {$to}.");
                }
                $createdFiles[] = [
                    'path' => $partPath,
                    'zip_name' => "{$base}_{$label}.pdf"
                ];
            }

            // Output decide karein:
            // Case A: Agar user ne "Merge all ranges into one PDF" tick kiya hai aur 1 se zyada ranges hain
            if ($splitMode === 'range' && $mergeRanges && count($createdFiles) > 1) {
                $mergedName = "{$base}_extracted_{$ts}.pdf";
                $mergedPath = $outDir . DIRECTORY_SEPARATOR . $mergedName;
                $mergedOk = false;

                if ($gs && function_exists('exec')) {
                    $partPaths = array_column($createdFiles, 'path');
                    if ($isWin) {
                        $quoted = array_map(fn($p) => '"' . $p . '"', $partPaths);
                        $cmd = '"' . $gs . '" -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite "-sOutputFile=' . $mergedPath . '" ' . implode(' ', $quoted) . ' 2>&1';
                    } else {
                        $quoted = array_map('escapeshellarg', $partPaths);
                        $cmd = escapeshellarg($gs) . ' -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite ' . escapeshellarg('-sOutputFile=' . $mergedPath) . ' ' . implode(' ', $quoted) . ' 2>&1';
                    }
                    exec($cmd);
                    $mergedOk = file_exists($mergedPath) && filesize($mergedPath) > 0;
                }

                if (!$mergedOk) {
                    $fpdiMerge = new \setasign\Fpdi\Fpdi();
                    foreach ($createdFiles as $item) {
                        $pc = $fpdiMerge->setSourceFile($item['path']);
                        for ($p = 1; $p <= $pc; $p++) {
                            $tpl = $fpdiMerge->importPage($p);
                            $sz = $fpdiMerge->getTemplateSize($tpl);
                            $fpdiMerge->AddPage($sz['orientation'], [$sz['width'], $sz['height']]);
                            $fpdiMerge->useTemplate($tpl);
                        }
                    }
                    $fpdiMerge->Output('F', $mergedPath);
                }

                foreach ($createdFiles as $item) {
                    if (file_exists($item['path'])) @unlink($item['path']);
                }

                $download_url = 'converted/' . $mergedName;
                $file_name = $mergedName;

            // Case B: Agar sirf 1 hi range/file bani hai to direct PDF download karwayein (ZIP ki zaroorat nahi)
            } elseif (count($createdFiles) === 1) {
                $singleFinalName = str_replace("_{$ts}_1.pdf", "_{$ts}.pdf", basename($createdFiles[0]['path']));
                $singleFinalPath = $outDir . DIRECTORY_SEPARATOR . $singleFinalName;
                rename($createdFiles[0]['path'], $singleFinalPath);

                $download_url = 'converted/' . $singleFinalName;
                $file_name = $singleFinalName;

            // Case C: Multiple split files bani hain to ZIP mein pack karein
            } else {
                if (!class_exists('ZipArchive')) {
                    throw new RuntimeException('PHP ZipArchive extension is disabled. Enable extension=zip in php.ini.');
                }

                $zipName = "{$base}_split_{$ts}.zip";
                $zipPath = $outDir . DIRECTORY_SEPARATOR . $zipName;
                $zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
throw new RuntimeException('Could not create ZIP archive.');
}
$usedNames = [];
foreach ($createdFiles as $idx => $item) {
$entryName = $item['zip_name'];
if (isset($usedNames[$entryName])) {
$entryName = pathinfo($entryName, PATHINFO_FILENAME) . '_part' . ($idx + 1) . '.pdf';
}
$usedNames[$entryName] = true;
$zip->addFile($item['path'], $entryName);
}
$zip->close();
foreach ($createdFiles as $item) {
if (file_exists($item['path'])) @unlink($item['path']);
}
$download_url = 'converted/' . $zipName;
$file_name = $zipName;
}
if ($tmpPdf && file_exists($tmpPdf)) {
@unlink($tmpPdf);
}
pdfconvert_add_history($file['name'], 'Split PDF', $download_url);
} catch (Throwable $e) {
foreach ($createdFiles as $item) {
if (isset($item['path']) && file_exists($item['path'])) @unlink($item['path']);
}
if ($tmpPdf && file_exists($tmpPdf)) {
@unlink($tmpPdf);
}
$error_msg = 'Split error: ' . $e->getMessage();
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
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">PDF Split Completed!</h2>
                <p style="color:var(--text-muted);margin-bottom:26px;">Your file <strong id="pcDoneFileName"><?= htmlspecialchars($file_name) ?></strong> is ready.</p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?: '#') ?>" download="<?= htmlspecialchars($file_name) ?>" class="pc-btn pc-btn-primary"><i class="fas fa-download"></i> Download File</a>
                    <a href="split.php" class="pc-btn pc-btn-outline">Split Another PDF</a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>

            <form id="pcSplitForm" method="POST" enctype="multipart/form-data" style="<?= $download_url ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcSplitInput" class="pc-dropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Select a PDF file to split</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose PDF File</span>
                        <div id="pcSelectedName" style="margin-top:14px;font-weight:600;color:var(--purple);"></div>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);"><?= htmlspecialchars($supported_text) ?></div>
                        <input type="file" id="pcSplitInput" name="file" accept=".pdf" required style="display:none;">
                    </label>

                    <div id="pcSplitOptions" style="display:none;margin-top:24px;text-align:left;background:#f8fafc;padding:20px;border-radius:14px;border:1px solid #e2e8f0;">
                        <input type="hidden" name="split_mode" id="pcSplitModeInput" value="range">

                        <div style="display:flex;gap:10px;margin-bottom:18px;flex-wrap:wrap;">
                            <button type="button" class="pc-mode-btn" data-mode="range" style="flex:1;min-width:140px;padding:10px 14px;border-radius:10px;border:2px solid var(--purple);background:var(--purple);color:#fff;font-weight:700;cursor:pointer;">
                                <i class="fas fa-sliders-h"></i> Split by Range
                            </button>
                            <button type="button" class="pc-mode-btn" data-mode="all" style="flex:1;min-width:140px;padding:10px 14px;border-radius:10px;border:2px solid #cbd5e1;background:#fff;color:var(--navy);font-weight:700;cursor:pointer;">
                                <i class="fas fa-copy"></i> Extract All Pages
                            </button>
                        </div>

                        <div id="pcRangeBox">
                            <div style="font-weight:700;color:var(--navy);margin-bottom:10px;">Custom Page Ranges (From – To):</div>
                            <div id="pcRangesContainer" style="display:flex;flex-direction:column;gap:10px;">
                                <div class="pc-range-row" style="display:flex;align-items:center;gap:10px;background:#fff;padding:12px;border-radius:10px;border:1px solid #e2e8f0;flex-wrap:wrap;">
                                    <span class="pc-range-label" style="font-weight:700;color:var(--purple);min-width:75px;">Range 1</span>
                                    <label style="font-size:0.85rem;color:var(--text-muted);margin:0;">From page</label>
                                    <input type="number" name="from_page[]" min="1" value="1" required style="width:85px;padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-weight:600;">
                                    <label style="font-size:0.85rem;color:var(--text-muted);margin:0;">to</label>
                                    <input type="number" name="to_page[]" min="1" value="1" required style="width:85px;padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-weight:600;">
                                </div>
                            </div>

                            <button type="button" id="pcAddRangeBtn" class="pc-btn pc-btn-outline mt-3" style="padding:8px 16px;font-size:0.88rem;">
                                <i class="fas fa-plus"></i> Add Range
                            </button>

                            <div style="margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
                                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;color:var(--navy);margin:0;">
                                    <input type="checkbox" name="merge_ranges" value="1" style="width:17px;height:17px;">
                                    Merge all ranges into one PDF file
                                </label>
                            </div>
                        </div>

                        <div id="pcAllPagesInfo" style="display:none;background:#fff;padding:14px;border-radius:10px;border:1px solid #e2e8f0;color:var(--text-muted);font-size:0.92rem;">
                            <i class="fas fa-info-circle" style="color:var(--purple);"></i> Every page of this PDF will be converted into a separate PDF file and downloaded inside a single ZIP archive.
                        </div>
                    </div>

                    <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="display:none;width:100%;">
                        Split PDF <i class="fas fa-arrow-right"></i>
                    </button>
                </div>

                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;" id="pcProcessingTitle">Splitting Your PDF...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we extract your selected pages.</p>
                </div>
            </form>
        </div>
        <?php include __DIR__ . '/layout/review-widget.php'; ?>
    </div>
</section>

<script>
(function () {
    const input = document.getElementById('pcSplitInput');
    const nameEl = document.getElementById('pcSelectedName');
    const optionsBox = document.getElementById('pcSplitOptions');
    const submitBtn = document.getElementById('pcSubmitBtn');
    const modeBtns = document.querySelectorAll('.pc-mode-btn');
    const modeInput = document.getElementById('pcSplitModeInput');
    const rangeBox = document.getElementById('pcRangeBox');
    const allInfo = document.getElementById('pcAllPagesInfo');
    const rangesContainer = document.getElementById('pcRangesContainer');
    const addRangeBtn = document.getElementById('pcAddRangeBtn');

    const form = document.getElementById('pcSplitForm');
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

    function updateRangeLabels() {
        const rows = rangesContainer.querySelectorAll('.pc-range-row');
        rows.forEach((row, idx) => {
            row.querySelector('.pc-range-label').textContent = 'Range ' + (idx + 1);
        });
    }

    input.addEventListener('change', function () {
        errBox.style.display = 'none';
        if (this.files.length) {
            nameEl.textContent = this.files[0].name;
            optionsBox.style.display = 'block';
            submitBtn.style.display = 'inline-flex';
        }
    });

    modeBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const mode = this.getAttribute('data-mode');
            modeInput.value = mode;

            modeBtns.forEach(b => {
                b.style.background = '#fff';
                b.style.color = 'var(--navy)';
                b.style.borderColor = '#cbd5e1';
            });
            this.style.background = 'var(--purple)';
            this.style.color = '#fff';
            this.style.borderColor = 'var(--purple)';

            const numInputs = rangeBox.querySelectorAll('input[type="number"]');
if (mode === 'range') {
rangeBox.style.display = 'block';
allInfo.style.display = 'none';
numInputs.forEach(inp => inp.required = true);
} else {
rangeBox.style.display = 'none';
allInfo.style.display = 'block';
numInputs.forEach(inp => inp.required = false);
}
});
});
    addRangeBtn.addEventListener('click', function () {
        const count = rangesContainer.querySelectorAll('.pc-range-row').length + 1;
        const row = document.createElement('div');
        row.className = 'pc-range-row';
        row.style.cssText = 'display:flex;align-items:center;gap:10px;background:#fff;padding:12px;border-radius:10px;border:1px solid #e2e8f0;flex-wrap:wrap;';
        row.innerHTML =
            '<span class="pc-range-label" style="font-weight:700;color:var(--purple);min-width:75px;">Range ' + count + '</span>' +
            '<label style="font-size:0.85rem;color:var(--text-muted);margin:0;">From page</label>' +
            '<input type="number" name="from_page[]" min="1" value="1" required style="width:85px;padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-weight:600;">' +
            '<label style="font-size:0.85rem;color:var(--text-muted);margin:0;">to</label>' +
            '<input type="number" name="to_page[]" min="1" value="1" required style="width:85px;padding:7px 10px;border:1px solid #cbd5e1;border-radius:8px;font-weight:600;">' +
            '<button type="button" class="pc-remove-range" title="Remove Range" style="margin-left:auto;background:#fee2e2;color:#dc2626;border:none;border-radius:8px;padding:6px 10px;font-weight:700;cursor:pointer;"><i class="fas fa-trash-alt"></i></button>';

        row.querySelector('.pc-remove-range').addEventListener('click', function () {
            row.remove();
            updateRangeLabels();
        });
        rangesContainer.appendChild(row);
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        errBox.style.display = 'none';
        uploadView.style.display = 'none';
        procView.style.display = 'block';
        setProgress(25);

        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'split.php', true);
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
                    errBox.textContent = res.error || 'Split failed.';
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
