<?php

declare(strict_types=1);

namespace App\Support\Modules;

/**
 * The middleware of the logged-in route groups, defined by the layers that own them, so shell and module
 * route loaders never name a guard. A layer defines its group in its provider register (before any boot):
 *
 *   RouteGroups::define('client', ['auth:api', 'active']);              # identity
 *   RouteGroups::define('admin', ['auth:api', 'active', 'rbac.auto']);  # admin
 *
 * Fails closed: a route file for a group that is not defined is not loaded at all, so a project without
 * identity has no logged-in routes rather than unprotected ones.
 */
final class RouteGroups
{
    /** @var array<string, array<int, string>> */
    private static array $groups = [];

    /**
     * @param  array<int, string>  $middleware
     */
    public static function define(string $group, array $middleware): void
    {
        self::$groups[$group] = $middleware;
    }

    /**
     * @return array<int, string>|null null when no layer defines the group
     */
    public static function middleware(string $group): ?array
    {
        return self::$groups[$group] ?? null;
    }
}
