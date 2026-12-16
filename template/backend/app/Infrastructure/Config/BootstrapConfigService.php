<?php

declare(strict_types=1);

namespace App\Infrastructure\Config;

use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;
use App\Contracts\Settings\AppConfigReaderInterface;
use App\Infrastructure\Cache\VersionCounter;
use Illuminate\Support\Facades\Cache;

/**
 * Assembles the bootstrap response for client app initialization.
 *
 * Delivers feature flags, app config, version
 * requirements, and maintenance status in a single cached response.
 * Cache invalidates via version-counter when any config changes.
 *
 * @package App\Infrastructure\Config
 *
 * @example
 * GET /api/v1/config/bootstrap?platform=ios&version=2.3.0
 */
class BootstrapConfigService
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly FeatureFlagServiceInterface $flags,
        private readonly VersionCounter $versionCounter,
        private readonly AppConfigReaderInterface $settings,
    ) {}

    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * Build the bootstrap payload for a specific platform and version.
     *
     * @param  string  $platform  Client platform: "ios", "android", "web"
     * @param  string  $appVersion  Client app version for force-update check
     * @return array The complete bootstrap response payload
     */
    public function getBootstrap(string $platform, string $appVersion): array
    {
        $version  = $this->versionCounter->get('bootstrap');
        $cacheKey = "bootstrap:v{$version}:{$platform}:{$appVersion}";

        return Cache::remember($cacheKey, 300, fn () => [
            'app'      => $this->getAppConfig($platform, $appVersion),
            'features' => $this->flags->getAllFlags(),
            'ui'       => $this->getConfigGroup('ui'),
            'limits'   => $this->getConfigGroup('limits'),
            'urls'     => $this->getConfigGroup('urls'),
        ]);
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    private function getAppConfig(string $platform, string $appVersion): array
    {
        $minVersion = config("bootstrap.min_version.{$platform}", '1.0.0');

        return [
            'min_version'  => $minVersion,
            'force_update' => version_compare($appVersion, $minVersion, '<'),
            'maintenance'  => [
                'enabled'   => (bool) config('bootstrap.maintenance.enabled', false),
                'message'   => config('bootstrap.maintenance.message'),
                'platforms' => config('bootstrap.maintenance.platforms', []),
            ],
        ];
    }

    private function getConfigGroup(string $group): array
    {
        return $this->settings->group($group);
    }
}
