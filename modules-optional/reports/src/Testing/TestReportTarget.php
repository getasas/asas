<?php

declare(strict_types=1);

namespace Modules\Reports\Testing;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Reports\Contracts\HidesContent;
use Modules\Reports\Contracts\PresentsReportedContent;
use Modules\Reports\Contracts\ReportTarget;
use RuntimeException;

/**
 * A target for tests, needing no other module: ReportTestItem rows, public ones not hidden are visible. It can hide
 * (sets `hidden_at`); `$failHide` makes the hide throw, to test that a failed hide records nothing.
 */
final class TestReportTarget implements HidesContent, PresentsReportedContent, ReportTarget
{
    /** @var list<string> */
    public static array $calls = [];

    public function __construct(private readonly string $name = 'test_item', private readonly bool $failHide = false) {}

    public function alias(): string
    {
        return $this->name;
    }

    public function find(int $id): ?Model
    {
        return ReportTestItem::query()->find($id);
    }

    public function visible(User $user): Builder
    {
        return ReportTestItem::query()->where('is_public', true)->whereNull('hidden_at');
    }

    public function label(Model $model): string
    {
        return 'Item #'.$model->getKey();
    }

    public function ownerId(Model $model): ?int
    {
        return (int) $model->author_id;
    }

    public function content(Model $model): array
    {
        return ['body' => $model->body];
    }

    public function hide(Model $model, ?User $by, ?string $reason): void
    {
        if ($this->failHide) {
            throw new RuntimeException('hide failed');
        }

        self::$calls[] = 'hide:'.$model->getKey().':'.($by?->getKey() ?? 'auto');
        $model->forceFill(['hidden_at' => now()])->save();
    }

    public function restore(Model $model): void
    {
        self::$calls[] = 'restore:'.$model->getKey();
        $model->forceFill(['hidden_at' => null])->save();
    }
}
