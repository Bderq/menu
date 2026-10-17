<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ImageOptimizer
{
    private const MIN_QUALITY = 50;

    /**
     * Stores the untouched original alongside a resized WebP copy, and
     * returns the path to the optimized copy (what the app should display).
     */
    public static function store(
        TemporaryUploadedFile $file,
        string $directory,
        string $baseName,
        int $targetWidth = 800,
        int $quality = 80,
        string $disk = 'public',
        ?int $maxKb = null,
    ): string {
        $extension = strtolower($file->getClientOriginalExtension()) ?: 'jpg';

        $originalPath = trim($directory . '/originals/' . $baseName . '-' . time() . '.' . $extension, '/');
        Storage::disk($disk)->put($originalPath, file_get_contents($file->getRealPath()));

        $optimizedPath = trim($directory . '/' . $baseName . '.webp', '/');

        $image = self::loadImage($file->getRealPath(), $file->getMimeType());

        if ($image === null) {
            // Couldn't decode via GD (unsupported format) — fall back to the raw file.
            Storage::disk($disk)->put($optimizedPath, file_get_contents($file->getRealPath()));

            return $optimizedPath;
        }

        if (imagesx($image) > $targetWidth) {
            $resized = imagescale($image, $targetWidth);

            if ($resized) {
                imagedestroy($image);
                $image = $resized;
            }
        }

        $optimizedFullPath = Storage::disk($disk)->path($optimizedPath);

        if (! is_dir(dirname($optimizedFullPath))) {
            mkdir(dirname($optimizedFullPath), 0755, true);
        }

        imagewebp($image, $optimizedFullPath, $quality);

        // Textured/noisy photos barely shrink at a fixed quality (a 1131px blue
        // texture stayed at 241 KB at q80): step quality down until it fits the budget.
        if ($maxKb !== null) {
            clearstatcache(true, $optimizedFullPath);

            while ($quality > self::MIN_QUALITY && filesize($optimizedFullPath) > $maxKb * 1024) {
                $quality = max($quality - 6, self::MIN_QUALITY);
                imagewebp($image, $optimizedFullPath, $quality);
                clearstatcache(true, $optimizedFullPath);
            }
        }

        imagedestroy($image);

        return $optimizedPath;
    }

    /**
     * @return \GdImage|null
     */
    private static function loadImage(string $path, ?string $mimeType)
    {
        return match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($path) ?: null,
            'image/png' => self::loadPng($path),
            'image/webp' => @imagecreatefromwebp($path) ?: null,
            default => null,
        };
    }

    /**
     * @return \GdImage|null
     */
    private static function loadPng(string $path)
    {
        $image = @imagecreatefrompng($path);

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        return $image;
    }
}
