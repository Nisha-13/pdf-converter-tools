<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Please log in and try again.']);
    exit;
}

ini_set('display_errors', 0);
ini_set('memory_limit', '512M');
error_reporting(E_ALL);

require_once __DIR__ . '/layout/pdf-utils.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Only POST requests allowed']);
    exit;
}

if (!isset($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'No valid PDF uploaded']);
    exit;
}

$password = $_POST['password'] ?? '';
if (strlen($password) < 6) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Password must be at least 6 characters long.']);
    exit;
}

try {
    $uploadPath = $_FILES['pdf']['tmp_name'];
    $pdfData = pdfToolsProtectPdf($uploadPath, $password);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $filename = 'protected_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['pdf']['name'], '.pdf')) . '.pdf';

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfData));
    header('Cache-Control: no-store');

    echo $pdfData;
    exit;

} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $e->getMessage()]);
    exit;
}
