<?php
$page_title = 'Word to PDF Converter - PDFConvert';
require_once __DIR__ . '/libraries/tcpdf/tcpdf.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'Word to PDF Converter';
$tool_subtitle = 'Convert Word (.doc, .docx) or text documents into PDF.';
$tool_icon = 'fa-file-alt';
$accept_attr = '.doc,.docx,.txt';
$supported_text = 'Supported: DOC, DOCX, TXT up to 50MB';
$download_url = '';
$error_msg = '';
$file_name = '';

$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_msg = 'File upload failed. Please try again.';
    } else {
        $tmpInput = null;
        try {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['doc', 'docx', 'txt'], true)) {
                throw new RuntimeException('Please upload a valid DOC, DOCX, or TXT file.');
            }

            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time();
            $outName = "{$base}_{$ts}.pdf";
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;
            $convertedSuccess = false;

            $tmpInput = $outDir . DIRECTORY_SEPARATOR . "src_doc_{$ts}.{$ext}";
            if (!copy($file['tmp_name'], $tmpInput)) {
                throw new RuntimeException('Failed to process uploaded Word file.');
            }

            // 1. Primary Method: LibreOffice (Exact formatting, tables, fonts, images ke liye)
            $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
            $soffice = null;
            if ($isWin) {
                foreach ([
                    'C:\\Program Files\\LibreOffice\\program\\soffice.exe',
                    'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe'
                ] as $candidate) {
                    if (file_exists($candidate)) {
                        $soffice = $candidate;
                        break;
                    }
                }
            } else {
                $soffice = 'soffice';
            }

            if ($soffice && function_exists('exec')) {
                $userProfile = $outDir . DIRECTORY_SEPARATOR . "lo_w2p_{$ts}";
                if ($isWin) {
                    $profileUrl = 'file:///' . str_replace('\\', '/', $userProfile);
                    $cmd = '"' . $soffice . '" -env:UserInstallation=' . $profileUrl
                         . ' --headless --convert-to pdf'
                         . ' --outdir "' . $outDir . '" "' . $tmpInput . '" 2>&1';
                } else {
                    $cmd = escapeshellarg($soffice) . ' --headless --convert-to pdf'
                         . ' --outdir ' . escapeshellarg($outDir) . ' ' . escapeshellarg($tmpInput) . ' 2>&1';
                }
                exec($cmd, $loOut, $loCode);

                // Temporary LibreOffice profile folder delete karein
                if (is_dir($userProfile)) {
                    @exec(($isWin ? 'rmdir /s /q "' . $userProfile . '"' : 'rm -rf ' . escapeshellarg($userProfile)));
                }

                $loGenerated = $outDir . DIRECTORY_SEPARATOR . "src_doc_{$ts}.pdf";
                if (file_exists($loGenerated) && filesize($loGenerated) > 0) {
                    rename($loGenerated, $outPath);
                    $convertedSuccess = true;
                }
            }

            // 2. Fallback Method: TCPDF (Sirf tab chale jab LibreOffice mojood na ho)
            if (!$convertedSuccess) {
                if ($ext === 'doc') {
                    throw new RuntimeException('Old .doc format requires LibreOffice on the server.');
                }

                $content = '';
                if ($ext === 'docx') {
                    $zip = new ZipArchive();
                    if ($zip->open($tmpInput) === true) {
                        $xml = $zip->getFromName('word/document.xml');
                        $zip->close();
                        if ($xml !== false) {
                            $xml = str_replace(['</w:p>', '</w:tr>', '<w:br/>'], ["\n", "\n", "\n"], $xml);
                            $content = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        }
                    }
                } else {
                    $content = file_get_contents($tmpInput);
                }

                if (trim($content) === '') {
                    $content = 'Converted document: ' . $file['name'];
                }

                $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
                $pdf->SetPrintHeader(false);
                $pdf->SetPrintFooter(false);
                $pdf->SetMargins(15, 15, 15);
                $pdf->AddPage();
                $pdf->SetFont('dejavusans', '', 11);
                $pdf->Write(0, $content);
                $pdf->Output($outPath, 'F');
            }

            if ($tmpInput && file_exists($tmpInput)) {
                @unlink($tmpInput);
            }

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'Word to PDF', $download_url);
        } catch (Throwable $e) {
            if ($tmpInput && file_exists($tmpInput)) {
                @unlink($tmpInput);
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
            'error' => $error_msg,
        ]);
        exit;
    }
}

include __DIR__ . '/layout/header.php';
include __DIR__ . '/layout/tool-ui.php';
include __DIR__ . '/layout/footer.php';
