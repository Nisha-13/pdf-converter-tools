<?php
// Shared Tool Workspace UI for PDFConvert with real AJAX upload + processing progress
// Expects: $tool_title, $tool_subtitle, $tool_icon, $accept_attr, $supported_text, $download_url, $error_msg, $file_name
?>
<section class="pc-page-banner">
    <div class="pc-container pc-banner-inner">
        <div>
            <a href="tools.php" class="pc-banner-back"><i class="fas fa-arrow-left"></i> Back to Tools</a>
            <h1><?= htmlspecialchars($tool_title) ?></h1>
            <p><?= htmlspecialchars($tool_subtitle) ?></p>
        </div>
        <div class="pc-banner-icon">
            <i class="fas <?= htmlspecialchars($tool_icon) ?>"></i>
        </div>
    </div>
</section>

<section class="pc-section">
    <div class="pc-container">
        <div class="pc-workspace-card">
            <div id="pcErrorBox" class="alert alert-danger mb-4" style="<?= !empty($error_msg) ? '' : 'display:none;' ?>">
                <?= htmlspecialchars($error_msg ?? '') ?>
            </div>

            <div id="pcCompletedView" style="<?= !empty($download_url) ? '' : 'display:none;' ?>">
                <div class="pc-success-circle"><i class="fas fa-check"></i></div>
                <h2 style="font-weight:800;color:var(--navy);margin-bottom:8px;">Conversion Completed!</h2>
                <p style="color:var(--text-muted);margin-bottom:12px;">Your file <strong id="pcDoneFileName"><?= htmlspecialchars($file_name ?? '') ?></strong> is ready to download.</p>
                <p id="pcSizeInfo" style="color:var(--purple);font-weight:700;font-size:0.95rem;margin-bottom:22px;<?= !empty($size_info) ? '' : 'display:none;' ?>"><?= htmlspecialchars($size_info ?? '') ?></p>
                <div style="display:flex;justify-content:center;gap:14px;flex-wrap:wrap;">
                    <a id="pcDownloadLink" href="<?= htmlspecialchars($download_url ?? '#') ?>" download class="pc-btn pc-btn-primary">
                        <i class="fas fa-download"></i> Download File
                    </a>
                    <a href="<?= htmlspecialchars(basename($_SERVER['PHP_SELF'])) ?>" class="pc-btn pc-btn-outline">
                        Convert Another File
                    </a>
                </div>
                <?php if (empty($_SESSION['user_email'])): ?>
                    <div style="margin-top:22px;padding:12px 18px;background:var(--lavender-light);border:1px solid var(--lavender-soft);border-radius:10px;font-size:0.88rem;color:var(--navy);">
                        <i class="fas fa-info-circle" style="color:var(--purple);margin-right:6px;"></i>
                        Want to save &amp; access your converted files later? <a href="login.php" style="color:var(--purple);font-weight:700;text-decoration:underline;">Sign in</a> before converting.
                    </div>
                <?php endif; ?>
            </div>

            <form id="pcToolForm" method="POST" enctype="multipart/form-data" style="<?= !empty($download_url) ? 'display:none;' : '' ?>">
                <div id="pcUploadView">
                    <label for="pcFileInput" class="pc-dropzone" id="pcDropzone" style="display:block;">
                        <div class="pc-feature-icon" style="width:64px;height:64px;font-size:1.7rem;margin:0 auto 16px;background:#fff;">
                            <i class="fas fa-cloud-upload-alt"></i>
                        </div>
                        <h3 style="font-weight:700;color:var(--navy);margin-bottom:8px;">Drag &amp; drop your file here</h3>
                        <p style="color:var(--text-muted);margin-bottom:16px;">or</p>
                        <span class="pc-btn pc-btn-primary">Choose File</span>
                        <div id="pcSelectedName" style="margin-top:14px;font-weight:600;color:var(--purple);"></div>
                        <div style="margin-top:12px;font-size:0.84rem;color:var(--text-muted);">
                            <?= htmlspecialchars($supported_text ?? 'Supported: PDF up to 50MB') ?>
                        </div>
                        <input type="file" id="pcFileInput" name="file" accept="<?= htmlspecialchars($accept_attr ?? '.pdf') ?>" required style="display:none;">
                    </label>
                    <button type="submit" id="pcSubmitBtn" class="pc-btn pc-btn-primary mt-4" style="display:none;width:100%;">
                        Convert Now <i class="fas fa-arrow-right"></i>
                    </button>
                </div>

                <div id="pcProcessingView" style="display:none;padding:24px 0;">
                    <div class="pc-progress-ring" id="pcProgressRing"><span id="pcProgressText">0%</span></div>
                    <h3 style="font-weight:800;color:var(--navy);margin-bottom:6px;" id="pcProcessingTitle">Uploading Your File...</h3>
                    <p style="color:var(--text-muted);margin:0;">Please wait while we convert your file.</p>
                </div>
            </form>

            <script>
            (function () {
                const input = document.getElementById('pcFileInput');
                const dropzone = document.getElementById('pcDropzone');
                const nameEl = document.getElementById('pcSelectedName');
                const submitBtn = document.getElementById('pcSubmitBtn');
                const form = document.getElementById('pcToolForm');
                const uploadView = document.getElementById('pcUploadView');
                const procView = document.getElementById('pcProcessingView');
                const ring = document.getElementById('pcProgressRing');
                const pctText = document.getElementById('pcProgressText');
                const procTitle = document.getElementById('pcProcessingTitle');
                const doneView = document.getElementById('pcCompletedView');
                const errBox = document.getElementById('pcErrorBox');
                const dlLink = document.getElementById('pcDownloadLink');
                const doneName = document.getElementById('pcDoneFileName');

                function setProgress(pct) {
                    const deg = Math.round((pct / 100) * 360);
                    ring.style.background = `conic-gradient(#16a34a ${deg}deg, #dcfce7 0deg)`;
                    pctText.textContent = pct + '%';
                    pctText.style.color = '#16a34a';
                }

                function showFile(file) {
                    if (!file) return;
                    nameEl.textContent = 'Selected: ' + file.name;
                    submitBtn.style.display = 'inline-flex';
                }

                input.addEventListener('change', function () {
                    if (this.files.length) showFile(this.files[0]);
                });

                dropzone.addEventListener('dragover', function (e) {
                    e.preventDefault();
                    dropzone.classList.add('dragover');
                });
                dropzone.addEventListener('dragleave', function () {
                    dropzone.classList.remove('dragover');
                });
                dropzone.addEventListener('drop', function (e) {
                    e.preventDefault();
                    dropzone.classList.remove('dragover');
                    if (e.dataTransfer.files.length) {
                        input.files = e.dataTransfer.files;
                        showFile(e.dataTransfer.files[0]);
                    }
                });

                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    if (!input.files.length) return;

                    errBox.style.display = 'none';
                    uploadView.style.display = 'none';
                    procView.style.display = 'block';
                    let currentPct = 5;
                    let procTimer = null;
                    setProgress(currentPct);
                    procTitle.textContent = 'Uploading Your File...';

                    const formData = new FormData(form);
                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', window.location.href, true);
                    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

                    xhr.upload.onprogress = function (ev) {
                        if (ev.lengthComputable) {
                            currentPct = Math.min(60, Math.max(10, Math.round((ev.loaded / ev.total) * 60)));
                            setProgress(currentPct);
                            if (currentPct >= 55) {
                                procTitle.textContent = 'Processing Your File...';
                                if (!procTimer) {
                                    procTimer = setInterval(function () {
                                        if (currentPct < 95) {
                                            currentPct += 2;
                                            setProgress(currentPct);
                                        }
                                    }, 120);
                                }
                            }
                        }
                    };

                    xhr.onload = function () {
                        if (procTimer) clearInterval(procTimer);
                        setProgress(100);
                        setTimeout(function () {
                            try {
                                const res = JSON.parse(xhr.responseText);
                                if (res.ok) {
                                    form.style.display = 'none';
                                    doneName.textContent = res.file_name || '';
                                    const sizeEl = document.getElementById('pcSizeInfo');
                                    if (sizeEl && res.size_info) {
                                        sizeEl.textContent = res.size_info;
                                        sizeEl.style.display = 'block';
                                    }
                                    dlLink.href = res.download_url;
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
                        }, 250);
                    };

                    xhr.onerror = function () {
                        procView.style.display = 'none';
                        uploadView.style.display = 'block';
                        errBox.textContent = 'Network error during upload.';
                        errBox.style.display = 'block';
                    };

                    xhr.send(formData);
                });
            })();
            </script>
        </div>
        <?php include __DIR__ . '/review-widget.php'; ?>
    </div>
</section>
