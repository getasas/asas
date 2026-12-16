<?php

declare(strict_types=1);

namespace App\Contracts\Cache;

use App\Infrastructure\Cache\SmartResponseCache;

/**
 * Contract for the smart caching system with automatic invalidation.
 *
 * Provides version-counter-based cache invalidation where cache keys
 * incorporate table version numbers. When data changes, the version
 * bumps and all subsequent reads produce fresh results — eliminating
 * stale cache without manual Cache::forget() calls.
 *
 * @package App\Contracts\Cache
 *
 * @see SmartResponseCache
 *
 * @example
 * $data = app(SmartCacheInterface::class)->remember('products_list', ['products'], function () {
 *     return Product::active()->get();
 * });
 */
interface SmartCacheInterface
{
    /**
     * Cache a value with automatic table-freshness invalidation.
     *
     * @param  string  $endpoint  Logical cache identifier (e.g., "home_feed")
     * @param  array  $tables  Table names to monitor for changes
     * @param  callable  $callback  Function producing the value to cache
     * @param  int  $ttl  Maximum cache duration in seconds (default: 86400)
     * @return mixed The cached or freshly computed value
     */
    public function remember(string $endpoint, array $tables, callable $callback, int $ttl = 86400): mixed;

    /**
     * Increment the version counter for a table, invalidating all related caches.
     *
     * @param  string  $table  Database table name whose cache should be busted
     * @return void
     */
    public function bumpVersion(string $table): void;
}
