<?php

declare(strict_types=1);

namespace Modules\Sliders\Support;

use App\Support\Modules\RouteGroups;

/** Who asks the public listing. It has no auth, so "a signed-in client" means a valid client token was sent. */
final class Viewer
{
    /** Without the identity module nobody can sign in. */
    public static function canSignIn(): bool
    {
        return RouteGroups::middleware('client') !== null;
    }

    public static function isClient(): bool
    {
        if (! self::canSignIn()) {
            return false;
        }

        $user = auth('api')->user();

        return $user !== null && $user->user_type === 'client' && (bool) $user->is_active;
    }
}
