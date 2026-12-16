<?php

declare(strict_types=1);

namespace Modules\Reports\Testing;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Reports\Contracts\ReportTarget;

/** A target for tests with only the five answers: it cannot hide and shows no content. */
final class TestPlainTarget implements ReportTarget
{
    public function alias(): string
    {
        return 'plain_item';
    }

    public function find(int $id): ?Model
    {
        return ReportTestItem::query()->find($id);
    }

    public function visible(User $user): Builder
    {
        return ReportTestItem::query();
    }

    public function label(Model $model): string
    {
        return 'Plain #'.$model->getKey();
    }

    public function ownerId(Model $model): ?int
    {
        return null;
    }
}
