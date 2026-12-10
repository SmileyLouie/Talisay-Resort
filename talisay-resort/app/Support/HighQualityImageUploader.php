<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores uploaded resort images at high quality with automatic EXIF orientation,
 * bicubic HD scaling for small/soft photos, and subtle crispness sharpening so
 * uploaded images never look blurry on hero banners or full-size previews.
 */
class HighQualityImageUploader
{
    public static function store(UploadedFile $file, string $directory = 'gallery'): string
    {
        if (! extension_loaded('gd')) {
            return $file->store($directory, 'public');
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            return $file->store($directory, 'public');
        }

        $info = @getimagesize($realPath);
        if (! is_array($info) || empty($info[0]) || empty($info[1]) || empty($info[2])) {
            return $file->store($directory, 'public');
        }

        [$origW, $origH, $type] = $info;

        $needsExifRotate = false;
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($realPath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $needsExifRotate = in_array($orientation, [3, 6, 8], true);
        }

        // Preserve original bytes 100% untouched (zero re-compression) when the photo is
        // already crisp HD (width >= 1200px, longest side <= 2560px) and upright.
        if ($origW >= 1200 && max($origW, $origH) <= 2560 && ! $needsExifRotate) {
            return $file->store($directory, 'public');
        }

        $img = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($realPath),
            IMAGETYPE_PNG  => @imagecreatefrompng($realPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($realPath) : false,
            default        => false,
        };

        if (! $img) {
            return $file->store($directory, 'public');
        }

        // Preserve alpha for PNG/WebP
        if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
            imagepalettetotruecolor($img);
            imagealphablending($img, true);
            imagesavealpha($img, true);
        }

        // Auto-orient JPEG phone photos via EXIF
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($realPath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $rotated = match ($orientation) {
                3 => imagerotate($img, 180, 0),
                6 => imagerotate($img, -90, 0),
                8 => imagerotate($img, 90, 0),
                default => null,
            };
            if ($rotated) {
                imagedestroy($img);
                $img = $rotated;
            }
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $longest = max($w, $h);

        // Ensure narrow/low-res photos (e.g. 675px-900px wide portrait images) are cleanly
        // upscaled so width reaches at least 1600px (up to 2.2x, capped at 2400px longest side)
        // for sharper display in wide hero banners; downscale extreme > 2560px files to 2560px.
        $scale = 1.0;
        if ($w < 1400) {
            $desiredScale = 1600 / max(1, $w);
            $maxByFactor = 2.2;
            $maxByCeiling = 2400 / max(1, $longest);
            $scale = min($desiredScale, $maxByFactor, $maxByCeiling);
        } elseif ($longest > 2560) {
            $scale = 2560 / $longest;
        }

        if (abs($scale - 1.0) > 0.02) {
            $newW = max(1, (int) round($w * $scale));
            $newH = max(1, (int) round($h * $scale));
            $scaled = imagescale($img, $newW, $newH, IMG_BICUBIC);
            if ($scaled) {
                if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
                    imagealphablending($scaled, true);
                    imagesavealpha($scaled, true);
                }
                imagedestroy($img);
                $img = $scaled;
            }
        }

        // Apply crispness sharpening (stronger clarity pass if image was upscaled; gentle pass otherwise)
        if ($type !== IMAGETYPE_PNG && function_exists('imageconvolution')) {
            $sharpenMatrix = $scale > 1.05
                ? [[0, -1, 0], [-1, 8, -1], [0, -1, 0]]
                : [[0, -1, 0], [-1, 10, -1], [0, -1, 0]];
            $divisor = $scale > 1.05 ? 4 : 6;
            @imageconvolution($img, $sharpenMatrix, $divisor, 0);
        }

        $ext = match ($type) {
            IMAGETYPE_PNG  => 'png',
            IMAGETYPE_WEBP => 'webp',
            default        => 'jpg',
        };

        $relativePath = trim($directory, '/') . '/' . Str::random(40) . '.' . $ext;
        $fullPath = Storage::disk('public')->path($relativePath);
        $dirPath = dirname($fullPath);
        if (! is_dir($dirPath)) {
            @mkdir($dirPath, 0775, true);
        }

        $saved = false;
        if ($type === IMAGETYPE_PNG) {
            $saved = @imagepng($img, $fullPath, 6);
        } elseif ($type === IMAGETYPE_WEBP && function_exists('imagewebp')) {
            $saved = @imagewebp($img, $fullPath, 98);
        } else {
            @imageinterlace($img, true);
            $saved = @imagejpeg($img, $fullPath, 98);
        }

        imagedestroy($img);

        if (! $saved || ! is_file($fullPath)) {
            return $file->store($directory, 'public');
        }

        return $relativePath;
    }
}
