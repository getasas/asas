<?php

namespace Modules\Media\Traits;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Modules\Media\Models\Media;
use Modules\Media\Mutators\MediaMutator;

trait HasMedia
{
    /** Buffered hashes keyed by collection */
    protected array $pendingMediaHashes = [];

    public MediaMutator $mutator;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->mutator = new MediaMutator($this->media_keys ?? [], $this);
    }

    public static function bootHasMedia(): void
    {
        static::saved(function (self $model): void {
            if (empty($model->pendingMediaHashes)) {
                return;
            }

            foreach ($model->pendingMediaHashes as $collection => $hashes) {
                $model->attachMediaByHash($hashes, $collection);
            }

            $model->pendingMediaHashes = [];
            $model->unsetRelation('media');
        });

        static::deleting(function (self $model): void {
            $model->media()->each(fn (Media $media) => $media->forceDelete());
        });
    }

    # ## Accessors & Mutators ###
    public function setAttribute($key, $value)
    {
        if ($this->isMediaKey($key)) {
            $hashes = $this->normalizeHashes($value);
            if ($hashes) {
                $this->pendingMediaHashes[$key] = $hashes;
            }

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    public function getAttribute($key)
    {
        if ($this->isMediaKey($key)) {
            return $this->getMediaUrl($key);
        }

        return parent::getAttribute($key);
    }

    # ## Relations ###
    /**
     * Polymorphic relationship to the media model.
     */
    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'model')->orderBy('sort_order');
    }

    # ## Helpers ###
    /**
     * Attach media files by hash.
     *
     * @param  string|array  $hashes
     * @param  string|null  $collection
     * @return bool
     */
    public function attachMediaByHash(string|array $hashes, ?string $collection = null): bool
    {
        $hashes     = is_array($hashes) ? $hashes : [$hashes];
        $isMultiple = $this->isMultipleMedia($collection);

        if (! $isMultiple) {
            $hashes = array_slice($hashes, 0, 1); // Keep only the first element for single media
        }

        DB::transaction(function () use ($hashes, $collection, $isMultiple) {
            foreach ($hashes as $hash) {
                $media = Media::query()->where('hash', $hash)->first();
                if (! $media) {
                    continue;
                }

                # Check if the current media already exists in the collection
                if ($this->media()->where('collection', $collection)->where('hash', $hash)->exists()) {
                    continue;
                }

                # Clear existing media if it's a single media collection
                if (! $isMultiple) {
                    $this->clearExistingMedia($collection);
                }

                # Attach media to the model
                $media->update([
                    'model_type' => $this->getMorphClass(),
                    'model_id'   => $this->getKey(),
                    'collection' => $collection,
                    'is_temp'    => false,
                    'sort_order' => $this->nextSortOrder($collection),
                ]);
            }
        });

        return true;
    }

    /**
     * Get the full URL of media in a given collection.
     *
     * Returns a placeholder URL if no media is attached.
     *
     * @param  string|null  $collection
     * @return string|array|null
     */
    public function getMediaUrl(?string $collection = null): array|string|null
    {
        $items = $this->media()->where('collection', $collection)->get();

        if ($items->isEmpty()) {
            return $this->getMediaPlaceholder($collection);
        }

        if ($this->isMultipleMedia($collection)) {
            return $items->map(fn (Media $m) => $m->url())->all();
        }

        return $items->first()->url();
    }

    /**
     * Dynamic accessor to get media URLs.
     *
     * @return array
     */
    public function getMediaUrlsAttribute(): array
    {
        $urls = [];
        foreach ($this->media_keys as $key => $isMultiple) {
            $mediaUrl   = $this->getMediaUrl($key);
            $urls[$key] = $isMultiple && is_array($mediaUrl) ? $mediaUrl : ($mediaUrl ?: null);
        }

        return $urls;
    }

    /**
     * Clear existing media from a collection.
     *
     * @param  string  $collection
     * @return void
     */
    private function clearExistingMedia(string $collection): void
    {
        $this->media()->where('collection', $collection)->each(fn (Media $media) => $media->forceDelete());
        $this->unsetRelation('media');
    }

    protected function nextSortOrder(?string $collection): int
    {
        return (int) ($this->media()->where('collection', $collection)->max('sort_order') ?? 0) + 1;
    }

    protected function isMediaKey(string $key): bool
    {
        return array_key_exists($key, $this->media_keys);
    }

    /**
     * Get the full config for a media collection key.
     *
     * Returns normalized config with defaults applied.
     *
     * @param  string  $collection
     * @return array
     */
    public function getMediaConfig(string $collection): array
    {
        $config = $this->media_keys[$collection] ?? null;

        # Old format (bool) — convert to array
        if (! is_array($config)) {
            return [
                'multiple'    => (bool) $config,
                'max_width'   => null,
                'max_height'  => null,
                'max_size_kb' => (int) config('media.max_upload_size', 10240),
                'extensions'  => config('media.allowed_mimes', []),
                'placeholder' => null,
            ];
        }

        # New format — merge with defaults
        return [
            'multiple'    => (bool) ($config['multiple'] ?? false),
            'max_width'   => $config['max_width']   ?? null,
            'max_height'  => $config['max_height']  ?? null,
            'max_size_kb' => $config['max_size_kb'] ?? (int) config('media.max_upload_size', 10240),
            'extensions'  => $config['extensions']  ?? config('media.allowed_mimes', []),
            'placeholder' => $config['placeholder'] ?? null,
        ];
    }

    /**
     * Get validation rules for a media collection key.
     *
     * Returns Laravel validation rules array ready to use in a FormRequest.
     *
     * @param  string  $collection
     * @return array
     */
    public function getMediaValidationRules(string $collection): array
    {
        $config = $this->getMediaConfig($collection);
        $rules  = [];

        $maxKb      = $config['max_size_kb'];
        $extensions = $config['extensions'];
        $maxWidth   = $config['max_width'];
        $maxHeight  = $config['max_height'];

        $fileRules = ['file'];

        if ($maxKb) {
            $fileRules[] = "max:{$maxKb}";
        }

        if (! empty($extensions)) {
            $fileRules[] = 'mimes:'.implode(',', $extensions);
        }

        if ($maxWidth && $maxHeight) {
            $fileRules[] = "dimensions:max_width={$maxWidth},max_height={$maxHeight}";
        }

        if ($config['multiple']) {
            $rules[$collection]       = ['nullable', 'array'];
            $rules["{$collection}.*"] = $fileRules;
        } else {
            $rules[$collection] = array_merge(['nullable'], $fileRules);
        }

        return $rules;
    }

    /**
     * Get all media configs for this model (useful for API docs / frontend).
     *
     * @return array
     */
    public function getAllMediaConfigs(): array
    {
        $configs = [];
        foreach ($this->media_keys as $key => $value) {
            $configs[$key] = $this->getMediaConfig($key);
        }

        return $configs;
    }

    /**
     * Get the placeholder URL for a media collection when no media is attached.
     *
     * Priority:
     * 1. Inline placeholder from media_keys config on the model
     * 2. Model-specific from config/media.php
     * 3. Collection default from config/media.php
     * 4. Global fallback from config/media.php
     *
     * @param  string|null  $collection
     * @return string|array|null
     */
    protected function getMediaPlaceholder(?string $collection): string|array|null
    {
        $isMultiple = $this->isMultipleMedia($collection);

        # 1. Inline placeholder from model's media_keys config
        $keyConfig = $this->media_keys[$collection] ?? null;
        if (is_array($keyConfig) && ! empty($keyConfig['placeholder'])) {
            return $isMultiple ? [$keyConfig['placeholder']] : $keyConfig['placeholder'];
        }

        # 2. Model-specific from config file
        $modelKey = strtolower(class_basename($this));
        $specific = config("media.placeholders.{$modelKey}.{$collection}");
        if ($specific) {
            return $isMultiple ? [$specific] : $specific;
        }

        # 3. Collection default
        $default = config("media.placeholders.default.{$collection}");
        if ($default) {
            return $isMultiple ? [$default] : $default;
        }

        # 4. Global fallback
        $fallback = config('media.placeholders.fallback');
        if ($fallback) {
            return $isMultiple ? [$fallback] : $fallback;
        }

        return $isMultiple ? [] : null;
    }

    /**
     * Check if a collection is intended for multiple media.
     *
     * Supports both old format (bool) and new format (array with 'multiple' key).
     *
     * @param  string|null  $collection
     * @return bool
     */
    private function isMultipleMedia(?string $collection = null): bool
    {
        $config = $this->media_keys[$collection] ?? false;

        # New format: array with config
        if (is_array($config)) {
            return (bool) ($config['multiple'] ?? false);
        }

        # Old format: bool directly
        return (bool) $config;
    }

    protected function normalizeHashes($value): array
    {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return [];
            }

            return array_values(array_filter(array_map('trim', explode(',', $value))));
        }

        if (is_array($value)) {
            $out = [];
            foreach ($value as $v) {
                if (is_string($v) && $v !== '') {
                    $out[] = $v;
                } elseif (is_array($v) && isset($v['hash']) && is_string($v['hash'])) {
                    $out[] = $v['hash'];
                }
            }

            return array_values(array_unique($out));
        }

        return [];
    }

    /**
     * Force delete a media file (storage cleanup handled by MediaObserver).
     */
    private function forceDeleteMedia(Media $media): void
    {
        $media->forceDelete();
    }
}
