<?php

declare(strict_types=1);

namespace Modules\Media\Observers;

use Modules\Media\Contracts\MediaStorageInterface;
use Modules\Media\Jobs\ExtractVideoThumbnailJob;
use Modules\Media\Models\Media;

class MediaObserver
{
    public function __construct(
        private readonly MediaStorageInterface $storage,
    ) {}

    /**
     * Queue video thumbnail extraction after the response is sent.
     */
    public function created(Media $media): void
    {
        if ($media->isVideo()) {
            ExtractVideoThumbnailJob::dispatchAfterResponse($media->id);
        }
    }

    /**
     * Remove all physical files when a media row is permanently deleted.
     */
    public function forceDeleting(Media $media): void
    {
        $this->storage->deleteFiles($media);
    }
}
