<?php

declare(strict_types=1);

namespace Modules\Media\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Media\Contracts\MediaStorageInterface;
use Modules\Media\Models\Media;

class ExtractVideoThumbnailJob implements ShouldQueue
{
    use Queueable;

    public function __construct(protected int $media_id) {}

    public function handle(MediaStorageInterface $storage): void
    {
        try {
            $media = Media::query()->find($this->media_id);

            if (! $media || ! $media->isVideo()) {
                return;
            }

            $thumbnailPath = $this->generateThumbnail($media, $storage);

            if ($thumbnailPath === null) {
                return;
            }

            $meta              = $media->meta ?? [];
            $meta['thumbnail'] = $thumbnailPath;
            $media->update(['meta' => $meta]);
        } catch (\Exception $e) {
            log_activity('error', [
                'message'  => 'ExtractVideoThumbnailJob: '.$e->getMessage(),
                'media_id' => $this->media_id,
            ]);
        }
    }

    private function generateThumbnail(Media $media, MediaStorageInterface $storage): ?string
    {
        $videoPath     = $storage->fullPath($media->path, $media->disk);
        $thumbnailPath = 'thumbnails/'.pathinfo($media->path, PATHINFO_FILENAME).'_thumb.jpg';
        $thumbFullPath = $storage->fullPath($thumbnailPath, $media->disk);

        $thumbDir = dirname($thumbFullPath);
        if (! is_dir($thumbDir)) {
            mkdir($thumbDir, 0755, true);
        }

        exec(
            'ffmpeg -y -i '.escapeshellarg($videoPath)
            .' -ss 00:00:01 -vframes 1 '
            .escapeshellarg($thumbFullPath)
            .' > /dev/null 2>&1',
        );

        return $storage->exists($thumbnailPath, $media->disk) ? $thumbnailPath : null;
    }
}
