<?php

declare(strict_types=1);

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Observers\MediaObserver;

#[ObservedBy(MediaObserver::class)]
class Media extends Model
{
    use SoftDeletes;

    protected $table = 'media';

    protected $fillable = [
        'hash',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'is_temp',
        'model_type',
        'model_id',
        'collection',
        'sort_order',
        'meta',
    ];

    protected $casts = [
        'size'       => 'float',
        'sort_order' => 'integer',
        'is_temp'    => 'boolean',
        'meta'       => 'array',
    ];

    # ## Relations ###
    public function model(): Relation
    {
        return $this->morphTo();
    }

    # ## Helpers ###
    public function url(?string $variant = null): string
    {
        if ($variant !== null) {
            $variantPath = $this->meta['variants'][$variant] ?? null;

            if (is_string($variantPath) && $variantPath !== '') {
                return Storage::disk($this->disk)->url($variantPath);
            }
        }

        return Storage::disk($this->disk)->url($this->path);
    }

    /**
     * @return array<string, string>
     */
    public function variantUrls(): array
    {
        $variants = $this->meta['variants'] ?? [];
        $urls     = [];

        foreach ($variants as $name => $path) {
            if (is_string($path) && $path !== '') {
                $urls[$name] = Storage::disk($this->disk)->url($path);
            }
        }

        return $urls;
    }

    /**
     * All storage paths for this record (main file, variants, video thumbnail).
     *
     * @return list<string>
     */
    public function allStoragePaths(): array
    {
        $paths = [$this->path];

        foreach ($this->meta['variants'] ?? [] as $path) {
            if (is_string($path) && $path !== '') {
                $paths[] = $path;
            }
        }

        $thumbnail = $this->meta['thumbnail'] ?? null;
        if (is_string($thumbnail) && $thumbnail !== '') {
            $paths[] = $thumbnail;
        }

        return array_values(array_unique($paths));
    }

    public function isVideo(): bool
    {
        return str_starts_with((string) $this->mime_type, 'video/');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}
