<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\ResolvedModule;
use Kit\KitException;

/**
 * JSON files several pieces share (.claude/settings.json, .mcp.json). Each piece carries its part in
 * merge/<same path>; the parts of the installed pieces are merged, in install order, into one file.
 *
 * Rules: objects merge by key; lists are joined and a value already in the list is not added again; the same key
 * with two different plain values is an error that names both pieces. Keys keep the order they were first seen in,
 * so two installs of the same pieces write the same bytes.
 */
final class JsonMerge
{
    /**
     * Writes every shared JSON file of the installed pieces into $target. Returns the relative paths written.
     *
     * @param  list<ResolvedModule>  $pieces  in install order
     * @return list<string>
     */
    public static function apply(string $target, array $pieces): array
    {
        $built = self::build($pieces);
        foreach ($built as $rel => $text) {
            $path = $target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (file_exists($path)) {
                throw new KitException("Refusing to overwrite $rel: it is built from the pieces' merge/ folders and must not also be a file of the template");
            }
            Fs::mkdir(dirname($path));
            Fs::write($path, $text);
        }

        return array_keys($built);
    }

    /**
     * The text of every shared JSON file of these pieces, nothing written: relative path (with /) => file content.
     * `kit add`, `kit remove` and `kit update` rebuild the files of a project that exists with it.
     *
     * @param  list<ResolvedModule>  $pieces  in install order
     * @return array<string,string>
     */
    public static function build(array $pieces): array
    {
        /** @var array<string, array{data: array<mixed>, from: array<string,string>}> $files relative path => merged data */
        $files = [];
        foreach ($pieces as $piece) {
            $root = $piece->dir.DIRECTORY_SEPARATOR.'merge';
            if (! is_dir($root)) {
                continue;
            }
            foreach (Fs::files($root) as $file) {
                $rel = str_replace('\\', '/', ltrim(substr($file, strlen($root)), '/\\'));
                $part = json_decode((string) file_get_contents($file), true);
                if (! is_array($part)) {
                    throw new KitException("Piece {$piece->name}: merge/$rel must hold one JSON object");
                }
                $files[$rel] ??= ['data' => [], 'from' => []];
                $files[$rel]['data'] = self::merge($files[$rel]['data'], $part, $rel, '', $piece->name, $files[$rel]['from']);
            }
        }
        $out = [];
        foreach ($files as $rel => $merged) {
            $out[$rel] = json_encode($merged['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $into
     * @param  array<mixed>  $part
     * @param  array<string,string>  $from  key path => the piece that set a plain value there
     * @return array<mixed>
     */
    private static function merge(array $into, array $part, string $file, string $path, string $piece, array &$from): array
    {
        if (self::isList($part) && ($into === [] || self::isList($into))) {
            foreach ($part as $value) {
                if (! in_array($value, $into, false)) {
                    $into[] = $value;
                }
            }

            return $into;
        }
        foreach ($part as $key => $value) {
            $here = $path === '' ? (string) $key : "$path.$key";
            if (! array_key_exists($key, $into)) {
                $into[$key] = $value;
                $from[$here] = $piece;

                continue;
            }
            if (is_array($value) && is_array($into[$key])) {
                $into[$key] = self::merge($into[$key], $value, $file, $here, $piece, $from);

                continue;
            }
            if ($into[$key] !== $value) {
                $other = $from[$here] ?? 'another piece';
                throw new KitException("E_MERGE  $file: '$here' is set differently by the pieces $other and $piece. Fix: keep it in one piece");
            }
        }

        return $into;
    }

    /** @param  array<mixed>  $a */
    private static function isList(array $a): bool
    {
        return $a === [] || array_is_list($a);
    }
}
