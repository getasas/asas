# favorites 0.1.0

A logged-in user saves or follows things (a provider, a product) and finds them in one list. Depends on `identity` only. The module knows nothing about the things: each **type** is registered with its own visibility rule and public shape.

## API (login, under `/api/v1/client`)

| Request | Answer |
|---|---|
| `PUT favorites/{type}/{id}` | `{type, id, is_favorite: true}`. Again is fine. 404 (`FAVORITE_ITEM_NOT_FOUND`) for an unknown type or an item the user may not see. 60 a minute |
| `DELETE favorites/{type}/{id}` | `{type, id, is_favorite: false}`. Always succeeds, also for a hidden or deleted item |
| `GET favorites?type=&per_page=&page=` | `items: [{type, id, favorited_at, item}]`, newest first; `meta: {page, per_page, total, last_page, types}` |
| `GET favorites/check?type=&ids=1,2,3` | `{ids: [...]}`: which of these the user saved (up to 100). `ids[]=` works too |

`meta.types` is what this project can save. The list leaves out hidden and deleted items (the totals match). `check` does not: it says what was saved. Ids are integers. As with any page-numbered list, removing an item while paging moves the later ones up by one.

## Types

`providers` is a link (`links/providers/`, copied in when both modules are installed): type `provider`, only **active** providers, shown as `id`, `name_ar`, `name_en`, `logo`. The kit has no public provider page: the screen a saved provider opens is the project's to build.

A project adds its own model: a class that implements `Modules\Favorites\Contracts\FavoriteType`, registered in `AppServiceProvider::boot()`.

```php
final class ProductFavoriteType implements FavoriteType
{
    public function alias(): string { return 'product'; }   // the model's morph alias

    public function visible(User $user): Builder            // who may see it
    {
        return Product::query()->where('is_published', true);
    }

    public function present(Collection $items): array       // keyed by id, public fields only
    {
        return $items->mapWithKeys(fn (Product $p) => [$p->id => (new ProductResource($p))->resolve()])->all();
    }
}

FavoriteTypes::register(new ProductFavoriteType);
```

`visible()` queries one model with an integer key and uses no `limit()` or `offset()`. Another class cannot take a registered alias.

Another module shows a heart on its own lists by the app calling `check`: it needs no change.

## Account deletion

The user's favorites are deleted with the account. A deleted item leaves its rows behind; they are never shown.

## Limits (not built)

No notification to followers (a new offer, news), no follower counts (for the owner, the admin or the public), no most-saved report, no folders or notes, no guest list. The table is indexed by type and id, so a project can count when it needs to. Services and offers have no type yet: a project registers one as above.

## Tests

`php artisan test --filter=Favorites` (sqlite).
