<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Registry of relations that an optional module adds to a core model (other than User, see UserRelations).
 *
 *   ModelRelations::add(Address::class, 'country', fn (Address $a) => $a->belongsTo(Country::class));
 *
 * Core code that needs such a relation asks ModelRelations::has(Address::class, 'country') first, or
 * filters an eager-load list with ModelRelations::existing(), so a project without the module keeps working.
 */
final class ModelRelations
{
    /** @var array<class-string<Model>, array<string, Closure>> */
    private static array $relations = [];

    /**
     * @param  class-string<Model>  $model
     */
    public static function add(string $model, string $name, Closure $relation): void
    {
        self::$relations[$model][$name] = $relation;
        $model::resolveRelationUsing($name, $relation);
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function has(string $model, string $name): bool
    {
        return isset(self::$relations[$model][$name]);
    }

    /**
     * Keeps the entries that are not module relations, plus module relations that are registered.
     * An entry may be a dotted path ('country.translations'); its first segment is checked.
     *
     * @param  class-string<Model>  $model
     * @param  array<int, string>  $paths
     * @param  array<int, string>  $optional  relation names that only exist when a module registers them
     * @return array<int, string>
     */
    public static function existing(string $model, array $paths, array $optional): array
    {
        return array_values(array_filter($paths, function (string $path) use ($model, $optional): bool {
            $first = explode('.', $path)[0];

            return ! in_array($first, $optional, true) || self::has($model, $first);
        }));
    }
}
