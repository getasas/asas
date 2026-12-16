<?php

declare(strict_types=1);

namespace App\Infrastructure\Cache;

use App\Contracts\Cache\SmartCacheInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Smart response cache with automatic version-counter invalidation.
 *
 * Instead of relying on time-based expiry alone, each cache entry is keyed
 * with a version number per table. When data changes, the version bumps
 * and all subsequent reads miss the old cache — guaranteeing freshness
 * without manual Cache::forget() calls scattered through the codebase.
 *
 * @package App\Infrastructure\Cache
 *
 * @see VersionCounter
 * @see SmartCacheInterface
 *
 * @example
 * $data = app(SmartCacheInterface::class)->remember('home_feed', ['products', 'categories'], function () {
 *     return Product::featured()->with('category')->get();
 * });
 */
class SmartResponseCache implements SmartCacheInterface
{
    # ── Constants ─────────────────────────────────────────────────────────────

    /** @var int Default cache TTL in seconds (24 hours) */
    private const DEFAULT_TTL = 86400;

    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly VersionCounter $versionCounter,
    ) {}

    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * {@inheritdoc}
     */
    public function remember(string $endpoint, array $tables, callable $callback, int $ttl = self::DEFAULT_TTL): mixed
    {
        $cacheKey = $this->generateKey($endpoint, $tables);

        return Cache::remember($cacheKey, $ttl, $callback);
    }

    /**
     * {@inheritdoc}
     */
    public function bumpVersion(string $table): void
    {
        $this->versionCounter->bump("table:{$table}");
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Generate a composite cache key from endpoint name and table versions.
     *
     * The key changes whenever any monitored table's version is bumped,
     * causing an automatic cache miss on the next read.
     *
     * @param  string  $endpoint  The logical endpoint identifier
     * @param  array  $tables  Table names to include in the key hash
     * @return string A unique cache key that changes when any table is modified
     */
    private function generateKey(string $endpoint, array $tables): string
    {
        # Build version signatures for each table to create a unique composite key
        $signatures = array_map(
            fn (string $table) => "{$table}:v{$this->versionCounter->get("table:{$table}")}",
            $tables,
        );

        return "{$endpoint}:".md5(implode('|', $signatures));
    }
}
