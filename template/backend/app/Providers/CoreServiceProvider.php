<?php

declare(strict_types=1);

namespace App\Providers;

use App\Console\Commands\MakeCrudCommand;
use App\Contracts\Audit\AuditServiceInterface;
use App\Contracts\Cache\SmartCacheInterface;
use App\Contracts\FeatureFlags\FeatureFlagServiceInterface;
use App\Contracts\Settings\AppConfigReaderInterface;
use App\Infrastructure\Audit\NullAuditService;
use App\Infrastructure\Cache\SmartResponseCache;
use App\Infrastructure\FeatureFlags\NullFeatureFlagService;
use App\Infrastructure\Settings\NullAppConfigReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

/**
 * Core service provider binding all architecture contracts to implementations.
 *
 * This is the single place where the base project wires its infrastructure.
 * Derived projects can override bindings by registering their own provider
 * AFTER this one — no modification to this file needed.
 *
 * @package App\Providers
 */
class CoreServiceProvider extends ServiceProvider
{
    # ── Register ──────────────────────────────────────────────────────────────

    /**
     * Register contract bindings into the service container.
     */
    public function register(): void
    {
        # ── One list of languages: config/app.php 'locales' ───────────────────
        config(['translatable.locales' => config('app.locales', ['ar', 'en'])]);

        # ── Singletons (stateful, one instance per request) ───────────────────
        $this->app->singleton(SmartCacheInterface::class, SmartResponseCache::class);
        # No-op by default (every flag off); the optional feature-flags module binds the database-backed service.
        $this->app->bindIf(FeatureFlagServiceInterface::class, NullFeatureFlagService::class, true);

        # ── Transient bindings (stateless, new instance each resolution) ──────
        # No-op by default; the optional audit module binds the database-backed service.
        $this->app->bindIf(AuditServiceInterface::class, NullAuditService::class);
        # Empty by default; the optional settings module binds the database-backed reader.
        $this->app->bindIf(AppConfigReaderInterface::class, NullAppConfigReader::class);
    }

    # ── Boot ──────────────────────────────────────────────────────────────────

    /**
     * Bootstrap application services and configure framework behavior.
     */
    public function boot(): void
    {
        # ── N+1 Detection (dev/staging only) ──────────────────────────────────
        Model::preventLazyLoading(! app()->isProduction());

        # ── Messages of copy-in modules ───────────────────────────────────────
        # Each copy-in module brings lang/modules/<name>/ar.json (the English sentence is the key).
        # The shell's own lang/ar.json is loaded by the framework; a package module loads its own.
        foreach (glob(lang_path('modules/*'), GLOB_ONLYDIR) ?: [] as $path) {
            $this->loadJsonTranslationsFrom($path);
        }

        # ── Builder macros ────────────────────────────────────────────────────
        Builder::macro('filterByDate', function (?string $startDate, ?string $endDate, string $column = 'created_at') {
            if ($startDate) {
                $this->whereDate($column, '>=', $startDate);
            }
            if ($endDate) {
                $this->whereDate($column, '<=', $endDate);
            }

            return $this;
        });

        # ── Register commands ─────────────────────────────────────────────────
        if ($this->app->runningInConsole()) {
            $this->commands([
                MakeCrudCommand::class,
            ]);
        }
    }
}
