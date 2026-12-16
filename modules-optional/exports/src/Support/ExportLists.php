<?php

declare(strict_types=1);

namespace Modules\Exports\Support;

use Modules\Exports\Contracts\ExportList;

/**
 * Registry of the lists that can be exported. A list registers in a provider's boot; it is read at request and job
 * time, after every provider has booted, so the order of modules does not matter.
 */
final class ExportLists
{
    /** @var array<string, ExportList> */
    private static array $lists = [];

    public static function register(ExportList $list): void
    {
        self::$lists[$list->key()] = $list;
    }

    public static function get(string $key): ?ExportList
    {
        return self::$lists[$key] ?? null;
    }

    public static function forget(string $key): void
    {
        unset(self::$lists[$key]);
    }

    /** @return array<string, ExportList> */
    public static function all(): array
    {
        return self::$lists;
    }
}
