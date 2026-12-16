<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\RbacAutoCheck;
use App\Support\Modules\RouteGroups;
use App\Support\Modules\Seeders;
use Database\Seeders\PermissionSeeder;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

/**
 * Wiring of the admin layer. Registered by folder (bootstrap/providers.php), so it arrives
 * and leaves with the layer.
 */
class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        # Defined in register so every provider's boot (module route loaders included) sees it.
        RouteGroups::define('admin', ['auth:api', 'active', 'rbac.auto']);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('rbac.auto', RbacAutoCheck::class);

        Seeders::add(PermissionSeeder::class, 10);
    }
}
