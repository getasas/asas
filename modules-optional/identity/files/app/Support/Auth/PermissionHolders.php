<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Enums\UserType;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The staff who hold a permission, for admin inboxes ("approvals waiting", "payouts to check").
 *
 * A permission is named by its `route_name`, the string `rbac.auto` checks (for example
 * `admin.approvals.index`). A holder has it through an active role or directly. Only active,
 * not banned, not deleted accounts are returned.
 *
 * Super admins pass every check but hold no rows, so they are left out unless asked for: an inbox
 * sent to every super admin would reach all of them for every inbox. A project option decides.
 */
class PermissionHolders
{
    /**
     * @return Collection<int, User>
     *
     * @throws InvalidArgumentException when no permission has that name (a typo fails loudly)
     */
    public static function for(string $permission, bool $includeSuperAdmins = false): Collection
    {
        $found = Permission::query()->where('route_name', $permission)->first();

        if ($found === null) {
            throw new InvalidArgumentException("Unknown permission `{$permission}`: run permissions:sync, or check the route name.");
        }

        $id = $found->getKey();

        return User::query()
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->where('is_ban', false)->orWhereNull('is_ban'))
            ->where(function (Builder $who) use ($id, $includeSuperAdmins): void {
                $who->whereHas('permissions', fn (Builder $q) => $q->where('permissions.id', $id))
                    ->orWhereHas('role', fn (Builder $role) => $role->where('is_active', true)
                        ->whereHas('permissions', fn (Builder $q) => $q->where('permissions.id', $id)));

                if ($includeSuperAdmins) {
                    $who->orWhere('user_type', UserType::SUPER_ADMIN->value);
                }
            })
            ->get();
    }
}
