<?php

declare(strict_types=1);

namespace Modules\Reports\Targets;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Reports\Contracts\PresentsReportedContent;
use Modules\Reports\Contracts\ReportTarget;

/**
 * Another user as a target (alias `user`, registered by identity). Any active, non-staff account but your own can be
 * reported. A user is reported as a person: nothing can be hidden, the admin decides and acts through the admin module.
 */
final class UserReportTarget implements PresentsReportedContent, ReportTarget
{
    public function alias(): string
    {
        return 'user';
    }

    public function find(int $id): ?Model
    {
        return User::withTrashed()->find($id);
    }

    public function visible(User $user): Builder
    {
        return User::query()->where('is_active', true)->whereKeyNot($user->getKey())->whereNotIn('user_type', User::adminTypes());
    }

    public function label(Model $model): string
    {
        return __('User #:id', ['id' => $model->getKey()]);
    }

    public function ownerId(Model $model): ?int
    {
        return (int) $model->getKey();
    }

    public function content(Model $model): array
    {
        /** @var User $model */
        return ['name' => $model->full_name];
    }
}
