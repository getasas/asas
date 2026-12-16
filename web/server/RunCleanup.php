<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Runs.php';

/**
 * Old install records (web/README.md, "Old install records"): the run folders the user may delete by hand. The list is
 * worked out on the server on every call, never taken from the page. A run folder is old only when ALL hold:
 *
 * - its name is a run id and it is a real folder (not a link or junction) whose real path is inside the runs folder;
 * - it is older than DAYS (run.json `created`, else the time in its id);
 * - it ended: exit.json, or a final event in events.ndjson;
 * - it is not the live run (Runs::liveRun) nor the run active.lock names;
 * - it is not the newest run folder;
 * - no target it names (run.json `target`, the start and final events' `target`) holds a .kit-incomplete marker.
 *
 * Deleting never follows a link or junction out of the folder: a link inside is removed as a link.
 */
final class RunCleanup
{
    public const DAYS = 30;

    public const MARKER = '.kit-incomplete';

    /** @var \Closure(): int */
    private readonly \Closure $now;

    /** @param (callable(): int)|null $now the time (default: time()) */
    public function __construct(private readonly Runs $runs, ?callable $now = null)
    {
        $this->now = $now !== null ? \Closure::fromCallable($now) : static fn (): int => time();
    }

    /** @return array{ok:true, count:int, bytes:int, days:int} */
    public function old(): array
    {
        $bytes = 0;
        $old = $this->oldRuns();
        foreach ($old as $dir) {
            $bytes += self::size($dir);
        }

        return ['ok' => true, 'count' => count($old), 'bytes' => $bytes, 'days' => self::DAYS];
    }

    /**
     * Deletes the old run folders. `deleted` counts the folders that are gone, `bytes` their size, `kept` the run
     * folders left in the runs folder (a folder that could not be deleted whole counts as kept).
     *
     * @return array{ok:true, deleted:int, bytes:int, kept:int}
     */
    public function clean(): array
    {
        $deleted = 0;
        $bytes = 0;
        foreach ($this->oldRuns() as $dir) {
            $size = self::size($dir);
            self::removeTree($dir);
            clearstatcache();
            if (! file_exists($dir) && ! is_link($dir)) {
                $deleted++;
                $bytes += $size;
            }
        }

        return ['ok' => true, 'deleted' => $deleted, 'bytes' => $bytes, 'kept' => count($this->runFolders())];
    }

    /** @return list<string> full paths of the run folders that may be deleted now */
    public function oldRuns(): array
    {
        $root = $this->runs->root();
        $realRoot = realpath($root);
        $names = $this->runFolders();
        if ($realRoot === false || $names === []) {
            return [];
        }
        $newest = $names[0];
        $live = $this->runs->liveRun();
        $locked = trim((string) @file_get_contents($root.DIRECTORY_SEPARATOR.'active.lock'));
        $limit = ($this->now)() - self::DAYS * 86400;

        $old = [];
        foreach ($names as $name) {
            $dir = $root.DIRECTORY_SEPARATOR.$name;
            if ($name === $newest || $name === $live || $name === $locked || ! self::inside($dir, $realRoot)) {
                continue;
            }
            $meta = Runs::readJson($dir.DIRECTORY_SEPARATOR.'run.json') ?? [];
            $created = self::createdAt($name, $meta);
            if ($created === null || $created >= $limit) {
                continue;
            }
            $events = $dir.DIRECTORY_SEPARATOR.'events.ndjson';
            $final = Runs::finalEvent($events);
            if (! is_file($dir.DIRECTORY_SEPARATOR.'exit.json') && $final === null) {
                continue;
            }
            $targets = [$meta['target'] ?? null, Runs::firstEvent($events)->target ?? null, $final->target ?? null];
            if (self::anyMarked($targets)) {
                continue;
            }
            $old[] = $dir;
        }

        return $old;
    }

    /** @return list<string> names of the folders in the runs folder that are run ids (links included), newest first */
    private function runFolders(): array
    {
        $names = [];
        foreach (@scandir($this->runs->root()) ?: [] as $entry) {
            $path = $this->runs->root().DIRECTORY_SEPARATOR.$entry;
            if (preg_match(Runs::ID, $entry) && (is_dir($path) || is_link($path))) {
                $names[] = $entry;
            }
        }
        rsort($names, SORT_STRING);

        return $names;
    }

    /** A real folder (not a link or junction) whose real path is directly inside the real runs folder. */
    private static function inside(string $dir, string $realRoot): bool
    {
        if (is_link($dir) || ! is_dir($dir)) {
            return false;
        }
        $real = realpath($dir);
        if ($real === false) {
            return false;
        }
        $prefix = rtrim($realRoot, '\\/').DIRECTORY_SEPARATOR;
        $isInside = PHP_OS_FAMILY === 'Windows'
            ? strncasecmp($real, $prefix, strlen($prefix)) === 0
            : str_starts_with($real, $prefix);

        $rest = substr($real, strlen($prefix));
        $name = basename($dir);

        // Directly inside, and under its own name (a link to another run folder resolves to that name).
        return $isInside && ! preg_match('#[\\\\/]#', $rest)
            && (PHP_OS_FAMILY === 'Windows' ? strcasecmp($rest, $name) === 0 : $rest === $name);
    }

    /** run.json `created`, else the UTC time in the run id; null when neither reads. */
    private static function createdAt(string $name, array $meta): ?int
    {
        if (is_string($meta['created'] ?? null)) {
            $time = strtotime($meta['created']);
            if ($time !== false) {
                return $time;
            }
        }
        $id = \DateTimeImmutable::createFromFormat('!Ymd-His', substr($name, 0, 15), new \DateTimeZone('UTC'));

        return $id === false ? null : $id->getTimestamp();
    }

    /** @param list<mixed> $targets */
    private static function anyMarked(array $targets): bool
    {
        foreach ($targets as $target) {
            if (is_string($target) && $target !== '' && ! str_contains($target, "\0")
                && file_exists(rtrim($target, '\\/').DIRECTORY_SEPARATOR.self::MARKER)) {
                return true;
            }
        }

        return false;
    }

    /** Total size of the regular files under $dir; links are not followed and count 0. */
    private static function size(string $dir): int
    {
        if (is_link($dir)) {
            return 0;
        }
        if (! is_dir($dir)) {
            return is_file($dir) ? (int) @filesize($dir) : 0;
        }
        $total = 0;
        foreach (@scandir($dir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $total += self::size($dir.DIRECTORY_SEPARATOR.$entry);
            }
        }

        return $total;
    }

    /**
     * Deletes $dir and what is in it. A link or junction is removed as a link (unlink, else rmdir for a directory link
     * on Windows); what it points to is never touched.
     */
    public static function removeTree(string $dir): void
    {
        if (is_link($dir) || ! is_dir($dir)) {
            // A junction on Windows is neither a link nor a folder to PHP: unlink fails and rmdir removes the junction alone.
            if (! @unlink($dir)) {
                @rmdir($dir);
            }

            return;
        }
        foreach (@scandir($dir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::removeTree($dir.DIRECTORY_SEPARATOR.$entry);
            }
        }
        @rmdir($dir);
    }
}
