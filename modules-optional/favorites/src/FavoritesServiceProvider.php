<?php

declare(strict_types=1);

namespace Modules\Favorites;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\UserRelations;
use Modules\Favorites\Links\ProviderFavoriteType;
use Modules\Favorites\Models\Favorite;
use Modules\Favorites\Services\FavoriteService;
use Modules\Favorites\Support\FavoriteTypes;

class FavoritesServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'favorites';
    }

    public function boot(): void
    {
        parent::boot();

        UserRelations::add('favorites', fn (User $user) => $user->hasMany(Favorite::class));
        AccountEraser::add('favorites', fn (User $user) => $this->app->make(FavoriteService::class)->eraseUser($user));

        // The providers link ships its class into this module; it is there only when providers is installed.
        if (class_exists(ProviderFavoriteType::class)) {
            FavoriteTypes::register(new ProviderFavoriteType);
        }
    }
}
