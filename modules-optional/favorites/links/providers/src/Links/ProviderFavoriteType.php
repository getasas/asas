<?php

declare(strict_types=1);

namespace Modules\Favorites\Links;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Favorites\Contracts\FavoriteType;
use Modules\Providers\Models\Provider;

/** Providers as favorites: only active ones, with the name and logo (nothing about the owner or the business papers). */
final class ProviderFavoriteType implements FavoriteType
{
    public function alias(): string
    {
        return 'provider';
    }

    public function visible(User $user): Builder
    {
        return Provider::query()->where('status', Provider::ACTIVE);
    }

    public function present(Collection $items): array
    {
        return $items->mapWithKeys(fn (Provider $provider) => [$provider->id => [
            'id'      => $provider->id,
            'name_ar' => $provider->name_ar,
            'name_en' => $provider->name_en,
            'logo'    => $provider->logo,
        ]])->all();
    }
}
