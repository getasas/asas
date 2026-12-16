<?php

declare(strict_types=1);

namespace App\Support\Categories;

/**
 * The kinds of lists the project has: the config list plus the kinds a provider declares in code.
 */
final class CategoryKinds
{
    public const DEFAULT = 'general';

    /** @var list<string> */
    private static array $declared = [];

    public static function declare(string $kind): void
    {
        if (! in_array($kind, self::$declared, true)) {
            self::$declared[] = $kind;
        }
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_unique([self::DEFAULT, ...(array) config('categories.kinds', []), ...self::$declared]));
    }

    public static function has(string $kind): bool
    {
        return in_array($kind, self::all(), true);
    }
}
