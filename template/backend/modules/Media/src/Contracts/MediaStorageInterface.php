<?php

declare(strict_types=1);

namespace Modules\Media\Contracts;

use Illuminate\Http\UploadedFile;
use Modules\Media\Models\Media;

interface MediaStorageInterface
{
    /**
     * Store a processed file on the configured disk.
     *
     * @param  string  $contents  Raw file contents
     * @param  string  $path  Relative path on disk
     * @param  string|null  $disk  Disk name (defaults to config)
     */
    public function put(string $contents, string $path, ?string $disk = null): void;

    /**
     * Delete every physical file associated with a media record.
     */
    public function deleteFiles(Media $media): void;

    /**
     * Resolve a public URL for a stored path.
     */
    public function url(string $path, ?string $disk = null): string;

    /**
     * Store an uploaded file without processing.
     *
     * @return array{path: string, disk: string}
     */
    public function storeRaw(UploadedFile $file, string $directory, ?string $disk = null): array;

    public function exists(string $path, ?string $disk = null): bool;

    public function fullPath(string $path, ?string $disk = null): string;
}
