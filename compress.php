<?php
$page_title = 'Compress PDF - PDFConvert';
require_once __DIR__ . '/libraries/fpdf186/fpdf.php';
require_once __DIR__ . '/libraries/fpdi/src/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'Compress PDF';
$tool_subtitle = 'Reduce PDF file size while maintaining quality.';
$tool_icon = 'fa-compress-alt';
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
        try {
            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) @mkdir($outDir, 0777, true);
            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time();
            $outName = $base . '_compressed_' . $ts . '.pdf';
            $outPath = $outDir . '/' . $outName;
            $origSize = (int) $file['size'];

            $gs = 'C:\\Program Files\\gs\\gs10.07.1\\bin\\gswin64c.exe';
            $compressedOk = false;
            if (file_exists($gs)) {
                $tmpIn = $outDir . "/src_comp_{$ts}.pdf";
                copy($file['tmp_name'], $tmpIn);
                $cmd = escapeshellarg($gs) . ' -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dPDFSETTINGS=/ebook -dNOPAUSE -dQUIET -dBATCH ' . escapeshellarg('-sOutputFile=' . $outPath) . ' ' . escapeshellarg($tmpIn) . ' 2>&1';
                exec($cmd);
                @unlink($tmpIn);
                $compressedOk = file_exists($outPath) && filesize($outPath) > 0;
            }

            if (!$compressedOk) {
                $pdf = new \setasign\Fpdi\Fpdi();
                $pdf->SetCompression(true);
                $pageCount = $pdf->setSourceFile($file['tmp_name']);
                for ($p = 1; $p <= $pageCount; $p++) {
                    $tpl = $pdf->importPage($p);
                    $size = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($tpl);
                }
                $pdf->Output('F', $outPath);
            }

            $newSize = file_exists($outPath) ? (int) filesize($outPath) : $origSize;
            $fmt = function (int $bytes): string {
                return $bytes >= 1048576 ? round($bytes / 1048576, 2) . ' MB' : round($bytes / 1024, 1) . ' KB';
            };
            $savedPct = $origSize > 0 ? max(0, round((($origSize - $newSize) / $origSize) * 100)) : 0;
            $size_info = 'Original: ' . $fmt($origSize) . ' → Compressed: ' . $fmt($newSize) . " ({$savedPct}% smaller)";

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'Compress PDF', $download_url);
        } catch (Throwable $e) {
            $error_msg = 'Compression error: ' . $e->getMessage();
        }
    }

    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => $error_msg === '' && $download_url !== '', 'download_url' => $download_url, 'file_name' => $file_name, 'size_info' => $size_info ?? '', 'error' => $error_msg]);
        exit;
    }
}

include __DIR__ . '/layout/header.php';
include __DIR__ . '/layout/tool-ui.php';
include __DIR__ . '/layout/footer.php';
