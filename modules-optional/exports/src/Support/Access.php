<?php

declare(strict_types=1);

namespace Modules\Exports\Support;

use App\Models\User;
use App\Support\Auth\PermissionSync;
use Modules\Exports\Contracts\ExportList;

/**
 * The rule of `rbac.auto`, asked outside a request too: a queued job and a signed download have no logged-in admin,
 * yet an admin who lost the permission or the account must get nothing.
 */
final class Access
{
    public const EXPORT = 'admin.exports.store';

    public static function holds(User $user, string $permission): bool
    {
        if (! $user->is_active || $user->is_ban || $user->trashed()) {
            return false;
        }

        if (! in_array($user->user_type, (array) config('rbac.admin_types', []), true)) {
            return false;
        }

        if ($user->user_type === config('rbac.super_admin') || PermissionSync::isExempt($permission)) {
            return true;
        }

        if ($user->permissions()->where('permissions.route_name', $permission)->exists()) {
            return true;
        }

        return (bool) $user->role_id
            && (bool) $user->role()->first()?->permissions()->where('permissions.route_name', $permission)->exists();
    }

    /** May this admin export, and see this list? Both are needed. */
    public static function mayExport(User $user, ExportList $list): bool
    {
        return self::holds($user, self::EXPORT) && self::holds($user, $list->permission());
    }
}
