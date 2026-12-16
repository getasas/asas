<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Core\Service\BaseCRUDService;
use App\Core\Traits\SyncsTranslations;
use App\Models\Role;
use App\Support\Auth\AdminGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Role CRUD service with permission synchronization.
 *
 * Invalidates the RBAC permission cache on every mutation.
 *
 * @package App\Services\Admin
 */
class RoleService extends BaseCRUDService
{
    use SyncsTranslations;

    public function __construct()
    {
        parent::__construct(new Role);
    }

    # ── Hooks ─────────────────────────────────────────────────────────────────

    /**
     * Refuse escalation (the actor's own role, a role above it, permissions it does not hold), then strip
     * media and permissions (synced after save).
     */
    public function beforeSave(Request $request, Model $model): mixed
    {
        if ($model->exists) {
            AdminGuard::ensureCanEditRole($model);
        }

        if ($request->has('permissions')) {
            AdminGuard::ensureCanGrant((array) $request->input('permissions', []));
        }

        return $request->safe()->except(['media', 'permissions']);
    }

    /**
     * Never delete your own role or one above yours.
     */
    public function beforeDestroy(Model $model): void
    {
        AdminGuard::ensureCanEditRole($model);
    }

    /**
     * Sync permission pivot after role is saved.
     */
    public function syncRelations(Request $request, Model $model): void
    {
        if ($request->has('permissions')) {
            $model->permissions()->sync($request->input('permissions', []));
        }
    }

    /**
     * Detach permissions before deleting the role.
     */
    public function deleteRelations(Model $model): void
    {
        $model->permissions()->detach();
    }
}
