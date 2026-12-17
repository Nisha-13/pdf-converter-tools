<?php
/**
 * Shared PDF/image helpers for server-side tools.
 */

function pdfToolsGhostscriptBinary(): ?string
{
    static $cached = null;
    static $resolved = false;

    if ($resolved) {
        return $cached;
    }
    $resolved = true;

    $paths = [
        'C:\\Program Files\\gs\\gs10.07.1\\bin\\gswin64c.exe',
        'C:\\Program Files\\gs\\gs10.06.0\\bin\\gswin64c.exe',
        'C:\\Program Files (x86)\\gs\\gs10.07.1\\bin\\gswin64c.exe',
    ];

    foreach ($paths as $path) {
        if (is_file($path)) {
            return $cached = $path;
        }
    }

    $where = trim((string) shell_exec('where gswin64c 2>nul'));
    if ($where !== '') {
        $first = trim(explode("\n", str_replace("\r", '', $where))[0]);
        if ($first !== '' && is_file($first)) {
            return $cached = $first;
        }
    }

    return $cached = null;
}

function pdfToolsProtectPdf(string $inputPath, string $password): string
{
    $gs = pdfToolsGhostscriptBinary();
    if ($gs === null) {
        throw new RuntimeException('Ghostscript is not available on this server.');
    }

    $outputPath = tempnam(sys_get_temp_dir(), 'prot_');
    if ($outputPath === false) {
        throw new RuntimeException('Could not create temporary file.');
    }
    $outputPdf = $outputPath . '.pdf';
    @unlink($outputPath);

    $cmd = sprintf(
        '"%s" -dBATCH -dNOPAUSE -q -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -sOutputFile=%s -sUserPassword=%s -sOwnerPassword=%s -dEncryptionR=3 -dPermissions=-3904 %s 2>&1',
        $gs,
        escapeshellarg($outputPdf),
        escapeshellarg($password),
        escapeshellarg($password),
        escapeshellarg($inputPath)
    );

    exec($cmd, $lines, $code);

    if ($code !== 0 || !is_file($outputPdf) || filesize($outputPdf) < 100) {
        @unlink($outputPdf);
        $detail = trim(implode(' ', $lines));
        throw new RuntimeException($detail !== '' ? $detail : 'Could not protect this PDF.');
    }

    $data = file_get_contents($outputPdf);
    @unlink($outputPdf);

    if ($data === false || strpos($data, '%PDF') !== 0) {
        throw new RuntimeException('Protected PDF could not be created.');
    }

    return $data;
}

function pdfToolsNormalizeImageToJpeg(string $tmpPath, string $originalName): string
{
    if (!is_file($tmpPath)) {
        throw new RuntimeException('Upload failed for ' . basename($originalName) . '.');
    }

    $out = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('j2p_', true) . '.jpg';

    if (extension_loaded('imagick')) {
        $im = new Imagick();
        try {
            $im->readImage($tmpPath);
            $im->setImageBackgroundColor(new ImagickPixel('white'));
            if (defined('Imagick::ALPHACHANNEL_REMOVE')) {
                $im->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            }
            if (method_exists($im, 'mergeImageLayers')) {
                $im = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            }
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(92);
            $im->writeImage($out);
        } finally {
            $im->clear();
            $im->destroy();
        }
    } else {
        $info = @getimagesize($tmpPath);
        if ($info === false) {
            throw new RuntimeException('Unsupported image: ' . basename($originalName));
        }

        $mime = $info['mime'] ?? '';
        if ($mime === 'image/jpeg') {
            if (!copy($tmpPath, $out)) {
                throw new RuntimeException('Could not process ' . basename($originalName) . '.');
            }
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $img = imagecreatefrompng($tmpPath);
            if (!$img) {
                throw new RuntimeException('Could not read PNG: ' . basename($originalName) . '.');
            }
            imagejpeg($img, $out, 92);
            imagedestroy($img);
        } else {
            throw new RuntimeException('Please upload JPG or PNG images only.');
        }
    }

    if (!is_file($out) || filesize($out) === 0) {
        @unlink($out);
        throw new RuntimeException('Could not convert ' . basename($originalName) . ' to JPEG.');
    }

    return $out;
}

function pdfToolsCreateZip(array $filePaths, string $zipPath): bool
{
    if (empty($filePaths) || !class_exists('ZipArchive')) {
        return false;
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return false;
    }

    $added = 0;
    foreach ($filePaths as $file) {
        if (!is_file($file) || !is_readable($file)) {
            continue;
        }
        $content = file_get_contents($file);
        if ($content === false || $content === '') {
            continue;
        }
        if ($zip->addFromString(basename($file), $content)) {
            $added++;
        }
    }

    $zip->close();

    return $added > 0 && is_file($zipPath) && filesize($zipPath) > 22;
}

function pdfToolsImagickPageToJpeg(Imagick $page, string $outPath, int $quality = 92): void
{
    $page->setImageBackgroundColor(new ImagickPixel('white'));

    if (defined('Imagick::ALPHACHANNEL_REMOVE')) {
        $page->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
    }

    if (method_exists($page, 'mergeImageLayers')) {
        $page = $page->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
    } elseif (method_exists($page, 'flattenImages')) {
        $page = $page->flattenImages();
    }

    if (method_exists($page, 'transformImageColorspace')) {
        $page->transformImageColorspace(Imagick::COLORSPACE_SRGB);
    } else {
        $page->setImageColorspace(Imagick::COLORSPACE_SRGB);
    }

    $page->setImageFormat('jpeg');
    $page->setImageCompression(Imagick::COMPRESSION_JPEG);
    $page->setImageCompressionQuality($quality);
    $page->stripImage();
    $page->writeImage($outPath);
}
