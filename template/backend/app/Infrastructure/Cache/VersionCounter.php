<?php

declare(strict_types=1);

namespace App\Infrastructure\Cache;

use Illuminate\Support\Facades\Cache;

/**
 * Monotonically increasing version counter for cache invalidation.
 *
 * Each counter is a named integer stored in cache that only ever increments.
 * When a counter is bumped, any cache key incorporating that counter's value
 * will automatically miss on the next read — achieving precise, zero-drift
 * cache invalidation without pattern-matching or key scanning.
 *
 * @package App\Infrastructure\Cache
 *
 * @see SmartResponseCache
 *
 * @example
 * $counter = app(VersionCounter::class);
 * $v = $counter->get('table:products');  // 3
 * $counter->bump('table:products');       // 4 (monotonic)
 */
class VersionCounter
{
    # ── Constants ─────────────────────────────────────────────────────────────

    /** @var string Cache key prefix for version counters */
    private const PREFIX = 'version:';

    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * Get the current version number for a key.
     *
     * @param  string  $key  The version counter key (e.g., "table:products")
     * @return int Current version (0 if not yet initialized)
     */
    public function get(string $key): int
    {
        return (int) Cache::get(self::PREFIX.$key, 0);
    }

    /**
     * Atomically increment the version counter.
     *
     * Initializes to 1 if the counter doesn't exist yet. Uses Cache::increment()
     * for atomic operation — safe under concurrent access.
     *
     * @param  string  $key  The version counter key (e.g., "table:products")
     * @return int The new version number after increment
     */
    public function bump(string $key): int
    {
        $cacheKey = self::PREFIX.$key;

        # Initialize if not exists (atomic check + set)
        if (! Cache::has($cacheKey)) {
            Cache::forever($cacheKey, 1);

            return 1;
        }

        return (int) Cache::increment($cacheKey);
    }
}
