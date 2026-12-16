<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Core\Service\BaseCRUDService;
use App\Models\User;
use App\Support\Auth\AdminGuard;
use App\Support\Auth\UserTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Accounts of the extra user types (identity.user-types): one set of routes per type,
 * `admin.<type>-accounts.*`, each seeing and writing only accounts of its own type.
 */
class UserTypeAccountService extends BaseCRUDService
{
    public function __construct()
    {
        parent::__construct(new User);
    }

    /** The type of the current route, admin.<type>-accounts.<action>; 404 when the project has no such type. */
    public static function type(): string
    {
        $type = preg_match('/^admin\.([a-z-]+)-accounts\./', (string) request()->route()?->getName(), $match) === 1 ? $match[1] : '';

        abort_if(UserTypes::createdBy($type) === null, 404);

        return $type;
    }

    protected function scopedQuery(): Builder
    {
        return $this->model->newQuery()->where('user_type', self::type());
    }

    /** Refuse escalation (own account, an account or a role above the actor) and set the type from the route. */
    public function beforeSave(Request $request, Model $model): mixed
    {
        if ($model->exists) {
            AdminGuard::ensureCanActOn($model);
        }

        if ($request->filled('role_id')) {
            AdminGuard::ensureCanAssignRole($request->input('role_id'));
        }

        $data              = $request->safe()->except(['role_id']);
        $data['user_type'] = self::type();

        # The table's default is inactive: an account an admin creates is meant to be used.
        if (! $model->exists) {
            $data['is_active'] ??= true;
        }

        # The model's `hashed` cast hashes it; an empty one keeps the old password.
        if (empty($data['password'])) {
            unset($data['password']);
        }

        return $data;
    }

    public function beforeDestroy(Model $model): void
    {
        AdminGuard::ensureCanActOn($model);
    }

    public function syncRelations(Request $request, Model $model): void
    {
        if ($request->filled('role_id')) {
            $model->update(['role_id' => $request->input('role_id')]);
        }
    }
}
