<?php

declare(strict_types=1);

namespace Modules\FeatureFlags;

use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;
use App\Support\Modules\ModuleServiceProvider;
use Modules\FeatureFlags\Services\FeatureFlagService;

class FeatureFlagsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'feature-flags';
    }

    public function register(): void
    {
        parent::register();

        # The core binds a no-op implementation with bindIf(); this real one wins in either provider order.
        $this->app->singleton(FeatureFlagServiceInterface::class, FeatureFlagService::class);
    }
}
