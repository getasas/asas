<?php

declare(strict_types=1);

namespace Modules\Media\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Contracts\MediaStorageInterface;
use Modules\Media\Models\Media;

class MediaStorage implements MediaStorageInterface
{
    public function put(string $contents, string $path, ?string $disk = null): void
    {
        Storage::disk($disk ?? $this->disk())->put($path, $contents);
    }

    public function deleteFiles(Media $media): void
    {
        $disk = Storage::disk($media->disk);

        foreach ($media->allStoragePaths() as $path) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    public function url(string $path, ?string $disk = null): string
    {
        return Storage::disk($disk ?? $this->disk())->url($path);
    }

    public function storeRaw(UploadedFile $file, string $directory, ?string $disk = null): array
    {
        $diskName = $disk ?? $this->disk();

        return [
            'path' => $file->store($directory, $diskName),
            'disk' => $diskName,
        ];
    }

    public function exists(string $path, ?string $disk = null): bool
    {
        return Storage::disk($disk ?? $this->disk())->exists($path);
    }

    public function fullPath(string $path, ?string $disk = null): string
    {
        return Storage::disk($disk ?? $this->disk())->path($path);
    }

    private function disk(): string
    {
        return (string) config('media.disk', 'public');
    }
}
