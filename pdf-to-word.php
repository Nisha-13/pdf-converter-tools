<?php
$page_title = 'PDF to Word Converter - PDFConvert';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'PDF to Word Converter';
$tool_subtitle = 'Convert PDF to editable Word documents.';
$tool_icon = 'fa-file-word';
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
        try {
            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) {
                @mkdir($outDir, 0777, true);
            }

            $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $ts = time();
            $outName = "{$base}_{$ts}.docx";
            $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;
            $convertedSuccess = false;

            $tmpPdf = $outDir . DIRECTORY_SEPARATOR . "src_word_{$ts}.pdf";
            if (!copy($file['tmp_name'], $tmpPdf)) {
                throw new RuntimeException('Failed to process uploaded PDF file.');
            }

            // 1. Primary Method: LibreOffice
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
                $userProfile = $outDir . DIRECTORY_SEPARATOR . "lo_profile_{$ts}";
                if ($isWin) {
                    $profileUrl = 'file:///' . str_replace('\\', '/', $userProfile);
                    $cmd = '"' . $soffice . '" -env:UserInstallation=' . $profileUrl
                         . ' --headless --infilter="writer_pdf_import" --convert-to docx'
                         . ' --outdir "' . $outDir . '" "' . $tmpPdf . '" 2>&1';
                } else {
                    $cmd = escapeshellarg($soffice) . ' --headless --infilter="writer_pdf_import" --convert-to docx'
                         . ' --outdir ' . escapeshellarg($outDir) . ' ' . escapeshellarg($tmpPdf) . ' 2>&1';
                }
                exec($cmd, $loOut, $loCode);

                if (is_dir($userProfile)) {
                    @exec(($isWin ? 'rmdir /s /q "' . $userProfile . '"' : 'rm -rf ' . escapeshellarg($userProfile)));
                }

                $loGenerated = $outDir . DIRECTORY_SEPARATOR . "src_word_{$ts}.docx";
                if (file_exists($loGenerated) && filesize($loGenerated) > 0) {
                    // Post-Process DOCX: Line-on-line overlapping fix karein
                    if (class_exists('ZipArchive')) {
                        $docxZip = new ZipArchive();
                        if ($docxZip->open($loGenerated) === true) {
                            $docXml = $docxZip->getFromName('word/document.xml');
                            if ($docXml !== false) {
                                // 1. Fixed 'exact' line spacing ko 'auto' karein taake lines ek doosre par na charhein
                                $docXml = str_replace('w:lineRule="exact"', 'w:lineRule="auto"', $docXml);
                                // 2. Fixed frame height ('exact') ko 'auto' karein taake neechay ki lines cut ya overlap na hon
                                $docXml = str_replace('w:hRule="exact"', 'w:hRule="auto"', $docXml);
                                // 3. Negative line spacing agar ho to usay normal karein
                                $docXml = preg_replace('/w:line="-[0-9]+"/', 'w:line="240"', $docXml);
                                $docxZip->addFromString('word/document.xml', $docXml);
                            }
                            $docxZip->close();
                        }
                    }

                    rename($loGenerated, $outPath);
                    $convertedSuccess = true;
                }
            }

            // 2. Fallback Method: Improved Text Extraction
            if (!$convertedSuccess) {
                if (!class_exists('ZipArchive')) {
                    throw new RuntimeException('PHP ZipArchive extension is disabled. Enable extension=zip in php.ini.');
                }

                $config = new \Smalot\PdfParser\Config();
                $config->setHorizontalOffset(' ');
                $parser = new \Smalot\PdfParser\Parser([], $config);
                $pdf = $parser->parseFile($tmpPdf);
                $pages = $pdf->getPages();

                $pageTexts = [];
                if (!empty($pages)) {
                    foreach ($pages as $page) {
                        $pageTexts[] = trim($page->getText());
                    }
                } else {
                    $pageTexts[] = trim($pdf->getText());
                }

                $paragraphs = '';
                $totalPages = count($pageTexts);

                foreach ($pageTexts as $pIdx => $pText) {
                    if ($pText === '' && $totalPages === 1) {
                        $pText = 'Converted from PDF: ' . $file['name'];
                    }

                    $pText = html_entity_decode($pText, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $pText = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', '', $pText);

                    foreach (preg_split('/\r\n|\r|\n/', $pText) as $line) {
                        $line = preg_replace('/[ \t]+/', ' ', trim($line));
                        $safe = htmlspecialchars($line, ENT_XML1 | ENT_NOQUOTES, 'UTF-8');
                        $paragraphs .= '<w:p><w:r><w:t xml:space="preserve">' . $safe . '</w:t></w:r></w:p>';
                    }

                    if ($pIdx < $totalPages - 1) {
                        $paragraphs .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
                    }
                }

                $zip = new ZipArchive();
                if ($zip->open($outPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    throw new RuntimeException('Could not create DOCX archive.');
                }

                $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://openxmlformats.org"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
                $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://openxmlformats.org"><Relationship Id="rId1" Type="http://openxmlformats.org" Target="word/document.xml"/></Relationships>');
                $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://openxmlformats.org"><w:body>' . $paragraphs . '<w:sectPr/></w:body></w:document>');
                $zip->close();
            }

            if ($tmpPdf && file_exists($tmpPdf)) {
                @unlink($tmpPdf);
            }

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'PDF to Word', $download_url);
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
            'error' => $error_msg,
        ]);
        exit;
    }
}

include __DIR__ . '/layout/header.php';
include __DIR__ . '/layout/tool-ui.php';
include __DIR__ . '/layout/footer.php';
