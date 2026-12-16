<?php

use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;

if (! function_exists('feature')) {
    /**
     * Check if a feature flag is enabled for the current context.
     *
     * Uses the cached flag map — zero DB queries after first load.
     *
     * @param  string  $key  Feature flag key identifier
     * @return bool True if the feature is enabled
     */
    function feature(string $key): bool
    {
        return app(FeatureFlagServiceInterface::class)->isEnabled($key);
    }
}
