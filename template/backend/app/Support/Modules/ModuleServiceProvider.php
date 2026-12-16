<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base provider for kit modules.
 *
 * A module provider extends this class and returns its folder and name. The rest is convention:
 *
 *   <module>/config/<name>.php          merged under the key <name>
 *   <module>/database/migrations        loaded
 *   <module>/routes/guest.php           /api/v1/client/...  (no auth, same as routes/api/v1/guest/*.php)
 *   <module>/routes/client.php          /api/v1/client/...  (RouteGroups 'client', from identity: auth:api + active)
 *   <module>/routes/admin.php           /api/v1/admin/...   (RouteGroups 'admin', from admin: auth:api + active + rbac.auto)
 *                                       (not loaded when no layer defines the group)
 *   <module>/lang                       translations under the namespace <name>
 *   <module>/lang/ar.json               Arabic for the module's __('English sentence') messages
 *
 * Route files hold plain Route:: calls; the prefix and middleware groups are applied here, so URLs,
 * route names and the permissions derived from them match the core route files.
 * A provider that overrides register() or boot() must call the parent.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /**
     * Absolute path of the module root (the folder that holds src/, config/, routes/).
     */
    abstract protected function modulePath(): string;

    /**
     * Module name, lowercase with dashes (also the config key and translation namespace).
     */
    abstract protected function moduleName(): string;

    /**
     * Artisan command classes, registered when running in the console.
     *
     * @return array<int, class-string>
     */
    protected function moduleCommands(): array
    {
        return [];
    }

    public function register(): void
    {
        $config = $this->modulePath().'/config/'.$this->moduleName().'.php';

        if (is_file($config)) {
            $this->mergeConfigFrom($config, $this->moduleName());
        }
    }

    public function boot(): void
    {
        $path = $this->modulePath();

        if (is_dir($path.'/database/migrations')) {
            $this->loadMigrationsFrom($path.'/database/migrations');
        }

        if (is_dir($path.'/lang')) {
            $this->loadTranslationsFrom($path.'/lang', $this->moduleName());
            $this->loadJsonTranslationsFrom($path.'/lang');
        }

        $this->loadModuleRoutes($path);

        if ($this->moduleCommands() !== [] && $this->app->runningInConsole()) {
            $this->commands($this->moduleCommands());
        }
    }

    private function loadModuleRoutes(string $path): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        # Logged-in groups come from the layers that own them; a file whose group nobody defines is not loaded.
        $groups = [
            'guest'  => ['client', []],
            'client' => ['client', RouteGroups::middleware('client')],
            'admin'  => ['admin', RouteGroups::middleware('admin')],
        ];

        foreach ($groups as $file => [$prefix, $middleware]) {
            $routes = "{$path}/routes/{$file}.php";

            if (! is_file($routes) || $middleware === null) {
                continue;
            }

            Route::prefix('api/v1')
                ->middleware(['api', 'set_locale', 'cors'])
                ->group(function () use ($prefix, $middleware, $routes): void {
                    Route::prefix($prefix)->middleware($middleware)->group($routes);
                });
        }
    }
}
