<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ImageOptimizer
{
    private const MAX_PIXELS = 24000000;

    /**
     * Store an uploaded image after a high-quality optimization when it is safe
     * and produces a smaller file. Non-images and unsupported images are stored
     * unchanged.
     */
    public function store(UploadedFile $file, string $directory, string $disk = 'public'): string
    {
        $optimizedPath = $this->optimizedCopy($file);

        if ($optimizedPath === null) {
            return $this->storeOriginal($file, $directory, $disk);
        }

        try {
            $optimizedSize = @filesize($optimizedPath);
            if (! is_int($optimizedSize) || $optimizedSize >= $file->getSize()) {
                return $this->storeOriginal($file, $directory, $disk);
            }

            $directory = trim($directory, '/');
            $path = ($directory === '' ? '' : $directory.'/').$file->hashName();
            $stream = @fopen($optimizedPath, 'rb');
            if ($stream === false) {
                return $this->storeOriginal($file, $directory, $disk);
            }

            try {
                $stored = Storage::disk($disk)->put($path, $stream);
            } finally {
                fclose($stream);
            }

            if (! $stored) {
                throw new RuntimeException('The optimized image could not be saved.');
            }

            return $path;
        } finally {
            @unlink($optimizedPath);
        }
    }

    private function storeOriginal(UploadedFile $file, string $directory, string $disk): string
    {
        $path = $file->store($directory, $disk);
        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The uploaded file could not be saved.');
        }

        return $path;
    }

    private function optimizedCopy(UploadedFile $file): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $mime = $file->getMimeType();
        $decoders = [
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
        ];
        $encoders = [
            'image/jpeg' => static fn (\GdImage $image, string $path): bool => imagejpeg($image, $path, 96),
            'image/png' => static fn (\GdImage $image, string $path): bool => imagepng($image, $path, 9),
            'image/webp' => static fn (\GdImage $image, string $path): bool => imagewebp($image, $path, 96),
        ];
        $encoderFunctions = [
            'image/jpeg' => 'imagejpeg',
            'image/png' => 'imagepng',
            'image/webp' => 'imagewebp',
        ];

        if (
            ! isset($decoders[$mime], $encoders[$mime], $encoderFunctions[$mime])
            || ! function_exists($decoders[$mime])
            || ! function_exists($encoderFunctions[$mime])
        ) {
            return null;
        }

        $imageInfo = @getimagesize($file->getPathname());
        if (! is_array($imageInfo) || ! isset($imageInfo[0], $imageInfo[1])) {
            return null;
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            return null;
        }

        if ($this->hasColorProfileOrUnsupportedMetadata($file->getPathname(), $mime)) {
            return null;
        }

        $orientation = $mime === 'image/jpeg' ? $this->jpegOrientation($file->getPathname()) : 1;
        if (in_array($orientation, [5, 7], true)) {
            return null;
        }

        $image = @$decoders[$mime]($file->getPathname());
        if (! $image instanceof \GdImage) {
            return null;
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'santim-image-');
        if (! is_string($temporaryPath)) {
            imagedestroy($image);

            return null;
        }

        try {
            if ($mime === 'image/jpeg') {
                $image = $this->applyJpegOrientation($image, $orientation);
            } elseif ($mime === 'image/png') {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }

            $encoded = $encoders[$mime]($image, $temporaryPath);
            if (! $encoded || ! is_file($temporaryPath)) {
                @unlink($temporaryPath);

                return null;
            }

            return $temporaryPath;
        } finally {
            imagedestroy($image);
        }
    }

    private function jpegOrientation(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $metadata = @exif_read_data($path, 'IFD0', true);
        $orientation = $metadata['IFD0']['Orientation'] ?? $metadata['Orientation'] ?? 1;

        return is_numeric($orientation) ? (int) $orientation : 1;
    }

    private function applyJpegOrientation(\GdImage $image, int $orientation): \GdImage
    {
        if (in_array($orientation, [2, 4], true)) {
            imageflip($image, $orientation === 2 ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);

            return $image;
        }

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);
        if (! $rotated instanceof \GdImage) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    private function hasColorProfileOrUnsupportedMetadata(string $path, string $mime): bool
    {
        $contents = @file_get_contents($path);
        if (! is_string($contents)) {
            return true;
        }

        $markers = match ($mime) {
            'image/jpeg' => ["ICC_PROFILE\0"],
            'image/png' => ['iCCP', 'sRGB', 'gAMA', 'cHRM'],
            'image/webp' => ['ICCP', 'EXIF', 'ANIM', 'ANMF'],
            default => [],
        };

        foreach ($markers as $marker) {
            if (str_contains($contents, $marker)) {
                return true;
            }
        }

        return false;
    }
}
