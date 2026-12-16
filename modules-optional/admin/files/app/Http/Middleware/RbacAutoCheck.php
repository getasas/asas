<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Auth\PermissionSync;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Permission check by route name, identical in every environment, deny by default.
 *
 * The required permission is the route name itself (e.g. `admin.categories.index`),
 * matched against `permissions.route_name` granted to the user's role or to the user.
 * Accounts whose user_type is not in `config('rbac.admin_types')` are refused first.
 * Super admins pass; routes in `config('rbac.exempt')` only need an admin account.
 * Unnamed routes under this middleware are refused.
 */
class RbacAutoCheck
{
    public function handle(Request $request, Closure $next): Response
    {
        $user      = $request->user();
        $routeName = $request->route()?->getName();

        if (! $user) {
            throw new HttpException(401, __('Unauthenticated'));
        }

        # Only admin account types reach admin routes, exempt ones included; an empty list refuses everyone.
        if (! in_array($user->user_type, (array) config('rbac.admin_types', []), true)) {
            throw new HttpException(403, __('Access denied. Admin account required.'));
        }

        if ($user->user_type === config('rbac.super_admin')) {
            return $next($request);
        }

        if ($routeName && PermissionSync::isExempt($routeName)) {
            return $next($request);
        }

        if ($routeName && $this->holds($user, $routeName)) {
            return $next($request);
        }

        throw new HttpException(
            statusCode: 403,
            message: __('You do not have permission: :permission', ['permission' => $routeName ?? 'unnamed route']),
            headers: ['X-Missing-Permission' => (string) $routeName],
        );
    }

    private function holds($user, string $routeName): bool
    {
        if ($user->permissions()->where('permissions.route_name', $routeName)->exists()) {
            return true;
        }

        return (bool) $user->role_id
            && (bool) $user->role()->first()?->permissions()->where('permissions.route_name', $routeName)->exists();
    }
}
