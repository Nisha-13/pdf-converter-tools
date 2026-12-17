<?php
/**
 * Blog listing/detail image URL with upload fallback.
 */
function blog_image_url($fimage, $blogId = 0, $width = 600, $height = 400)
{
    $uploadPath = __DIR__ . '/../admin/image/upload/' . $fimage;
    if (!empty($fimage) && is_file($uploadPath)) {
        return 'admin/image/upload/' . $fimage;
    }
    $seed = (int) $blogId > 0 ? (int) $blogId : crc32((string) $fimage);
    return 'https://picsum.photos/seed/pdftools' . $seed . '/' . (int) $width . '/' . (int) $height;
}
