<?php
/**
 * Signed download URLs — work without session cookies (IDM / download managers).
 */

if (!defined('DOWNLOAD_SECRET')) {
    $secretFile = dirname(__DIR__) . '/storage/.download_secret';
    if (is_file($secretFile)) {
        define('DOWNLOAD_SECRET', trim((string) file_get_contents($secretFile)));
    } else {
        if (!is_dir(dirname($secretFile))) {
            mkdir(dirname($secretFile), 0777, true);
        }
        $secret = bin2hex(random_bytes(32));
        file_put_contents($secretFile, $secret, LOCK_EX);
        define('DOWNLOAD_SECRET', $secret);
    }
}

function signDownload(string $folder, string $file, int $ttl = 86400): array
{
    $file = basename($file);
    $exp = time() + $ttl;
    $payload = $folder . "\0" . $file . "\0" . $exp;
    $sig = hash_hmac('sha256', $payload, DOWNLOAD_SECRET);

    return ['exp' => $exp, 'sig' => $sig];
}

function buildDownloadUrl(string $folder, string $file, ?string $displayName = null): string
{
    $file = basename($file);
    $signed = signDownload($folder, $file);
    $url = 'download.php?folder=' . rawurlencode($folder)
        . '&file=' . rawurlencode($file)
        . '&exp=' . $signed['exp']
        . '&sig=' . $signed['sig'];

    if ($displayName !== null && $displayName !== '') {
        $url .= '&as=' . rawurlencode($displayName);
    }

    return $url;
}

function verifyDownloadSignature(string $folder, string $file, int $exp, string $sig): bool
{
    if ($exp < time()) {
        return false;
    }

    $file = basename($file);
    $payload = $folder . "\0" . $file . "\0" . $exp;
    $expected = hash_hmac('sha256', $payload, DOWNLOAD_SECRET);

    return hash_equals($expected, $sig);
}

// Legacy names kept for compatibility
function registerDownloadToken(string $folder, string $file, ?string $displayName = null, int $ttl = 86400): string
{
    return buildDownloadUrl($folder, $file, $displayName);
}

function resolveDownloadToken(string $token): ?array
{
    return null;
}
