<?php

declare(strict_types=1);

namespace Modules\Providers\Support;

use Illuminate\Support\Str;

/** The ability map (config providers.abilities): what a member's role may do. */
final class Abilities
{
    /** `self.*` abilities (leaving) belong to every member, whatever the role or the provider's status. */
    public static function isSelf(string $ability): bool
    {
        return str_starts_with($ability, 'self.');
    }

    public static function allows(string $role, string $ability): bool
    {
        if (self::isSelf($ability)) {
            return true;
        }

        foreach ((array) config("providers.abilities.{$role}", []) as $pattern) {
            if ($pattern === '*' || Str::is($pattern, $ability)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the provider's status lets the ability through (active: all; otherwise only the listed ones). */
    public static function allowedInStatus(string $status, string $ability): bool
    {
        return $status === 'active' || self::isSelf($ability) || in_array($ability, (array) config("providers.inactive_abilities.{$status}", []), true);
    }
}
