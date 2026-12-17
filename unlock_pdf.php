<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include libraries
require_once 'libraries/fpdf186/fpdf.php';
require_once 'libraries/fpdi/src/autoload.php';

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfReader\PdfReaderException;

// Ensure downloads directory exists
if (!file_exists('downloads')) {
    mkdir('downloads', 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf_file']) && isset($_POST['pdf_password'])) {
    $file = $_FILES['pdf_file'];
    $password = $_POST['pdf_password'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        die("File upload error.");
    }

    try {
        $pdf = new Fpdi();

        // Set the source file and password
        $pageCount = $pdf->setSourceFile([
            'filename' => $file['tmp_name'],
            'password' => $password
        ]);

        for ($i = 1; $i <= $pageCount; $i++) {
            $templateId = $pdf->importPage($i);
            $size = $pdf->getTemplateSize($templateId);

            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($templateId);
        }

        $outputPath = 'downloads/unlocked_' . time() . '.pdf';
        $pdf->Output('F', $outputPath);

        // Redirect to UI with download link
        header("Location: remove_pass_pdf.php?file=" . urlencode(basename($outputPath)));
        exit;

    } catch (PdfReaderException $e) {
        die("❌ Unlock failed. " . $e->getMessage());
    } catch (Exception $e) {
        die("❌ Something went wrong. " . $e->getMessage());
    }
} else {
    die("❌ Invalid request.");
}
