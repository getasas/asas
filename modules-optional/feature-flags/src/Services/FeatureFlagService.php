<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Services;

use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;
use Illuminate\Support\Facades\Cache;
use Modules\FeatureFlags\Models\FeatureFlag;

/**
 * Feature flag service with versioned caching and targeting evaluation.
 *
 * Uses the same version-counter strategy as SmartResponseCache: on flag
 * update, the version increments and the next read hits a fresh cache key.
 * Zero DB queries for flag checks after the first cache warm.
 *
 * @package Modules\FeatureFlags\Services
 *
 * @see FeatureFlagServiceInterface
 * @see FlagTargetingEvaluator
 *
 * @example
 * // Check a flag (uses cached evaluation)
 * if (feature('checkout_v2')) { ... }
 *
 * // After admin updates a flag:
 * app(FeatureFlagServiceInterface::class)->invalidate();
 */
class FeatureFlagService implements FeatureFlagServiceInterface
{
    # ── Constants ─────────────────────────────────────────────────────────────

    /** @var int Cache TTL in seconds (5 minutes) */
    private const TTL = 300;

    /** @var string Version counter key for cache invalidation */
    private const VERSION_KEY = 'feature_flags:version';

    /** @var string Cache key prefix for the flags map */
    private const CACHE_PREFIX = 'feature_flags:map:v';

    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly FlagTargetingEvaluator $evaluator,
    ) {}

    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * {@inheritdoc}
     */
    public function isEnabled(string $key): bool
    {
        $flags = $this->loadFlags();

        if (! isset($flags[$key])) {
            return false;
        }

        $flag = $flags[$key];

        # Globally disabled = always off
        if (! $flag['enabled']) {
            return false;
        }

        # No targeting rules = globally enabled
        if (empty($flag['targeting_rules'])) {
            return true;
        }

        # Evaluate targeting rules against current context
        return $this->evaluator->evaluate($flag['targeting_rules']);
    }

    /**
     * {@inheritdoc}
     */
    public function getAllFlags(): array
    {
        $flags = $this->loadFlags();

        # Return simple key => bool map for client consumption
        $result = [];
        foreach ($flags as $key => $flag) {
            $result[$key] = $flag['enabled'] && (
                empty($flag['targeting_rules']) || $this->evaluator->evaluate($flag['targeting_rules'])
            );
        }

        return $result;
    }

    /**
     * {@inheritdoc}
     */
    public function invalidate(): void
    {
        # Best-effort: forget the old cached entry
        $oldVersion = $this->getVersion();
        Cache::forget(self::CACHE_PREFIX.$oldVersion);

        # Bump version — next read uses a new key
        Cache::increment(self::VERSION_KEY);
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Load all flags from cache (or DB on miss).
     *
     * @return array<string, array{enabled: bool, targeting_rules: array}>
     */
    private function loadFlags(): array
    {
        $version  = $this->getVersion();
        $cacheKey = self::CACHE_PREFIX.$version;

        return Cache::remember($cacheKey, self::TTL, function () {
            return FeatureFlag::all()
                ->keyBy('key')
                ->map(fn (FeatureFlag $flag) => [
                    'enabled'         => $flag->is_enabled,
                    'targeting_rules' => $flag->targeting_rules ?? [],
                ])
                ->toArray();
        });
    }

    /**
     * Get the current cache version number.
     *
     * @return int
     */
    private function getVersion(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 0);
    }
}
