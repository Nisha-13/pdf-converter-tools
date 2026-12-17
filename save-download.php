<?php
/**
 * Save a browser-generated file on the server and return a tokenized download URL (works with IDM).
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/layout/download-tokens.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['file'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded']);
    exit;
}

$originalName = basename($_POST['filename'] ?? $_FILES['file']['name'] ?? 'download.bin');
$safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName);
if ($safeName === '') {
    $safeName = 'download.bin';
}

$dir = __DIR__ . '/converted/';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

$stored = 'dl_' . time() . '_' . uniqid('', true) . '_' . $safeName;
$path = $dir . $stored;

if (!is_uploaded_file($_FILES['file']['tmp_name']) || !move_uploaded_file($_FILES['file']['tmp_name'], $path)) {
    http_response_code(500);
    echo json_encode(['error' => 'Could not save file']);
    exit;
}

$url = buildDownloadUrl('converted', $stored, $originalName);
echo json_encode(['url' => $url, 'filename' => $originalName]);
