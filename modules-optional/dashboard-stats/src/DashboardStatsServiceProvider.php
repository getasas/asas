<?php

declare(strict_types=1);

namespace Modules\DashboardStats;

use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\RouteGroups;
use Illuminate\Support\Facades\Route;
use Modules\DashboardStats\Links\BookingsLink;
use Modules\DashboardStats\Links\IdentityLink;
use Modules\DashboardStats\Links\LedgerLink;
use Modules\DashboardStats\Links\ProvidersLink;
use Modules\Providers\Models\Provider;

/**
 * Collects the metrics installed modules contribute and serves them. The source modules do not know this module
 * exists: each source has a link folder in this module (links/<module>/), copied in only when both are installed.
 */
class DashboardStatsServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'dashboard-stats';
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(MetricRegistry::class);
    }

    public function boot(): void
    {
        parent::boot();

        $registry = $this->app->make(MetricRegistry::class);

        // Each link class exists only when the kit copied it in (both modules installed).
        foreach ([IdentityLink::class, ProvidersLink::class, BookingsLink::class, LedgerLink::class] as $link) {
            if (class_exists($link)) {
                $link::register($registry);
            }
        }

        // Staff may see counts, never money: `work.*` already gives `work.stats`; `earnings.view` is owner and manager.
        $this->loadProviderRoutes();
    }

    /** /api/v1/provider/{provider}/stats: only when providers is installed. */
    private function loadProviderRoutes(): void
    {
        $auth = RouteGroups::middleware('client');

        if ($auth === null || $this->app->routesAreCached() || ! class_exists(Provider::class)) {
            return;
        }

        Route::prefix('api/v1/provider/{provider}')
            ->middleware(array_merge(['api', 'set_locale', 'cors'], $auth))
            ->whereNumber('provider')
            ->group($this->modulePath().'/routes/provider.php');
    }
}
