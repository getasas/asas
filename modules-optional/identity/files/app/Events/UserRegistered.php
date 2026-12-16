<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new account was created. Other layers react to it (notifications sends the welcome scenario)
 * without identity knowing them. Listeners in app/Listeners are discovered by Laravel.
 */
final class UserRegistered
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly ?Authenticatable $actor = null,
    ) {}
}
