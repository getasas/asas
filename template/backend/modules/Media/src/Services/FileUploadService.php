<?php

declare(strict_types=1);

namespace Modules\Media\Services;

use App\Support\Modules\CurrentUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Artisan;
use Modules\Media\Contracts\MediaStorageInterface;
use Modules\Media\Models\Media;

class FileUploadService
{
    public function __construct(
        private readonly MediaStorageInterface $storage,
        private readonly ImageProcessor $imageProcessor,
    ) {}

    public function index(?Model $actor = null): LengthAwarePaginator
    {
        $query = Media::query()->latest();

        if (! $actor) {
            return $query->whereKey(0)->paginate();
        }

        return $query
            ->where(function ($query) use ($actor): void {
                $query
                    ->where('meta->uploader_id', $actor->getKey())
                    ->orWhere(function ($query) use ($actor): void {
                        $query
                            ->where('model_type', $actor->getMorphClass())
                            ->where('model_id', $actor->getKey());
                    });
            })
            ->paginate();
    }

    public function upload(
        ?Model $model,
        UploadedFile $file,
        string $collection = 'default',
        ?Model $uploader = null,
    ): Media {
        $uploader ??= $this->currentUploader();
        $this->assertWithinQuota($file, $uploader);

        $disk = (string) config('media.disk', 'public');
        $meta = $this->uploaderMeta($uploader);

        $processed = $this->imageProcessor->process($file, $collection);

        if ($processed !== null) {
            $path     = $processed['path'];
            $mimeType = $processed['mime_type'];
            $size     = $processed['size'];
            $meta     = array_merge($meta, $processed['meta']);
        } else {
            $stored               = $this->storage->storeRaw($file, "uploads/{$collection}", $disk);
            $path                 = $stored['path'];
            $mimeType             = (string) $file->getMimeType();
            $size                 = (int) $file->getSize();
            $meta['content_hash'] = hash_file('sha256', $file->getRealPath());
        }

        return Media::query()->create([
            'hash'          => bin2hex(random_bytes(16)),
            'disk'          => $disk,
            'path'          => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type'     => $mimeType,
            'size'          => $size,
            'collection'    => $collection,
            'is_temp'       => true,
            'model_type'    => $model?->getMorphClass(),
            'model_id'      => $model?->getKey(),
            'meta'          => $meta,
        ]);
    }

    public function delete(int|string $mediaId, ?Model $actor = null): bool
    {
        $media = Media::query()->find($mediaId);

        if (! $media || ! $actor || ! $this->canManage($media, $actor)) {
            return false;
        }

        $media->forceDelete();

        return true;
    }

    public function clearOrphanedMedia(): bool
    {
        $exitCode = Artisan::call('media:clean-orphaned');

        return $exitCode === 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toUploadPayload(Media $media): array
    {
        $payload = [
            'id'            => $media->id,
            'hash'          => $media->hash,
            'url'           => $media->url(),
            'mime_type'     => $media->mime_type,
            'size'          => $media->size,
            'original_name' => $media->original_name,
        ];

        $variants = $media->variantUrls();
        if ($variants !== []) {
            $payload['variants'] = $variants;
        }

        return $payload;
    }

    private function assertWithinQuota(UploadedFile $file, ?Model $uploader): void
    {
        $quota = (int) config('media.storage_quota', 0);

        if ($quota <= 0 || ! $uploader) {
            return;
        }

        $used = Media::query()
            ->where('meta->uploader_id', $uploader->getKey())
            ->get(['size', 'meta'])
            ->sum(function (Media $media): int {
                return (int) $media->size + array_sum($media->meta['variant_sizes'] ?? []);
            });

        if (($used + $file->getSize()) > $quota) {
            abort(422, __('Storage quota exceeded.'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function uploaderMeta(?Model $uploader): array
    {
        if (! $uploader) {
            return [];
        }

        return [
            'uploader_id'   => $uploader->getKey(),
            'uploader_type' => $uploader->getMorphClass(),
        ];
    }

    private function currentUploader(): ?Model
    {
        $user = CurrentUser::get() ?? auth()->user();

        return $user instanceof Model ? $user : null;
    }

    private function canManage(Media $media, Model $actor): bool
    {
        $meta = $media->meta ?? [];

        if ((string) ($meta['uploader_id'] ?? '') === (string) $actor->getKey()) {
            return true;
        }

        return $media->model_type        === $actor->getMorphClass()
            && (string) $media->model_id === (string) $actor->getKey();
    }
}
