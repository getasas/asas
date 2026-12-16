<?php

declare(strict_types=1);

namespace Modules\Favorites\Testing;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Favorites\Contracts\FavoriteType;

/** A type for tests, needing no other module: the items are users and only active ones are visible. */
final class TestFavoriteType implements FavoriteType
{
    public function __construct(private readonly string $name = 'test_item') {}

    public function alias(): string
    {
        return $this->name;
    }

    public function visible(User $user): Builder
    {
        // The ordering and the orWhere are on purpose: the registry and the list query have to cope with both.
        return User::query()->where('is_active', true)->where(fn (Builder $q) => $q->where('user_type', 'client')->orWhere('user_type', 'none'))->latest();
    }

    public function present(Collection $items): array
    {
        return $items->mapWithKeys(fn (User $item) => [$item->id => ['id' => $item->id, 'name' => $item->full_name]])->all();
    }
}
