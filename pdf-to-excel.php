<?php
$page_title = 'PDF to Excel Converter - PDFConvert';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/pdf to excel/vendor/autoload.php';
require_once __DIR__ . '/layout/storage.php';

$tool_title = 'PDF to Excel Converter';
$tool_subtitle = 'Convert PDF tables and text into Excel spreadsheets.';
$tool_icon = 'fa-file-excel';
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
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($file['tmp_name']);
            $text = trim($pdf->getText());

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $row = 1;
            foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
                $line = trim($line);
                if ($line === '') continue;
                $cols = preg_split('/\s{2,}|\t/', $line);
                $colIdx = 1;
                foreach ($cols as $cell) {
                    $sheet->setCellValue([$colIdx, $row], $cell);
                    $colIdx++;
                }
                $row++;
            }
            if ($row === 1) {
                $sheet->setCellValue([1, 1], 'Converted from: ' . $file['name']);
            }

            $outDir = __DIR__ . '/converted';
            if (!is_dir($outDir)) @mkdir($outDir, 0777, true);
            $base = pathinfo($file['name'], PATHINFO_FILENAME);
            $outName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $base) . '_' . time() . '.xlsx';
            $outPath = $outDir . '/' . $outName;

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save($outPath);

            $download_url = 'converted/' . $outName;
            $file_name = $outName;
            pdfconvert_add_history($file['name'], 'PDF to Excel', $download_url);
        } catch (Throwable $e) {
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
