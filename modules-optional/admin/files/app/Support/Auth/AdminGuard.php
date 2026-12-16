<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The admin screens' two rules on top of rbac.auto: nobody acts on their own account or role, and nobody
 * acts on or grants anything above what they hold. A super admin holds everything; anyone else holds the
 * permissions of their role plus their direct ones. Every refusal is a 403.
 *
 * Used by the users, supervisors and roles services. A project's own screens that change accounts, roles
 * or permissions call it the same way.
 */
final class AdminGuard
{
    /**
     * Toggle, edit or delete another account: never your own, never a super admin unless you are one,
     * never an account holding permissions you do not.
     *
     * @throws AuthorizationException
     */
    public static function ensureCanActOn(User $target): void
    {
        $actor = self::actor();

        if ((string) $target->getKey() === (string) $actor->getKey()) {
            self::deny(__('You cannot change your own account from the admin screens.'));
        }

        if (self::isSuperAdmin($actor)) {
            return;
        }

        if (self::isSuperAdmin($target) || ! self::holdsAll($actor, self::permissionIdsOf($target))) {
            self::deny(__('You cannot change an account above your own.'));
        }
    }

    /**
     * Edit or delete a role: never the role you hold, and (unless super admin) never a role above yours.
     *
     * @throws AuthorizationException
     */
    public static function ensureCanEditRole(Role $role): void
    {
        $actor = self::actor();

        if ($actor->role_id !== null && (string) $actor->role_id === (string) $role->getKey()) {
            self::deny(__('You cannot change your own role.'));
        }

        if (! self::isSuperAdmin($actor) && ! self::holdsAll($actor, self::rolePermissionIds($role))) {
            self::deny(__('You cannot change a role above your own.'));
        }
    }

    /**
     * Put permissions on a role: only permissions you hold yourself.
     *
     * @param  array<int, int|string>  $permissionIds
     *
     * @throws AuthorizationException
     */
    public static function ensureCanGrant(array $permissionIds): void
    {
        $actor = self::actor();

        if (! self::isSuperAdmin($actor) && ! self::holdsAll($actor, $permissionIds)) {
            self::deny(__('You cannot grant a permission you do not hold.'));
        }
    }

    /**
     * Give an account a role: only a role whose permissions you hold yourself.
     *
     * @throws AuthorizationException
     */
    public static function ensureCanAssignRole(int|string|null $roleId): void
    {
        $actor = self::actor();

        if ($roleId === null || self::isSuperAdmin($actor)) {
            return;
        }

        $role = Role::query()->find($roleId);

        if ($role === null || ! self::holdsAll($actor, self::rolePermissionIds($role))) {
            self::deny(__('You cannot assign a role above your own.'));
        }
    }

    public static function isSuperAdmin(User $user): bool
    {
        return $user->user_type === config('rbac.super_admin');
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    private static function actor(): User
    {
        $actor = auth('api')->user();

        if (! $actor instanceof User) {
            self::deny(__('You are not authorized to make this action'));
        }

        return $actor;
    }

    /**
     * @param  array<int, int|string>  $permissionIds
     */
    private static function holdsAll(User $actor, array $permissionIds): bool
    {
        if (self::isSuperAdmin($actor)) {
            return true;
        }

        $held = array_map('strval', self::permissionIdsOf($actor));

        return array_diff(array_map('strval', $permissionIds), $held) === [];
    }

    /**
     * @return array<int, int|string> permissions of the user's role plus the user's direct ones
     */
    private static function permissionIdsOf(User $user): array
    {
        $direct = $user->permissions()->pluck('permissions.id')->all();
        $role   = $user->role_id ? Role::query()->find($user->role_id) : null;

        return array_values(array_unique([...$direct, ...($role ? self::rolePermissionIds($role) : [])]));
    }

    /**
     * @return array<int, int|string>
     */
    private static function rolePermissionIds(Role $role): array
    {
        return $role->permissions()->pluck('permissions.id')->all();
    }

    /**
     * @throws AuthorizationException
     */
    private static function deny(string $message): never
    {
        throw new AuthorizationException($message);
    }
}
