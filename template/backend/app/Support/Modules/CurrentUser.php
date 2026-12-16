<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who is calling, for shell code that only records it (uploads, search history).
 * The identity layer says how to find the caller in its provider register; without identity there is
 * no caller and both methods return null.
 *
 *   CurrentUser::resolveUsing(fn () => auth('api')->user());
 */
final class CurrentUser
{
    private static ?Closure $resolver = null;

    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    public static function get(): ?Authenticatable
    {
        return self::$resolver ? (self::$resolver)() : null;
    }

    public static function id(): int|string|null
    {
        return self::get()?->getAuthIdentifier();
    }
}
