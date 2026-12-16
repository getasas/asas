<?php

declare(strict_types=1);

namespace App\Infrastructure\FeatureFlags;

use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;

/**
 * Default binding of FeatureFlagServiceInterface: every flag is off.
 *
 * The optional feature-flags module replaces it with the database-backed service. Without that module,
 * feature('x') returns false, the bootstrap payload carries an empty flag map and invalidate() does nothing.
 *
 * @see FeatureFlagServiceInterface
 */
class NullFeatureFlagService implements FeatureFlagServiceInterface
{
    public function isEnabled(string $key): bool
    {
        return false;
    }

    public function getAllFlags(): array
    {
        return [];
    }

    public function invalidate(): void {}
}
