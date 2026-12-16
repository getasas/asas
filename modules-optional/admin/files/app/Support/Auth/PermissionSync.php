<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\Permission;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;

/**
 * Single source of truth for permissions: every named route under the
 * `rbac.auto` middleware (minus the exempt list) is one permission whose
 * `route_name` is the route name. The seeder and `permissions:sync` call this,
 * so permissions can never drift from the routes.
 */
class PermissionSync
{
    /**
     * @return array<int, string> route names that require a permission
     */
    public static function routeNames(): array
    {
        $names = [];

        foreach (RouteFacade::getRoutes() as $route) {
            $name = $route->getName();

            if ($name && in_array('rbac.auto', $route->gatherMiddleware(), true) && ! self::isExempt($name)) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    public static function isExempt(string $routeName): bool
    {
        foreach (config('rbac.exempt', []) as $pattern) {
            if (Str::is($pattern, $routeName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Upsert one permission per route and remove permissions of routes that no longer exist.
     *
     * @return array{created:int, removed:int}
     */
    public function sync(): array
    {
        $names   = self::routeNames();
        $created = 0;

        foreach ($names as $routeName) {
            $parts    = explode('.', $routeName);
            $action   = end($parts);
            $resource = $parts[1] ?? $parts[0];

            $permission = Permission::query()->firstOrNew(['route_name' => $routeName]);
            $isNew      = ! $permission->exists;

            $permission->fill(['name' => "{$action}-{$resource}", 'resource' => $resource, 'action' => $action])->save();

            foreach (['en', 'ar'] as $locale) {
                $permission->translations()->updateOrCreate(['locale' => $locale], ['title' => $this->title($locale, $action, $resource)]);
            }

            $created += $isNew ? 1 : 0;
        }

        $removed = Permission::query()->whereNotIn('route_name', $names)->delete();

        return ['created' => $created, 'removed' => (int) $removed];
    }

    private function title(string $locale, string $action, string $resource): string
    {
        $resourceTitle = ucfirst(str_replace('-', ' ', $resource));

        if ($locale === 'en') {
            return ucfirst(str_replace('-', ' ', $action)).' '.$resourceTitle;
        }

        $verb = match ($action) {
            'index'   => 'عرض',
            'show'    => 'تفاصيل',
            'store'   => 'إضافة',
            'update'  => 'تعديل',
            'destroy' => 'حذف',
            default   => $action,
        };

        return "{$verb} {$resource}";
    }
}
