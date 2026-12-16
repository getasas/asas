<?php

declare(strict_types=1);

namespace Modules\Favorites\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One kind of item that can be saved (a provider, a product). Register it in a provider's boot() with
 * FavoriteTypes::register(); the favorites module knows nothing else about the item.
 */
interface FavoriteType
{
    /** The short name in the URL and the table: the item's morph alias ('provider'), lowercase, up to 40 characters. */
    public function alias(): string;

    /**
     * The items this user may see, as a query of one model with an integer key. It decides what can be added and what
     * the list shows. No limit() or offset(); eager loads are used when the list loads the items.
     */
    public function visible(User $user): Builder;

    /**
     * The public shape of the items on one page of the list, keyed by item id. An id left out is left out of the list.
     * Only return fields any client user may read.
     *
     * @param  Collection<int, Model>  $items
     * @return array<int, mixed>
     */
    public function present(Collection $items): array;
}
