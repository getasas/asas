<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\KitException;

/**
 * File work of the install in plain PHP (what the PowerShell installer does with robocopy, Copy-Item and Remove-Item).
 * Links and Windows junctions are never followed (a junction is found by its missing lstat() file type).
 */
final class Fs
{
    /**
     * Copies a folder like `robocopy /E`: empty folders too, hidden files too.
     *
     * @param  list<string>  $skipDirs  folder names skipped at any depth (ignoring case), like /XD name
     * @param  list<string>  $skipFiles  file names or wildcards (*.log) skipped at any depth (ignoring case), like /XF name
     * @param  list<string>  $skipPaths  full paths of files or folders skipped, like /XD or /XF with a full path
     * @param  (callable(): void)|null  $tick  called every few files (heartbeat and cancel check)
     */
    public static function copyTree(string $source, string $target, array $skipDirs = [], array $skipFiles = [], array $skipPaths = [], ?callable $tick = null): void
    {
        $dirNames = array_map('mb_strtolower', $skipDirs);
        $filePatterns = array_map(fn ($p) => self::wildcard($p), $skipFiles);
        $paths = array_map(fn ($p) => self::key($p), $skipPaths);
        $count = 0;
        $walk = function (string $from, string $to) use (&$walk, $dirNames, $filePatterns, $paths, $tick, &$count): void {
            self::mkdir($to);
            foreach (self::entries($from) as $entry) {
                $src = $from.DIRECTORY_SEPARATOR.$entry;
                if (in_array(self::key($src), $paths, true)) {
                    continue;
                }
                if (self::isLink($src)) {
                    continue; // like robocopy /XJ; the kit's own folders hold no links
                }
                if (is_dir($src)) {
                    if (! in_array(mb_strtolower($entry), $dirNames, true)) {
                        $walk($src, $to.DIRECTORY_SEPARATOR.$entry);
                    }

                    continue;
                }
                foreach ($filePatterns as $re) {
                    if (preg_match($re, $entry) === 1) {
                        continue 2;
                    }
                }
                if (! @copy($src, $to.DIRECTORY_SEPARATOR.$entry)) {
                    throw new KitException("Cannot copy $src to $to");
                }
                if ($tick !== null && ++$count % 200 === 0) {
                    $tick();
                }
            }
        };
        $walk(rtrim($source, '/\\'), rtrim($target, '/\\'));
    }

    /**
     * Every file under a folder (full paths), hidden files too, links not followed, sorted like Get-ChildItem -Recurse:
     * a folder's files and sub-folders by name, depth first.
     *
     * @param  list<string>  $skipDirs  folder names left out at any depth (ignoring case)
     * @return list<string>
     */
    public static function files(string $root, array $skipDirs = []): array
    {
        $dirNames = array_map('mb_strtolower', $skipDirs);
        $out = [];
        $walk = function (string $dir) use (&$walk, &$out, $dirNames): void {
            foreach (self::entries($dir) as $entry) {
                $full = $dir.DIRECTORY_SEPARATOR.$entry;
                if (self::isLink($full)) {
                    continue;
                }
                if (is_dir($full)) {
                    if (! in_array(mb_strtolower($entry), $dirNames, true)) {
                        $walk($full);
                    }
                } else {
                    $out[] = $full;
                }
            }
        };
        $walk(rtrim($root, '/\\'));

        return $out;
    }

    /** Deletes a folder and everything in it. A link or junction inside is removed itself, never entered. */
    public static function removeTree(string $path, ?callable $tick = null): void
    {
        if (self::isLink($path)) {
            self::removeLink($path);

            return;
        }
        if (! is_dir($path)) {
            if (file_exists($path) && ! @unlink($path)) {
                throw new KitException("Cannot delete $path");
            }

            return;
        }
        $count = 0;
        $walk = function (string $dir) use (&$walk, $tick, &$count): void {
            foreach (self::entries($dir) as $entry) {
                $full = $dir.DIRECTORY_SEPARATOR.$entry;
                if (self::isLink($full)) {
                    self::removeLink($full);
                } elseif (is_dir($full)) {
                    $walk($full);
                } else {
                    @chmod($full, 0666); // git objects are read-only on Windows
                    if (! @unlink($full)) {
                        throw new KitException("Cannot delete $full");
                    }
                    if ($tick !== null && ++$count % 500 === 0) {
                        $tick();
                    }
                }
            }
            if (! @rmdir($dir)) {
                throw new KitException("Cannot delete the folder $dir");
            }
        };
        $walk(rtrim($path, '/\\'));
    }

    /** A symbolic link or a Windows junction. */
    public static function isLink(string $path): bool
    {
        if (is_link($path)) {
            return true;
        }

        if (DIRECTORY_SEPARATOR !== '\\') {
            return false;
        }
        // A junction: is_link() says no and lstat() gives no file type (a plain folder or file has one). readlink() is
        // no help: on Windows it returns a plain folder's own path.
        $stat = @lstat($path);
        $type = $stat === false ? null : $stat['mode'] & 0170000;

        return $type !== null && $type !== 0040000 && $type !== 0100000;
    }

    public static function mkdir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0777, true) && ! is_dir($dir)) {
            throw new KitException("Cannot create the folder $dir");
        }
    }

    /** Writes text as UTF-8 without a BOM (what [IO.File]::WriteAllText with UTF8Encoding($false) does). */
    public static function write(string $path, string $text): void
    {
        if (@file_put_contents($path, $text) === false) {
            throw new KitException("Cannot write $path");
        }
    }

    /** Reads a text file as [IO.File]::ReadAllText does: a UTF-8 BOM is dropped. */
    public static function read(string $path): string
    {
        $text = @file_get_contents($path);
        if ($text === false) {
            throw new KitException("Cannot read $path");
        }

        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    /** @return list<string> entry names, sorted by name ignoring case (as Get-ChildItem lists them on Windows) */
    private static function entries(string $dir): array
    {
        $list = array_values(array_filter(scandir($dir) ?: [], fn ($e) => $e !== '.' && $e !== '..'));
        usort($list, fn ($a, $b) => strcasecmp($a, $b) ?: strcmp($a, $b));

        return $list;
    }

    private static function removeLink(string $path): void
    {
        // A junction or a folder link goes with rmdir (on Windows), a file link with unlink. Neither touches the target.
        if (! @rmdir($path) && ! @unlink($path)) {
            throw new KitException("Cannot remove the link $path");
        }
    }

    private static function wildcard(string $pattern): string
    {
        return '/^'.str_replace(['\*', '\?'], ['.*', '.'], preg_quote($pattern, '/')).'$/i';
    }

    private static function key(string $path): string
    {
        $p = rtrim(str_replace('\\', '/', $path), '/');

        return DIRECTORY_SEPARATOR === '\\' ? mb_strtolower($p) : $p;
    }
}
