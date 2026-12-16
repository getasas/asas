<?php

declare(strict_types=1);

namespace App\Support\Categories;

use App\Models\Category;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who uses the items of a list. Categories cannot know its users, so each user says so in a provider's boot():
 *
 *   CategoryUsage::column('services', 'category_id');                    // any kind
 *   CategoryUsage::column('doctors', 'specialty_id', 'specialty');       // one kind
 *   CategoryUsage::using(fn (Category $item): bool => $item->...);       // anything else
 *
 * An item that is used cannot be deleted (turn it off instead). Registering the same thing twice is harmless.
 */
final class CategoryUsage
{
    /** @var array<string, array{kind: ?string, check: Closure}> */
    private static array $checks = [];

    /** A column of a table that holds an item's id. A table or column that does not exist is skipped (its module is not installed). */
    public static function column(string $table, string $column, ?string $kind = null): void
    {
        self::$checks["column:{$table}.{$column}"] = [
            'kind'  => $kind,
            'check' => fn (Category $item): bool => Schema::hasTable($table)
                && Schema::hasColumn($table, $column)
                && DB::table($table)->where($column, $item->getKey())->exists(),
        ];
    }

    /** @param Closure(Category): bool $check true when the item is used */
    public static function using(Closure $check, ?string $kind = null, ?string $key = null): void
    {
        self::$checks[$key !== null ? "using:{$key}" : 'using:'.spl_object_id($check)] = ['kind' => $kind, 'check' => $check];
    }

    /** True when something registered for the item's kind says the item is used. */
    public static function isUsed(Category $item): bool
    {
        foreach (self::applicable($item->kind) as $registration) {
            if (($registration['check'])($item)) {
                return true;
            }
        }

        return false;
    }

    /** True when at least one registration covers the kind (what the `refuse` mode of delete-unregistered asks). */
    public static function isCovered(string $kind): bool
    {
        return self::applicable($kind) !== [];
    }

    /** @return list<array{kind: ?string, check: Closure}> */
    private static function applicable(string $kind): array
    {
        return array_values(array_filter(self::$checks, fn (array $r): bool => $r['kind'] === null || $r['kind'] === $kind));
    }

    /** For tests. */
    public static function flush(): void
    {
        self::$checks = [];
    }
}
