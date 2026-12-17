<?php
/**
 * Secure file download — signed URLs work with IDM (no session cookie required).
 */
require_once __DIR__ . '/layout/download-tokens.php';

$allowedFolders = [
    'converted' => __DIR__ . '/converted/',
    'output'    => __DIR__ . '/output/',
    'zip'       => __DIR__ . '/zip/',
];

$folder = null;
$file = null;
$displayName = null;
$authorized = false;

if (!empty($_GET['sig']) && !empty($_GET['exp']) && !empty($_GET['folder']) && !empty($_GET['file'])) {
    $folder = (string) $_GET['folder'];
    $file = basename((string) $_GET['file']);
    $exp = (int) $_GET['exp'];
    $sig = (string) $_GET['sig'];
    $displayName = isset($_GET['as']) ? (string) $_GET['as'] : $file;

    if (isset($allowedFolders[$folder]) && verifyDownloadSignature($folder, $file, $exp, $sig)) {
        $authorized = true;
    }
} else {
    session_start();
    if (isset($_SESSION['user_id'])) {
        $folder = $_GET['folder'] ?? 'converted';
        $file = isset($_GET['file']) ? basename((string) $_GET['file']) : '';
        $displayName = $file;
        if ($file !== '' && isset($allowedFolders[$folder])) {
            $authorized = true;
        }
    }
}

if (!$authorized) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Download link is invalid or expired. Please convert the file again.');
}

$path = $allowedFolders[$folder] . $file;

if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('File not found.');
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$mimeMap = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'zip'  => 'application/zip',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';
$size = filesize($path);

while (ob_get_level() > 0) {
    ob_end_clean();
}

if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
@ini_set('zlib.output_compression', '0');

header('Content-Description: File Transfer');
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $displayName) . '"');
header('Content-Transfer-Encoding: binary');
header('Content-Length: ' . $size);
header('Accept-Ranges: bytes');
header('Cache-Control: private, must-revalidate');
header('Pragma: public');
header('Expires: 0');

$fp = fopen($path, 'rb');
if ($fp === false) {
    http_response_code(500);
    exit('Could not read file.');
}

$chunk = 1024 * 1024;
while (!feof($fp)) {
    echo fread($fp, $chunk);
    flush();
}
fclose($fp);
exit;
