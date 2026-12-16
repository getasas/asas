<?php

declare(strict_types=1);

namespace Kit\Support;

/**
 * The few PowerShell behaviours the plan check depends on, so the port gives the same answers as the PowerShell library:
 * -contains / -eq / -in ignore case, [string] casts, truthiness, @() lists, and the culture sort of Sort-Object.
 */
final class Ps
{
    /** PowerShell [string] cast of a decoded JSON value. */
    public static function str(mixed $v): string
    {
        return match (true) {
            $v === null => '',
            $v === true => 'True',
            $v === false => 'False',
            is_array($v) => implode(' ', array_map(fn ($x) => self::str($x), $v)),
            is_object($v) => '',
            default => (string) $v,
        };
    }

    /** `-eq` on strings: case-insensitive. */
    public static function eq(mixed $a, mixed $b): bool
    {
        return mb_strtolower(self::str($a)) === mb_strtolower(self::str($b));
    }

    /** `$list -contains $value`: case-insensitive. */
    public static function contains(iterable $list, mixed $value): bool
    {
        foreach ($list as $item) {
            if (self::eq($item, $value)) {
                return true;
            }
        }

        return false;
    }

    /** `-not $v` is false: PowerShell truthiness of a decoded JSON value. */
    public static function truthy(mixed $v): bool
    {
        return match (true) {
            $v === null, $v === false, $v === '', $v === 0, $v === 0.0 => false,
            is_array($v) => count($v) > 0,
            default => true,
        };
    }

    /** `@($v)`: a list stays a list, a single value becomes a one-item list, a missing value gives none. */
    public static function list(mixed $v): array
    {
        if ($v === null) {
            return [];
        }

        return is_array($v) ? array_values($v) : [$v];
    }

    /** Case-insensitive lookup in an array keyed by text: the value, or null. */
    public static function lookup(array $a, string $key): ?string
    {
        foreach ($a as $k => $v) {
            if (mb_strtolower((string) $k) === mb_strtolower($key)) {
                return (string) $v;
            }
        }

        return null;
    }

    /** True for text that is empty or only whitespace (`-not $s.Trim()`). */
    public static function blank(string $s): bool
    {
        return preg_match('/^\s*$/u', $s) === 1;
    }

    /** Property of a decoded JSON object, or null. */
    public static function prop(mixed $obj, string $name): mixed
    {
        return ($obj instanceof \stdClass && property_exists($obj, $name)) ? $obj->$name : null;
    }

    /** The plan checker's `Has`: the value is an object holding that property with a value other than null. */
    public static function has(mixed $obj, string $name): bool
    {
        return $obj instanceof \stdClass && property_exists($obj, $name) && $obj->$name !== null;
    }

    /**
     * Culture-style compare (Sort-Object): case-insensitive, hyphens do not count first, then the text itself breaks ties.
     */
    public static function compare(string $a, string $b): int
    {
        $x = mb_strtolower(str_replace('-', '', $a));
        $y = mb_strtolower(str_replace('-', '', $b));

        return ($x <=> $y) ?: ($a <=> $b);
    }

    /**
     * `(Resolve-Path $path).Path` without the existence check: absolute, `.` and `..` folded, the typed case and a
     * trailing separator kept (realpath() would change both). On Windows `/` becomes `\`.
     */
    public static function resolvePath(string $path, string $cwd): string
    {
        $sep = DIRECTORY_SEPARATOR;
        $p = $sep === '\\' ? str_replace('/', '\\', $path) : $path;
        if (str_starts_with($p, $sep.$sep)) {
            return $p; // a UNC path is taken as it is
        }
        $absolute = $sep === '\\' ? preg_match('/^[A-Za-z]:\\\\/', $p) === 1 : str_starts_with($p, '/');
        if (! $absolute) {
            $p = rtrim($sep === '\\' ? str_replace('/', '\\', $cwd) : $cwd, $sep).$sep.$p;
        }
        $trailing = str_ends_with($p, $sep);
        $parts = explode($sep, $p);
        $root = array_shift($parts);
        $stack = [];
        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($stack);
                continue;
            }
            $stack[] = $part;
        }

        return $root.$sep.implode($sep, $stack).($trailing && $stack !== [] ? $sep : '');
    }

    /** `Join-Path $parent $child`: one separator between them. */
    public static function joinPath(string $parent, string $child): string
    {
        return rtrim($parent, '/\\').DIRECTORY_SEPARATOR.$child;
    }

    /** Sorted copy of a list of strings, as Sort-Object would order it. */
    public static function sort(array $list): array
    {
        usort($list, fn ($a, $b) => self::compare((string) $a, (string) $b));

        return $list;
    }
}
