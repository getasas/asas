<?php

declare(strict_types=1);

namespace Modules\Media\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Compresses and converts images using PHP GD.
 *
 * Generates configurable variants (thumbnail, medium, large) stored
 * alongside the original under uploads/{collection}/variants/.
 */
class ImageProcessor
{
    public function __construct(
        private readonly MediaStorage $storage,
    ) {}

    /**
     * @return array{
     *     path: string,
     *     mime_type: string,
     *     size: int,
     *     meta: array<string, mixed>
     * }|null  Null when the file is not a processable raster image.
     */
    public function process(UploadedFile $file, string $collection): ?array
    {
        if (! $this->canProcess($file)) {
            return null;
        }

        $config = config('media.image_optimization', []);
        if (! ($config['enabled'] ?? true) || ! extension_loaded('gd')) {
            return null;
        }

        $source = $this->loadImage($file->getRealPath(), $file->getMimeType());
        if ($source === null) {
            return null;
        }

        $disk        = (string) config('media.disk', 'public');
        $baseName    = Str::uuid()->toString();
        $directory   = "uploads/{$collection}";
        $convertWebp = (bool) ($config['convert_to_webp'] ?? true);
        $quality     = (int) ($config['webp_quality'] ?? 82);
        $extension   = $convertWebp ? 'webp' : $this->extensionFromMime($file->getMimeType());
        $mainPath    = "{$directory}/{$baseName}.{$extension}";

        $mainBinary = $this->encode($source, $extension, $quality);
        $this->storage->put($mainBinary, $mainPath, $disk);

        $meta = [
            'content_hash'  => hash_file('sha256', $file->getRealPath()),
            'original_mime' => $file->getMimeType(),
        ];

        $variants     = [];
        $variantSizes = [];
        if (config('media.variants_enabled', true)) {
            foreach (config('media.variants', []) as $name => $preset) {
                $variantPath  = "{$directory}/variants/{$baseName}_{$name}.{$extension}";
                $variantImage = $this->resize(
                    $source,
                    (int) ($preset['width'] ?? 800),
                    (int) ($preset['height'] ?? 800),
                    (string) ($preset['fit'] ?? 'contain'),
                );

                if ($variantImage === null) {
                    continue;
                }

                $variantBinary = $this->encode($variantImage, $extension, $quality);
                $this->storage->put($variantBinary, $variantPath, $disk);
                imagedestroy($variantImage);
                $variants[$name]     = $variantPath;
                $variantSizes[$name] = strlen($variantBinary);
            }
        }

        if ($variants !== []) {
            $meta['variants']      = $variants;
            $meta['variant_sizes'] = $variantSizes;
        }

        imagedestroy($source);

        return [
            'path'      => $mainPath,
            'mime_type' => $convertWebp ? 'image/webp' : (string) $file->getMimeType(),
            'size'      => strlen($mainBinary),
            'meta'      => $meta,
        ];
    }

    public function canProcess(UploadedFile $file): bool
    {
        $mime = (string) $file->getMimeType();

        return in_array($mime, config('media.image_optimization.convert_mime_types', [
            'image/jpeg',
            'image/png',
        ]), true);
    }

    private function loadImage(string $path, string $mime): ?\GdImage
    {
        return match ($mime) {
            'image/jpeg', 'image/jpg' => @imagecreatefromjpeg($path) ?: null,
            'image/png'               => $this->loadPng($path),
            'image/webp'              => function_exists('imagecreatefromwebp') ? (@imagecreatefromwebp($path) ?: null) : null,
            'image/gif'               => @imagecreatefromgif($path) ?: null,
            default                   => null,
        };
    }

    private function loadPng(string $path): ?\GdImage
    {
        $image = @imagecreatefrompng($path);

        if ($image === false) {
            return null;
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);

        return $image;
    }

    private function encode(\GdImage $image, string $extension, int $quality): string
    {
        ob_start();

        match ($extension) {
            'webp'        => imagewebp($image, null, $quality),
            'png'         => imagepng($image, null, 6),
            'jpeg', 'jpg' => imagejpeg($image, null, $quality),
            default       => imagewebp($image, null, $quality),
        };

        return (string) ob_get_clean();
    }

    private function extensionFromMime(string $mime): string
    {
        return match ($mime) {
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
            default      => 'jpg',
        };
    }

    private function resize(\GdImage $source, int $maxWidth, int $maxHeight, string $fit): ?\GdImage
    {
        $srcWidth  = imagesx($source);
        $srcHeight = imagesy($source);

        if ($srcWidth <= 0 || $srcHeight <= 0) {
            return null;
        }

        if ($fit === 'cover') {
            $scale = max($maxWidth / $srcWidth, $maxHeight / $srcHeight);
        } else {
            $scale = min($maxWidth / $srcWidth, $maxHeight / $srcHeight, 1);
        }

        $targetWidth  = max(1, (int) round($srcWidth * $scale));
        $targetHeight = max(1, (int) round($srcHeight * $scale));

        if ($fit === 'cover') {
            $canvasWidth  = $maxWidth;
            $canvasHeight = $maxHeight;
        } else {
            $canvasWidth  = min($targetWidth, $maxWidth);
            $canvasHeight = min($targetHeight, $maxHeight);
        }

        $canvas = imagecreatetruecolor($canvasWidth, $canvasHeight);
        if ($canvas === false) {
            return null;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $canvasWidth, $canvasHeight, $transparent);

        $offsetX = (int) max(0, floor(($canvasWidth - $targetWidth) / 2));
        $offsetY = (int) max(0, floor(($canvasHeight - $targetHeight) / 2));

        imagecopyresampled(
            $canvas,
            $source,
            $offsetX,
            $offsetY,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $srcWidth,
            $srcHeight,
        );

        return $canvas;
    }
}
