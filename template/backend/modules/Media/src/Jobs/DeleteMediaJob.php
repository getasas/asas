<?php

declare(strict_types=1);

namespace Modules\Media\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Media\Contracts\MediaStorageInterface;
use Modules\Media\Models\Media;

class DeleteMediaJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $mediaId) {}

    public function handle(MediaStorageInterface $storage): void
    {
        $media = Media::withTrashed()->find($this->mediaId);

        if (! $media) {
            return;
        }

        $storage->deleteFiles($media);
        $media->forceDelete();
    }
}
