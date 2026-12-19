<?php
// app/Helpers/Upload.php

class Upload {
    /**
     * Securely uploads a file.
     * @param array $file The $_FILES['input_name'] array.
     * @param string $targetDir The directory to save the file.
     * @param array $allowedExtensions e.g., ['jpg', 'png', 'pdf']
     * @param int $maxSize Maximum file size in bytes (default 5MB)
     * @return string|false The new filename on success, false on failure.
     */
    public static function file($file, $targetDir, $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'], $maxSize = 5242880, $optimize = true) {
        if (!isset($file['error']) || is_array($file['error'])) {
            error_log("Upload Error: Invalid file array.");
            return false;
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            error_log("Upload Error Code: " . $file['error']);
            return false;
        }

        if ($file['size'] > $maxSize) {
            error_log("Upload Error: File is too large (" . $file['size'] . " bytes).");
            return false;
        }

        // Check file extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExtensions, true)) {
            error_log("Upload Error: Extension ($ext) is not allowed.");
            return false;
        }

        // Check the real MIME type of the file contents
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $allowedMimes = [
            'jpg'  => ['image/jpeg', 'image/pjpeg', 'image/jpg'],
            'jpeg' => ['image/jpeg', 'image/pjpeg', 'image/jpg'],
            'png'  => ['image/png', 'image/x-png'],
            'webp' => ['image/webp'],
            'pdf'  => ['application/pdf'],
            'zip'  => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
            'txt'  => ['text/plain'],
            'md'   => ['text/plain', 'text/markdown', 'text/x-markdown'],
            'csv'  => ['text/plain', 'text/csv', 'application/csv'],
            'json' => ['text/plain', 'application/json'],
        ];

        if (!isset($allowedMimes[$ext]) || !in_array($mime, $allowedMimes[$ext], true)) {
            error_log("Upload Error: MIME type ($mime) does not match extension ($ext).");
            return false;
        }

        // Generate safe, unique filename
        $newFilename = bin2hex(random_bytes(8)) . '.' . $ext;

        if (!is_dir($targetDir)) {
            if (!mkdir($targetDir, 0755, true)) {
                error_log("Upload Error: Could not create directory: $targetDir");
                return false;
            }
        }

        $destination = rtrim($targetDir, '/') . '/' . $newFilename;

        if (move_uploaded_file($file['tmp_name'], $destination)) {
            // Photos are resized and converted to WebP so the site loads fast on phones
            if ($optimize && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                return self::optimize($destination);
            }
            return $newFilename;
        }
        error_log("Upload Error: move_uploaded_file failed. Check folder permissions for: $targetDir");
        return false;
    }

    /**
     * Shrinks an image: max 1600px wide/high, saved as WebP (keeps transparency).
     * Returns the final file name (the extension may change to .webp).
     * If anything fails, the original file is kept untouched.
     */
    public static function optimize($path, $maxSize = 1600, $quality = 82) {
        $name = basename($path);
        if (!function_exists('imagecreatetruecolor')) return $name;
        $info = @getimagesize($path);
        if (!$info) return $name;
        [$w, $h, $type] = $info;
        if ($w * $h > 36000000) return $name; // too big to process on shared hosting
        @ini_set('memory_limit', '256M');

        try {
            switch ($type) {
                case IMAGETYPE_JPEG: $src = @imagecreatefromjpeg($path); break;
                case IMAGETYPE_PNG:  $src = @imagecreatefrompng($path); break;
                case IMAGETYPE_WEBP: $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false; break;
                default: $src = false;
            }
            if (!$src) return $name;

            // Phone photos: turn them the right way up
            if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $exif = @exif_read_data($path);
                $o = (int)($exif['Orientation'] ?? 1);
                $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
                if ($angle) {
                    $rot = imagerotate($src, $angle, 0);
                    if ($rot) { imagedestroy($src); $src = $rot; $w = imagesx($src); $h = imagesy($src); }
                }
            }

            $scale = min(1, $maxSize / max($w, $h));
            $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);

            $dir = dirname($path);
            if (function_exists('imagewebp')) {
                $out = $dir . '/' . preg_replace('/\.[a-z0-9]+$/i', '', $name) . '.webp';
                $tmp = $out . '.tmp';
                $ok = imagewebp($dst, $tmp, $quality);
            } else {
                $out = $path; $tmp = $path . '.tmp';
                $ok = $type === IMAGETYPE_PNG ? imagepng($dst, $tmp, 6) : imagejpeg($dst, $tmp, $quality);
            }
            imagedestroy($dst);
            if (!$ok || !is_file($tmp) || filesize($tmp) === 0) { @unlink($tmp); return $name; }

            // Keep the original if the new file is not actually smaller (and nothing was resized)
            if ($scale >= 1 && filesize($tmp) >= filesize($path)) { @unlink($tmp); return $name; }

            if (!@rename($tmp, $out)) { @unlink($tmp); return $name; }
            if ($out !== $path) @unlink($path);
            return basename($out);
        } catch (Throwable $e) {
            error_log('Image optimize error: ' . $e->getMessage());
            return $name;
        }
    }

    /**
     * Deletes an old uploaded file, e.g. "uploads/projects/abc.png".
     * Only files inside public/uploads can ever be removed.
     */
    public static function delete($relativePath) {
        if (empty($relativePath) || strpos($relativePath, 'uploads/') !== 0) {
            return false;
        }
        $uploadsRoot = realpath(__DIR__ . '/../../public/uploads');
        $full = realpath(__DIR__ . '/../../public/' . $relativePath);
        if ($uploadsRoot && $full && strpos($full, $uploadsRoot . DIRECTORY_SEPARATOR) === 0 && is_file($full)) {
            return @unlink($full);
        }
        return false;
    }
}
