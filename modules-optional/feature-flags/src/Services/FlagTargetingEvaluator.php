<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Services;

/**
 * Evaluates targeting rules for feature flags against the current context.
 *
 * Supports multiple rule types:
 * - country: matches against the user's resolved country code
 * - version: minimum app version check
 * - segment: user segment membership
 * - percentage: deterministic percentage rollout (hash-based, no randomness)
 *
 * All rules must pass (AND logic) — if any rule fails, the flag is disabled.
 *
 * @package Modules\FeatureFlags\Services
 *
 * @see FeatureFlagService
 *
 * @example
 * // targeting_rules JSON example:
 * [
 *     {"type": "country", "values": ["EG", "SA"]},
 *     {"type": "version", "min_version": "2.0.0"},
 *     {"type": "percentage", "value": 50, "seed": "checkout_v2"}
 * ]
 */
class FlagTargetingEvaluator
{
    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * Evaluate all targeting rules against the current request context.
     *
     * @param  array  $rules  Array of targeting rule objects
     * @return bool True if ALL rules pass (flag is enabled for this context)
     */
    public function evaluate(array $rules): bool
    {
        foreach ($rules as $rule) {
            $passes = match ($rule['type'] ?? null) {
                'country'    => $this->evaluateCountry($rule),
                'version'    => $this->evaluateVersion($rule),
                'segment'    => $this->evaluateSegment($rule),
                'percentage' => $this->evaluatePercentage($rule),
                default      => true, // Unknown rule types pass by default
            };

            if (! $passes) {
                return false;
            }
        }

        return true;
    }

    # ── Rule Evaluators ───────────────────────────────────────────────────────

    /**
     * Check if the current user's country is in the allowed list.
     */
    private function evaluateCountry(array $rule): bool
    {
        $currentCountry = request()->header('X-Country')
            ?? auth()->user()?->country_code
            ?? null;

        if (! $currentCountry) {
            return false;
        }

        return in_array($currentCountry, $rule['values'] ?? [], true);
    }

    /**
     * Check if the client app version meets the minimum requirement.
     */
    private function evaluateVersion(array $rule): bool
    {
        $appVersion = request()->header('X-App-Version', '0.0.0');
        $minVersion = $rule['min_version'] ?? '0.0.0';

        return version_compare($appVersion, $minVersion, '>=');
    }

    /**
     * Check if the current user belongs to the target segment.
     */
    private function evaluateSegment(array $rule): bool
    {
        $userSegment = auth()->user()?->segment ?? null;

        if (! $userSegment) {
            return false;
        }

        return in_array($userSegment, $rule['values'] ?? [], true);
    }

    /**
     * Deterministic percentage rollout based on user ID hash.
     *
     * Uses CRC32 hash of user ID + seed for consistent assignment —
     * the same user always gets the same result for the same flag.
     */
    private function evaluatePercentage(array $rule): bool
    {
        $userId = auth()->id();

        if (! $userId) {
            return false;
        }

        $seed      = $rule['seed'] ?? 'default';
        $threshold = (int) ($rule['value'] ?? 0);

        # Deterministic hash: same user + same seed = same bucket
        $bucket = abs(crc32("{$userId}:{$seed}")) % 100;

        return $bucket < $threshold;
    }
}
