<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Guard.php';
require_once __DIR__.'/PlanPaths.php';

/**
 * Recent plans on the Start card (web/README.md, "Recent plans"): recent.json next to the runs folder holds the last
 * MAX plan paths with when each was last opened, saved or created from, newest first and no duplicates (paths compared
 * without case on Windows). The file is written to a temp name in the same folder, then renamed; a missing or broken
 * file reads as an empty list, and a failed write is ignored (the list is a convenience, never a reason to fail a call).
 */
final class Recent
{
    public const MAX = 10;

    public const FILE = 'recent.json';

    private const JSON = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    private readonly bool $isWindows;

    /** @var \Closure(): int */
    private readonly \Closure $now;

    /**
     * @param  string  $file  the recent.json path
     * @param  (callable(): int)|null  $now  the time (default: time())
     */
    public function __construct(private readonly string $file, ?callable $now = null, ?bool $isWindows = null)
    {
        $this->isWindows = $isWindows ?? PHP_OS_FAMILY === 'Windows';
        $this->now = $now !== null ? \Closure::fromCallable($now) : static fn (): int => time();
    }

    /** recent.json in the folder that holds the runs folder (%LOCALAPPDATA%\Asas, or next to KIT_UI_RUNS). */
    public static function forRunsRoot(string $runsRoot, ?callable $now = null, ?bool $isWindows = null): self
    {
        return new self(dirname(rtrim($runsRoot, '\\/')).DIRECTORY_SEPARATOR.self::FILE, $now, $isWindows);
    }

    public function file(): string
    {
        return $this->file;
    }

    /**
     * The stored entries, newest first, at most MAX, duplicates and malformed entries dropped. A missing or broken
     * file gives [].
     *
     * @return list<array{path:string, openedAt:string}>
     */
    public function entries(): array
    {
        $text = @file_get_contents($this->file);
        $data = is_string($text) ? json_decode($text, true) : null;
        $items = is_array($data) && is_array($data['items'] ?? null) ? $data['items'] : [];
        $entries = [];
        $seen = [];
        foreach ($items as $item) {
            $path = is_array($item) ? ($item['path'] ?? null) : null;
            if (! is_string($path) || $path === '' || str_contains($path, "\0") || isset($seen[$this->key($path)])) {
                continue;
            }
            $seen[$this->key($path)] = true;
            $entries[] = ['path' => $path, 'openedAt' => is_string($item['openedAt'] ?? null) ? $item['openedAt'] : ''];
            if (count($entries) === self::MAX) {
                break;
            }
        }

        return $entries;
    }

    /** Puts $path first (an older entry of the same path goes), keeps MAX. Never throws. */
    public function add(string $path): void
    {
        try {
            if ($path === '' || str_contains($path, "\0")) {
                return;
            }
            $key = $this->key($path);
            $entries = array_values(array_filter($this->entries(), fn (array $e) => $this->key($e['path']) !== $key));
            array_unshift($entries, ['path' => $path, 'openedAt' => gmdate('Y-m-d\TH:i:s\Z', ($this->now)())]);
            $this->write(array_slice($entries, 0, self::MAX));
        } catch (\Throwable) {
        }
    }

    /** Removes $path (compared as add() does). Never throws. */
    public function forget(string $path): void
    {
        try {
            $key = $this->key($path);
            $entries = $this->entries();
            $kept = array_values(array_filter($entries, fn (array $e) => $this->key($e['path']) !== $key));
            if (count($kept) !== count($entries)) {
                $this->write($kept);
            }
        } catch (\Throwable) {
        }
    }

    /**
     * The entries the page may show: each path passes the open rules again ($paths->forOpen), is a file of at most
     * 1 MB, and gives its plan's `project` and `client` (strings, else ""; a file that is not a JSON object gives "" for
     * both, and /api/open then says why). Entries that fail are left out of the answer; the file is not rewritten, so a
     * plan on a drive that is away for now comes back later.
     *
     * @return list<array{path:string, project:string, client:string, openedAt:string}>
     */
    public function items(PlanPaths $paths): array
    {
        $items = [];
        foreach ($this->entries() as $entry) {
            try {
                $real = $paths->forOpen($entry['path']);
            } catch (\Throwable) {
                continue;
            }
            $size = @filesize($real);
            if ($size === false || $size > Guard::MAX_BODY) {
                continue;
            }
            $text = @file_get_contents($real);
            if (! is_string($text)) {
                continue;
            }
            if (str_starts_with($text, "\xEF\xBB\xBF")) {
                $text = substr($text, 3);
            }
            $plan = json_decode($text, false);
            $project = $plan instanceof \stdClass && is_string($plan->project ?? null) ? $plan->project : '';
            $client = $plan instanceof \stdClass && is_string($plan->client ?? null) ? $plan->client : '';
            $items[] = ['path' => $entry['path'], 'project' => $project, 'client' => $client, 'openedAt' => $entry['openedAt']];
        }

        return $items;
    }

    /** The comparison key of a path: on Windows slashes unified and case folded. */
    private function key(string $path): string
    {
        if (! $this->isWindows) {
            return $path;
        }
        $path = str_replace('/', '\\', $path);

        return function_exists('mb_strtolower') ? mb_strtolower($path, 'UTF-8') : strtolower($path);
    }

    /** @param list<array{path:string, openedAt:string}> $entries */
    private function write(array $entries): void
    {
        $folder = dirname($this->file);
        if (! is_dir($folder) && ! @mkdir($folder, 0700, true) && ! is_dir($folder)) {
            return;
        }
        $text = json_encode(['items' => $entries], self::JSON);
        if ($text === false) {
            return;
        }
        $tmp = $folder.DIRECTORY_SEPARATOR.'.'.self::FILE.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($tmp, $text."\n") !== strlen($text) + 1 || ! @rename($tmp, $this->file)) {
            @unlink($tmp);
        }
    }
}
