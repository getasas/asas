<?php

declare(strict_types=1);

namespace Modules\Favorites\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use LogicException;
use Modules\Favorites\Contracts\FavoriteType;

/** Registry of the types that can be saved (like UserRelations in core). A type registers in a provider's boot. */
final class FavoriteTypes
{
    /** @var array<string, FavoriteType> */
    private static array $types = [];

    /** Registering the same class again replaces it; another class under a taken alias is a mistake and throws. */
    public static function register(FavoriteType $type): void
    {
        $alias = $type->alias();

        if (preg_match('/^[a-z0-9_]{1,40}$/', $alias) !== 1) {
            throw new LogicException("Favorite type alias [{$alias}] must be lowercase letters, digits or _, up to 40.");
        }

        if (isset(self::$types[$alias]) && $type::class !== self::$types[$alias]::class) {
            throw new LogicException("Favorite type alias [{$alias}] is already registered by ".self::$types[$alias]::class.'.');
        }

        self::$types[$alias] = $type;
    }

    public static function forget(string $alias): void
    {
        unset(self::$types[$alias]);
    }

    public static function get(string $alias): ?FavoriteType
    {
        return self::$types[$alias] ?? null;
    }

    /** @return array<string, FavoriteType> */
    public static function all(): array
    {
        return self::$types;
    }

    /** @return list<string> */
    public static function aliases(): array
    {
        return array_keys(self::$types);
    }

    /** The type's visible items as a subquery of their keys only. */
    public static function visibleKeys(FavoriteType $type, User $user): Builder
    {
        $query = clone $type->visible($user);

        if ($query->getQuery()->limit !== null || $query->getQuery()->offset !== null) {
            throw new LogicException('FavoriteType::visible() must not use limit() or offset() ('.$type::class.').');
        }

        return $query->select($query->getModel()->getQualifiedKeyName())->reorder();
    }
}
