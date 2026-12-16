<?php

namespace App\Observers;

use App\Events\UserRegistered;
use App\Models\User;
use App\Support\Auth\TokenVersion;

class UserObserver
{
    /** A new password, a block or ban, or a new email or phone ends every token issued before. */
    public function saving(User $user): void
    {
        TokenVersion::bumpIfNeeded($user);
    }

    public function created(User $user): void
    {
        # Layers that react to a new account listen for the event (notifications: welcome scenario).
        UserRegistered::dispatch($user, auth('api')->user() ?? auth()->user());
    }
}
