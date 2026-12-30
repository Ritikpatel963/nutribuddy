<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Resizes and converts uploaded raster images to WebP using PHP GD to keep storefront pages lightweight.
 */
final class ImageOptimizer
{
    private const SUPPORTED_MIME_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
    ];

    /**
     * Store an uploaded image resized to $maxDimension (keeping aspect ratio) and encoded as WebP when supported.
     * Falls back cleanly to standard $file->store() for SVG/GIF or if GD cannot decode/encode the file.
     */
    public static function storeOptimized(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        int $maxDimension = 1200,
        int $quality = 82
    ): string {
        $mime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType()));

        if (
            ! extension_loaded('gd')
            || ! function_exists('imagewebp')
            || ! in_array($mime, self::SUPPORTED_MIME_TYPES, true)
        ) {
            return (string) $file->store($directory, $disk);
        }

        $sourcePath = $file->getRealPath();
        if (! $sourcePath || ! is_file($sourcePath)) {
            return (string) $file->store($directory, $disk);
        }

        $source = null;
        $canvas = null;

        try {
            $binary = file_get_contents($sourcePath);
            if ($binary === false) {
                return (string) $file->store($directory, $disk);
            }

            $source = @imagecreatefromstring($binary);
            if (! $source) {
                return (string) $file->store($directory, $disk);
            }

            // Fix JPEG orientation from EXIF when available.
            if (in_array($mime, ['image/jpeg', 'image/jpg'], true) && function_exists('exif_read_data')) {
                $source = self::applyExifOrientation($source, $sourcePath);
            }

            $origWidth = imagesx($source);
            $origHeight = imagesy($source);
            if ($origWidth <= 0 || $origHeight <= 0) {
                return (string) $file->store($directory, $disk);
            }

            $maxDimension = max(64, $maxDimension);
            $scale = min(1.0, $maxDimension / max($origWidth, $origHeight));
            $targetWidth = max(1, (int) round($origWidth * $scale));
            $targetHeight = max(1, (int) round($origHeight * $scale));

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            if (! $canvas) {
                return (string) $file->store($directory, $disk);
            }

            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);

            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $origWidth, $origHeight);

            $tempFile = tempnam(sys_get_temp_dir(), 'nb_webp_');
            if ($tempFile === false) {
                return (string) $file->store($directory, $disk);
            }

            try {
                $encoded = @imagewebp($canvas, $tempFile, max(40, min(95, $quality)));
                $webpData = $encoded ? file_get_contents($tempFile) : false;
            } finally {
                if (is_file($tempFile)) {
                    @unlink($tempFile);
                }
            }

            if ($webpData === false || $webpData === '') {
                return (string) $file->store($directory, $disk);
            }

            // If an already-small uploaded file wasn't resized and WebP isn't smaller, keep the original.
            $origSize = (int) $file->getSize();
            if ($scale >= 1.0 && $origSize > 0 && strlen($webpData) >= $origSize) {
                return (string) $file->store($directory, $disk);
            }

            $filename = Str::random(40).'.webp';
            $relativePath = trim($directory, '/').'/'.$filename;

            if (! Storage::disk($disk)->put($relativePath, $webpData)) {
                return (string) $file->store($directory, $disk);
            }

            return $relativePath;
        } catch (Throwable) {
            return (string) $file->store($directory, $disk);
        } finally {
            if ($canvas instanceof \GdImage) {
                imagedestroy($canvas);
            }
            if ($source instanceof \GdImage) {
                imagedestroy($source);
            }
        }
    }

    private static function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => @imagerotate($image, 180, 0),
            6 => @imagerotate($image, -90, 0),
            8 => @imagerotate($image, 90, 0),
            default => false,
        };

        if ($rotated instanceof \GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
