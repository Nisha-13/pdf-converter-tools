<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json');

require 'pdftoword/vendor/autoload.php';

use Smalot\PdfParser\Parser;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== 0) {
        echo json_encode(['success' => false, 'message' => 'No file uploaded or upload error.']);
        exit;
    }

    $fileTmpPath = $_FILES['pdf_file']['tmp_name'];
    $originalName = pathinfo($_FILES['pdf_file']['name'], PATHINFO_FILENAME);
    $timestamp = time();
    $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $originalName) . "_$timestamp";

    try {
        $parser = new Parser();
        $pdf = $parser->parseFile($fileTmpPath);

        $text = $pdf->getText();
        if (empty(trim($text))) {
            throw new Exception("No extractable text. PDF might be image-based or protected.");
        }

        // Clean and escape text
        $cleanText = strip_tags($text);

        // Create Word document
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();
        $section->addText(htmlspecialchars($cleanText));

        // Save Word file
        $outputDir = 'converted';
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0777, true);
        }

        $outputPath = $outputDir . '/' . $safeName . '.docx';
        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($outputPath);

        echo json_encode(['success' => true, 'file' => 'download.php?file=' . urlencode($safeName . '.docx')]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
}
?>