<?php

declare(strict_types=1);

namespace App\Contracts\FeatureFlags;

use App\Infrastructure\FeatureFlags\NullFeatureFlagService;

/**
 * Contract for the feature flag management service.
 *
 * Provides feature toggle evaluation with targeting rules (country,
 * version, segment, percentage). Uses versioned caching for zero-DB-query
 * flag checks in production.
 *
 * @package App\Contracts\FeatureFlags
 *
 * @see NullFeatureFlagService
 *
 * @example
 * if (app(FeatureFlagServiceInterface::class)->isEnabled('checkout_v2')) {
 *     // New checkout flow
 * }
 */
interface FeatureFlagServiceInterface
{
    /**
     * Check if a specific feature flag is enabled for the current context.
     *
     * Evaluates targeting rules (country, version, segment, percentage)
     * against the current request context.
     *
     * @param  string  $key  The feature flag key identifier
     * @return bool True if the feature is enabled for the current context
     */
    public function isEnabled(string $key): bool;

    /**
     * Retrieve all feature flags as a key => enabled map.
     *
     * Used by the bootstrap endpoint to deliver all flags to the client.
     *
     * @return array<string, bool> Map of flag keys to their enabled state
     */
    public function getAllFlags(): array;

    /**
     * Invalidate the cached flag evaluations, forcing re-evaluation on next read.
     *
     * Call this after any admin creates, updates, or deletes a flag.
     *
     * @return void
     */
    public function invalidate(): void;
}
