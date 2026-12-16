<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Closure;

/**
 * Registry of User relations contributed by modules.
 *
 * A module registers its relation in its provider boot:
 *
 *   UserRelations::add('devices', fn (User $user) => $user->hasMany(Device::class));
 *
 * The User model then answers $user->devices() and $user->devices as if declared on the class.
 * Core code that needs a module relation checks UserRelations::has('devices') first, so a project
 * without that module keeps working.
 */
final class UserRelations
{
    /** @var array<string, Closure> */
    private static array $relations = [];

    public static function add(string $name, Closure $relation): void
    {
        self::$relations[$name] = $relation;
        $model = config('auth.providers.users.model');
        $model::resolveRelationUsing($name, $relation);
    }

    public static function has(string $name): bool
    {
        return isset(self::$relations[$name]);
    }

    /**
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_keys(self::$relations);
    }
}
