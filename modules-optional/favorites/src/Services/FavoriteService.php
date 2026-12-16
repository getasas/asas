<?php

declare(strict_types=1);

namespace Modules\Favorites\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Favorites\Exceptions\FavoriteException;
use Modules\Favorites\Models\Favorite;
use Modules\Favorites\Support\FavoriteTypes;

class FavoriteService
{
    /** Saving twice is fine. Only an item the user may see can be saved. */
    public function add(User $user, string $alias, int $id): void
    {
        $type = FavoriteTypes::get($alias);

        if ($type === null || ! (clone $type->visible($user))->whereKey($id)->exists()) {
            throw FavoriteException::itemNotFound();
        }

        Favorite::query()->createOrFirst(['user_id' => $user->id, 'favoritable_type' => $alias, 'favoritable_id' => $id]);
    }

    /** Always succeeds: also for an item that is hidden or gone, or a type that is no longer registered. */
    public function remove(User $user, string $alias, int $id): void
    {
        $this->own($user)->where('favoritable_type', $alias)->where('favoritable_id', $id)->delete();
    }

    /**
     * Which of these ids the user saved, hidden items included.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function savedAmong(User $user, string $alias, array $ids): array
    {
        return $this->own($user)->where('favoritable_type', $alias)->whereIn('favoritable_id', $ids)
            ->orderBy('favoritable_id')->pluck('favoritable_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The user's saved items, newest first. Hidden and deleted items are filtered in the query itself, so the totals
     * match what the pages hold.
     */
    public function page(User $user, ?string $alias, int $perPage): LengthAwarePaginator
    {
        $types = $alias === null ? FavoriteTypes::all() : array_filter([$alias => FavoriteTypes::get($alias)]);
        $query = $this->own($user);

        if ($types === []) {
            // An empty OR group would be dropped and return rows of types that are no longer installed.
            $query->whereRaw('1 = 0');
        } else {
            $query->where(function (Builder $any) use ($types, $user): void {
                foreach ($types as $name => $type) {
                    $any->orWhere(function (Builder $one) use ($name, $type, $user): void {
                        $one->where('favoritable_type', $name)->whereIn('favoritable_id', FavoriteTypes::visibleKeys($type, $user));
                    });
                }
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * The rows of one page as the client reads them, each item in its type's own shape.
     *
     * @param  Collection<int, Favorite>  $rows
     * @return list<array{type: string, id: int, favorited_at: ?string, item: mixed}>
     */
    public function present(User $user, Collection $rows): array
    {
        $items = [];

        foreach ($rows->groupBy('favoritable_type') as $alias => $group) {
            $type          = FavoriteTypes::get((string) $alias);
            $models        = $type->visible($user)->whereKey($group->pluck('favoritable_id')->all())->get();
            $items[$alias] = $type->present($models);
        }

        return $rows
            ->filter(fn (Favorite $row) => isset($items[$row->favoritable_type][$row->favoritable_id]))
            ->map(fn (Favorite $row) => [
                'type'         => $row->favoritable_type,
                'id'           => $row->favoritable_id,
                'favorited_at' => $row->created_at?->toIso8601String(),
                'item'         => $items[$row->favoritable_type][$row->favoritable_id],
            ])
            ->values()->all();
    }

    /** Account deletion: what a user saved is personal and goes with the account. */
    public function eraseUser(User $user): void
    {
        $this->own($user)->delete();
    }

    private function own(User $user): Builder
    {
        return Favorite::query()->where('user_id', $user->id);
    }
}
