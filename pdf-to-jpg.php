<?php
$page_title = 'PDF to JPG Converter - PDFConvert';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'PDF to JPG Converter';
$tool_subtitle = 'Convert PDF pages into high-quality JPG images.';
$tool_icon = 'fa-file-image';
$accept_attr = '.pdf';
$supported_text = 'Supported: PDF up to 50MB (single or multiple pages)';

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
        try {
            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time();
            $generated = [];

            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "src_{$ts}.pdf";
            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF file.');
            }

            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

            // 1. Ghostscript Path Auto-Detection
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

            // 2. Ghostscript se All Pages Conversion
            if ($gs && function_exists('exec')) {
                // Windows mein escapeshellarg() % ko space bana deta hai, is liye direct double quotes use karein
                $pattern = $outDir . DIRECTORY_SEPARATOR . "{$base}_page_%d_{$ts}.jpg";

                if ($isWin) {
                    $cmd = '"' . $gs . '" -dNOPAUSE -dBATCH -dSAFER -sDEVICE=jpeg -r150 -dJPEGQ=92 '
                         . '"-sOutputFile=' . $pattern . '" '
                         . '"' . $tmpPdf . '" 2>&1';
                } else {
                    $cmd = escapeshellarg($gs) . ' -dNOPAUSE -dBATCH -dSAFER -sDEVICE=jpeg -r150 -dJPEGQ=92 '
                         . escapeshellarg('-sOutputFile=' . $pattern) . ' '
                         . escapeshellarg($tmpPdf) . ' 2>&1';
                }

                exec($cmd, $gsOut, $gsCode);

                $generated = glob($outDir . DIRECTORY_SEPARATOR . "{$base}_page_*_{$ts}.jpg") ?: [];
                natsort($generated);
                $generated = array_values($generated);
            }

            // 3. Fallback: Imagick (agar Ghostscript fail ho)
            if (empty($generated) && extension_loaded('imagick')) {
                $im = new Imagick();
                $im->setResolution(150, 150);
                $im->readImage($tmpPdf);

                foreach ($im as $idx => $pageImg) {
                    $pageImg->setImageBackgroundColor('white');
                    $pageImg = $pageImg->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);

                    $pageImg->setImageFormat('jpeg');
                    $pageImg->setImageCompressionQuality(92);
                    $pPath = $outDir . DIRECTORY_SEPARATOR . "{$base}_page_" . ($idx + 1) . "_{$ts}.jpg";
                    $pageImg->writeImage($pPath);
                    $generated[] = $pPath;
                }
                $im->clear();
                $im->destroy();
            }

            // Temporary PDF delete karein
            if ($tmpPdf && file_exists($tmpPdf)) {
                @unlink($tmpPdf);
            }

            if (empty($generated)) {
                throw new RuntimeException('PDF conversion failed. Please ensure Ghostscript is installed.');
            }

            // 4. Single JPG (1 page) ya ZIP (Multiple pages)
            if (count($generated) === 1) {
                $outName = basename($generated[0]);
                $download_url = 'converted/' . $outName;
                $file_name = $outName;
            } else {
                if (!class_exists('ZipArchive')) {
                    throw new RuntimeException('PHP ZipArchive extension is disabled. Enable extension=zip in php.ini.');
                }

                $zipName = "{$base}_jpg_pages_{$ts}.zip";
                $zipPath = $outDir . DIRECTORY_SEPARATOR . $zipName;
                $zip = new ZipArchive();
                if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    throw new RuntimeException('Could not create ZIP archive.');
                }
                foreach ($generated as $idx => $imgPath) {
                    $zip->addFile($imgPath, 'page_' . ($idx + 1) . '.jpg');
                }
                $zip->close();

                // Temporary JPGs delete kar dein
                foreach ($generated as $imgPath) {
                    @unlink($imgPath);
                }

                $download_url = 'converted/' . $zipName;
                $file_name = $zipName;
            }

            pdfconvert_add_history($file['name'], 'PDF to JPG', $download_url);
        } catch (Throwable $e) {
            if ($tmpPdf && file_exists($tmpPdf)) {
                @unlink($tmpPdf);
            }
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
include __DIR__ . '/layout/tool-ui.php';
include __DIR__ . '/layout/footer.php';
