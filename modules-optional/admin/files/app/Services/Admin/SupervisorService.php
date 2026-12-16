<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Core\Service\BaseCRUDService;
use App\Enums\UserType;
use App\Models\User;
use App\Support\Auth\AdminGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Supervisor (admin user) CRUD service.
 *
 * Manages supervisor accounts — scoped to admin user types only.
 * Handles password hashing and role assignment.
 */
class SupervisorService extends BaseCRUDService
{
    public function __construct()
    {
        parent::__construct(new User);
    }

    # ── Query Scope ───────────────────────────────────────────────────────────

    /**
     * Scope queries to supervisors only.
     */
    protected function scopedQuery(): Builder
    {
        return $this->model->newQuery()->where('user_type', UserType::SUPERVISOR->value);
    }

    # ── Hooks ─────────────────────────────────────────────────────────────────

    /**
     * Refuse escalation (own account, an account or a role above the actor), then hash the password and
     * set user_type before save.
     */
    public function beforeSave(Request $request, Model $model): mixed
    {
        if ($model->exists) {
            AdminGuard::ensureCanActOn($model);
        }

        if ($request->filled('role_id')) {
            AdminGuard::ensureCanAssignRole($request->input('role_id'));
        }

        $data = $request->safe()->except(['role_id', 'permissions']);

        # Always force supervisor type
        $data['user_type'] = UserType::SUPERVISOR->value;

        # Hash password if provided
        if (! empty($data['password'])) {
            $data['password'] = bcrypt($data['password']);
        } else {
            unset($data['password']);
        }

        return $data;
    }

    /**
     * Never delete your own account or one above yours.
     */
    public function beforeDestroy(Model $model): void
    {
        AdminGuard::ensureCanActOn($model);
    }

    /**
     * Sync role assignment after save.
     */
    public function syncRelations(Request $request, Model $model): void
    {
        if ($request->has('role_id')) {
            $model->update(['role_id' => $request->input('role_id')]);
        }
    }
}
