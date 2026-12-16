<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Address;
use App\Models\User;
use App\Support\Modules\AccountEraser;
use App\Support\Modules\UserRelations;
use Illuminate\Support\ServiceProvider;

/**
 * Wiring of the addresses layer. Registered by folder (bootstrap/providers.php), so it arrives
 * and leaves with the layer.
 */
class AddressesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        UserRelations::add('addresses', fn (User $user) => $user->hasMany(Address::class, 'user_id'));

        AccountEraser::add('addresses', fn (User $user) => $user->addresses()->delete());
    }
}
