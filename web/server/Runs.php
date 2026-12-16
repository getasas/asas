<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Guard.php';

/** E_RUNNING: a run is live already; the page reattaches to it. */
final class RunningError extends \RuntimeException
{
    public function __construct(public readonly string $run)
    {
        parent::__construct('A project is being created already (run '.$run.'). Wait for it to end, or cancel it.');
    }
}

/**
 * Run folders of "Create project" (web/README.md, "Run API"). The server side (create, inspect, current, poll, log,
 * cancel) works the state out from the files on every call and keeps nothing in memory. The kit ui side (pending,
 * takeRequest, kitNewCommand, launch, writeExit) starts `kit new`: the server never starts a process that outlives a
 * request, since a child of php -S inherits its listening socket on Windows.
 */
final class Runs
{
    public const ID = '/^\d{8}-\d{6}-[0-9a-f]{8}$/';

    public const FINAL = ['done', 'error', 'cancelled'];

    public const LIVE = ['starting', 'running', 'cancelling'];

    /** Seconds a request may wait before kit ui launches it; after that (no event, no process) the run is lost. */
    public const REQUEST_TTL = 30;

    /** Seconds without an event (three missed heartbeats) before the process is checked. */
    public const SILENT = 15;

    public const POLL_MAX = 262144;

    public const LOG_LINES = 200;

    public const LOG_BYTES = 65536;

    public const OUTPUT_TAIL = 4096;

    /** The longest line poll() returns when it is longer than POLL_MAX (the done event holds the lock object). */
    private const LINE_MAX = 4194304;

    private const JSON = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    private readonly string $root;

    /** @var \Closure(int): bool */
    private readonly \Closure $alive;

    /** @param (callable(int): bool)|null $alive whether a pid is a live PHP process (default: pidAlive) */
    public function __construct(string $root, ?callable $alive = null)
    {
        $this->root = rtrim($root, '\\/');
        $this->alive = $alive !== null ? \Closure::fromCallable($alive) : static fn (int $pid): bool => self::pidAlive($pid);
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * KIT_UI_RUNS when set; else %LOCALAPPDATA%\Asas\runs on Windows, $XDG_STATE_HOME/asas/runs or
     * ~/.local/state/asas/runs elsewhere.
     *
     * @param  array<string,string>|null  $env  getenv()
     */
    public static function defaultRoot(?array $env = null, string $osFamily = PHP_OS_FAMILY): string
    {
        $env ??= getenv() ?: [];
        $get = static function (string $name) use ($env): string {
            foreach ($env as $key => $value) {
                if (strcasecmp((string) $key, $name) === 0 && is_string($value)) {
                    return $value;
                }
            }

            return '';
        };

        if ($get('KIT_UI_RUNS') !== '') {
            $root = rtrim($get('KIT_UI_RUNS'), '\\/');

            return $osFamily === 'Windows' ? str_replace('/', '\\', $root) : $root;
        }
        if ($osFamily === 'Windows') {
            $base = $get('LOCALAPPDATA') !== '' ? $get('LOCALAPPDATA') : $get('USERPROFILE').'\\AppData\\Local';

            return rtrim($base, '\\/').'\\Asas\\runs';
        }
        $xdg = $get('XDG_STATE_HOME');
        if (str_starts_with($xdg, '/')) {
            return rtrim($xdg, '/').'/asas/runs';
        }

        return rtrim($get('HOME'), '/').'/.local/state/asas/runs';
    }

    // ---------------------------------------------------------------- server side

    /**
     * Makes a run: takes the lock, writes plan.json, run.json and request.json (renamed into place, so kit ui never
     * reads half of it).
     *
     * @return array{ok:true, run:string, state:string, target:string, runDir:string}
     *
     * @throws RunningError when a run is live
     * @throws UiError E_FILE when the run folder cannot be written
     */
    public function create(\stdClass $plan, string $planPath, string $destination, string $target, bool $replaceFailed): array
    {
        if (! is_dir($this->root) && ! @mkdir($this->root, 0700, true) && ! is_dir($this->root)) {
            throw new UiError('E_FILE', 'Could not create the runs folder: '.$this->root);
        }
        $run = gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
        $this->takeLock($run);
        $dir = $this->root.DIRECTORY_SEPARATOR.$run;
        $created = gmdate('Y-m-d\TH:i:s\Z');
        try {
            if (! @mkdir($dir, 0700)) {
                throw new \RuntimeException('mkdir');
            }
            self::write($dir.DIRECTORY_SEPARATOR.'plan.json', json_encode($plan, self::JSON)."\n");
            self::write($dir.DIRECTORY_SEPARATOR.'run.json', json_encode([
                'run' => $run, 'plan' => $planPath, 'destination' => $destination, 'target' => $target,
                'replaceFailed' => $replaceFailed, 'created' => $created,
            ], self::JSON)."\n");
            $tmp = $dir.DIRECTORY_SEPARATOR.'request.json.tmp';
            self::write($tmp, json_encode(['run' => $run, 'destination' => $destination, 'replaceFailed' => $replaceFailed, 'created' => $created], self::JSON)."\n");
            if (! @rename($tmp, $dir.DIRECTORY_SEPARATOR.'request.json')) {
                throw new \RuntimeException('rename');
            }
        } catch (\Throwable) {
            self::removeTree($dir);
            $this->releaseLock($run);
            throw new UiError('E_FILE', 'Could not write the run folder: '.$dir);
        }

        return ['ok' => true, 'run' => $run, 'state' => 'starting', 'target' => $target, 'runDir' => $dir];
    }

    /** The folder of an existing run. @throws UiError E_RUN */
    public function dir(mixed $run): string
    {
        if (! is_string($run) || ! preg_match(self::ID, $run)) {
            throw new UiError('E_RUN', 'Not a run id: give "run" as '.Program::name().' ui answered it (YYYYMMDD-HHMMSS-xxxxxxxx).');
        }
        $dir = $this->root.DIRECTORY_SEPARATOR.$run;
        if (! is_file($dir.DIRECTORY_SEPARATOR.'run.json')) {
            throw new UiError('E_RUN', 'Unknown run: '.$run);
        }

        return $dir;
    }

    /**
     * The state of a run from its files (README "Run states"), with the run.json data and the first and final events.
     *
     * @return array{state:string, dir:string, meta:array<string,mixed>, start:?\stdClass, final:?\stdClass}
     */
    public function inspect(string $run): array
    {
        $dir = $this->dir($run);
        $meta = self::readJson($dir.DIRECTORY_SEPARATOR.'run.json') ?? [];
        $events = $dir.DIRECTORY_SEPARATOR.'events.ndjson';
        clearstatcache();
        // exit.json is read before the events: when it is there, the engine has written all it ever will.
        $exited = is_file($dir.DIRECTORY_SEPARATOR.'exit.json');
        $final = self::finalEvent($events);

        if ($final === null) {
            $size = is_file($events) ? (int) filesize($events) : 0;
            $live = true;
            if ($exited) {
                $live = false;
            } elseif ($size > 0) {
                if (time() - (int) filemtime($events) > self::SILENT) {
                    $live = $this->processAlive($dir);
                }
            } elseif (time() - self::createdAt($meta, $dir) > self::REQUEST_TTL) {
                $live = is_file($dir.DIRECTORY_SEPARATOR.'pid.json') && $this->processAlive($dir);
            }

            if (! $live) {
                // The engine may have written its final event while we looked at the process.
                $final = self::finalEvent($events);
                $state = $final !== null ? (string) $final->type : 'lost';
            } elseif (is_file($events.'.cancel')) {
                $state = 'cancelling';
            } else {
                $state = $size > 0 ? 'running' : 'starting';
            }
        } else {
            $state = (string) $final->type;
        }

        return ['state' => $state, 'dir' => $dir, 'meta' => $meta, 'start' => self::firstEvent($events), 'final' => $final];
    }

    /** @return array{run:string, state:string, target:?string, project:?string, created:?string, plan:?string, destination:?string, replaceFailed:bool} */
    public function summary(string $run): array
    {
        return $this->describe($run, $this->inspect($run));
    }

    /** @return array{ok:true, live:?array, last:?array} */
    public function current(): array
    {
        $ids = $this->ids();
        $last = $ids[0] ?? null;
        $seen = [];
        $live = null;
        foreach (array_unique(array_filter([$this->lockedRun(), $last])) as $id) {
            if (! is_file($this->root.DIRECTORY_SEPARATOR.$id.DIRECTORY_SEPARATOR.'run.json')) {
                continue;
            }
            $seen[$id] = $this->summary($id);
            if (in_array($seen[$id]['state'], self::LIVE, true)) {
                $live = $seen[$id];
                break;
            }
        }

        return ['ok' => true, 'live' => $live, 'last' => $last === null ? null : ($seen[$last] ?? $this->summary($last))];
    }

    /**
     * The installs started from this page, newest first (for the History list): at most $max.
     *
     * @return list<array<string,mixed>>
     */
    public function history(int $max = 30): array
    {
        $out = [];
        foreach (array_slice($this->ids(), 0, $max) as $id) {
            try {
                $out[] = $this->summary($id);
            } catch (UiError) {
                continue;
            }
        }

        return $out;
    }

    /** The live run id, or null. */
    public function liveRun(): ?string
    {
        return $this->current()['live']['run'] ?? null;
    }

    /**
     * Events from a byte offset: whole lines only, at most POLL_MAX bytes (one longer line is returned whole).
     *
     * @param  string  $os  windows, mac or linux (for the open commands)
     * @return array<string,mixed>
     */
    public function poll(mixed $run, mixed $offset, string $os): array
    {
        $dir = $this->dir($run);
        if (! is_int($offset) || $offset < 0) {
            throw new UiError('E_RUN', 'Give "offset": the whole number of bytes the last poll answered (0 at first).');
        }
        $info = $this->inspect($run);
        $file = $dir.DIRECTORY_SEPARATOR.'events.ndjson';
        [$events, $next, $atEnd] = self::readLines($file, $offset);
        $state = $info['state'];
        if (! $atEnd && ! in_array($state, self::LIVE, true)) {
            // More lines wait than one call returns: keep the page polling until it has them all.
            $state = is_file($file.'.cancel') ? 'cancelling' : 'running';
        }
        $summary = $this->describe($run, $info);
        $target = $summary['target'];

        return [
            'ok' => true,
            'run' => $run,
            'state' => $state,
            'offset' => $next,
            'events' => $events,
            'target' => $target,
            'log' => $file.'.log',
            'cancelFile' => $file.'.cancel',
            'runDir' => $dir,
            'open' => $state === 'done' && is_string($target) ? self::openCommands($target, $os) : null,
            'stdout' => in_array($state, ['error', 'lost'], true) ? self::outputTail($dir) : null,
        ];
    }

    /** @return array{ok:true, run:string, text:string, size:int, path:string} */
    public function log(mixed $run): array
    {
        $dir = $this->dir($run);
        $path = $dir.DIRECTORY_SEPARATOR.'events.ndjson.log';
        clearstatcache(true, $path);
        $size = is_file($path) ? (int) filesize($path) : 0;
        $text = self::tail($path, self::LOG_BYTES);
        if ($size > self::LOG_BYTES) {
            // The first line was cut in the middle: drop it.
            $cut = strpos($text, "\n");
            $text = $cut === false ? $text : substr($text, $cut + 1);
        }
        $lines = explode("\n", $text);
        $newline = end($lines) === '';
        if ($newline) {
            array_pop($lines);
        }
        $lines = array_slice($lines, -self::LOG_LINES);
        $text = implode("\n", $lines).($newline && $lines !== [] ? "\n" : '');

        return ['ok' => true, 'run' => (string) $run, 'text' => $text, 'size' => $size, 'path' => $path];
    }

    /** Writes the cancel file unless the run has ended. @return array{ok:true, run:string, state:string} */
    public function cancel(mixed $run): array
    {
        $dir = $this->dir($run);
        $state = $this->inspect($run)['state'];
        if (in_array($state, self::LIVE, true)) {
            $file = $dir.DIRECTORY_SEPARATOR.'events.ndjson.cancel';
            if (! is_file($file) && @file_put_contents($file, gmdate('Y-m-d\TH:i:s\Z')."\n") === false) {
                throw new UiError('E_FILE', 'Could not write the cancel file: '.$file);
            }
            $state = 'cancelling';
        }

        return ['ok' => true, 'run' => (string) $run, 'state' => $state];
    }

    /** One run at a time: runs/active.lock (exclusive create) holds the live run; a lock whose run is not live is replaced. */
    private function takeLock(string $run): void
    {
        $lock = $this->root.DIRECTORY_SEPARATOR.'active.lock';
        for ($try = 0; $try < 5; $try++) {
            $handle = @fopen($lock, 'x');
            if ($handle !== false) {
                fwrite($handle, $run);
                fclose($handle);

                return;
            }
            clearstatcache(true, $lock);
            $held = trim((string) @file_get_contents($lock));
            if ($held === '' && is_file($lock) && time() - (int) @filemtime($lock) < 5) {
                usleep(100000); // another server is writing it right now

                continue;
            }
            if (preg_match(self::ID, $held) && is_file($this->root.DIRECTORY_SEPARATOR.$held.DIRECTORY_SEPARATOR.'run.json')
                && in_array($this->inspect($held)['state'], self::LIVE, true)) {
                throw new RunningError($held);
            }
            // Stale: move it aside (only one mover wins the rename), then try the exclusive create again.
            $aside = $lock.'.'.bin2hex(random_bytes(4)).'.old';
            if (@rename($lock, $aside)) {
                @unlink($aside);
            }
        }

        throw new UiError('E_FILE', 'Could not take the run lock: '.$lock);
    }

    private function releaseLock(string $run): void
    {
        $lock = $this->root.DIRECTORY_SEPARATOR.'active.lock';
        if (trim((string) @file_get_contents($lock)) === $run) {
            @unlink($lock);
        }
    }

    private function lockedRun(): ?string
    {
        $held = trim((string) @file_get_contents($this->root.DIRECTORY_SEPARATOR.'active.lock'));

        return preg_match(self::ID, $held) ? $held : null;
    }

    /** @return list<string> run ids, newest first */
    private function ids(): array
    {
        $ids = [];
        foreach (@scandir($this->root) ?: [] as $entry) {
            if (preg_match(self::ID, $entry) && is_file($this->root.DIRECTORY_SEPARATOR.$entry.DIRECTORY_SEPARATOR.'run.json')) {
                $ids[] = $entry;
            }
        }
        rsort($ids, SORT_STRING);

        return $ids;
    }

    /** @param array{state:string, meta:array, start:?\stdClass, final:?\stdClass} $info */
    private function describe(string $run, array $info): array
    {
        $target = $info['final']->target ?? $info['start']->target ?? $info['meta']['target'] ?? null;
        $project = $info['start']->project ?? (is_string($info['meta']['target'] ?? null) ? self::baseName($info['meta']['target']) : null);

        return [
            'run' => $run,
            'state' => $info['state'],
            'target' => is_string($target) ? $target : null,
            'project' => is_string($project) ? $project : null,
            'created' => is_string($info['meta']['created'] ?? null) ? $info['meta']['created'] : null,
            // For "Try again" after a reattach: the saved plan, the destination folder and the last replaceFailed.
            'plan' => is_string($info['meta']['plan'] ?? null) ? $info['meta']['plan'] : null,
            'destination' => is_string($info['meta']['destination'] ?? null) ? $info['meta']['destination'] : null,
            'replaceFailed' => ($info['meta']['replaceFailed'] ?? false) === true,
        ];
    }

    private function processAlive(string $dir): bool
    {
        $pid = (int) ((self::readJson($dir.DIRECTORY_SEPARATOR.'pid.json') ?? [])['pid'] ?? 0);

        return $pid > 0 && ($this->alive)($pid);
    }

    private static function createdAt(array $meta, string $dir): int
    {
        $created = is_string($meta['created'] ?? null) ? strtotime($meta['created']) : false;

        return $created !== false ? $created : (int) @filemtime($dir.DIRECTORY_SEPARATOR.'run.json');
    }

    /** @return array{vscode:string, claude:string} */
    public static function openCommands(string $target, string $os): array
    {
        if ($os === 'windows') {
            return ['vscode' => 'code "'.$target.'"', 'claude' => 'cd "'.$target.'"; claude'];
        }
        $quoted = "'".str_replace("'", "'\\''", $target)."'";

        return ['vscode' => 'code '.$quoted, 'claude' => 'cd '.$quoted.' && claude'];
    }

    /** The last 4 KB of stdout.txt and of stderr.txt (what the engine printed before it could write events). */
    private static function outputTail(string $dir): string
    {
        $out = rtrim(self::tail($dir.DIRECTORY_SEPARATOR.'stdout.txt', self::OUTPUT_TAIL));
        $err = rtrim(self::tail($dir.DIRECTORY_SEPARATOR.'stderr.txt', self::OUTPUT_TAIL));

        return trim($out.($out !== '' && $err !== '' ? "\n" : '').$err);
    }

    /**
     * Whole lines from $offset: at most POLL_MAX bytes, or one longer line whole. A last line with no "\n" is left for
     * the next call (the engine is still writing it).
     *
     * @return array{0:list<\stdClass>, 1:int, 2:bool} events, the next offset, whether it reached the end of the file
     */
    public static function readLines(string $file, int $offset): array
    {
        clearstatcache(true, $file);
        $size = is_file($file) ? (int) filesize($file) : 0;
        $offset = min($offset, $size);
        if ($offset === $size) {
            return [[], $offset, true];
        }
        $handle = fopen($file, 'rb');
        fseek($handle, $offset);
        $chunk = (string) fread($handle, self::POLL_MAX);
        $cut = strrpos($chunk, "\n");
        if ($cut === false && strlen($chunk) === self::POLL_MAX) {
            // One line longer than POLL_MAX: read on to its end.
            while (! feof($handle) && strlen($chunk) < self::LINE_MAX && ($cut = strpos($chunk, "\n")) === false) {
                $chunk .= (string) fread($handle, self::POLL_MAX);
            }
            $cut = strpos($chunk, "\n");
        }
        fclose($handle);
        if ($cut === false) {
            return [[], $offset, false];
        }
        $whole = substr($chunk, 0, $cut + 1);
        $events = [];
        foreach (explode("\n", $whole) as $line) {
            $event = trim($line) === '' ? null : json_decode($line, false);
            if ($event instanceof \stdClass) {
                $events[] = $event;
            }
        }
        $next = $offset + strlen($whole);

        return [$events, $next, $next >= $size];
    }

    /** The final event (done, error, cancelled): the last whole line, when it is one. */
    public static function finalEvent(string $file): ?\stdClass
    {
        clearstatcache(true, $file);
        $text = self::tail($file, 1048576);
        if ($text === '' || ! str_ends_with($text, "\n")) {
            return null;
        }
        $lines = explode("\n", rtrim($text, "\n"));
        $event = json_decode((string) end($lines), false);

        return $event instanceof \stdClass && in_array($event->type ?? null, self::FINAL, true) ? $event : null;
    }

    /** The start event (the first line), when it is whole. */
    public static function firstEvent(string $file): ?\stdClass
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }
        $line = fgets($handle, 1048576);
        fclose($handle);
        if (! is_string($line) || ! str_ends_with($line, "\n")) {
            return null;
        }
        $event = json_decode($line, false);

        return $event instanceof \stdClass && ($event->type ?? null) === 'start' ? $event : null;
    }

    private static function tail(string $file, int $bytes): string
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return '';
        }
        $size = (int) fstat($handle)['size'];
        fseek($handle, max(0, $size - $bytes));
        $text = (string) stream_get_contents($handle);
        fclose($handle);

        return $text;
    }

    // ---------------------------------------------------------------- kit ui side

    /** @return list<string> run folders that hold a request.json */
    public static function pending(string $root): array
    {
        $dirs = [];
        foreach (@scandir($root) ?: [] as $entry) {
            $dir = $root.DIRECTORY_SEPARATOR.$entry;
            if (preg_match(self::ID, $entry) && is_file($dir.DIRECTORY_SEPARATOR.'request.json')) {
                $dirs[] = $dir;
            }
        }

        return $dirs;
    }

    /**
     * Takes a request by renaming request.json to launch.json (only one kit ui wins). Null when another kit ui took
     * it, or it is older than REQUEST_TTL or broken: it stays launch.json and the run becomes lost.
     *
     * @return array{run:string, destination:string, replaceFailed:bool}|null
     */
    public static function takeRequest(string $dir, ?int $now = null): ?array
    {
        $launch = $dir.DIRECTORY_SEPARATOR.'launch.json';
        if (! @rename($dir.DIRECTORY_SEPARATOR.'request.json', $launch)) {
            return null;
        }
        $request = self::readJson($launch);
        $created = is_string($request['created'] ?? null) ? strtotime($request['created']) : false;
        $age = ($now ?? time()) - ($created !== false ? $created : (int) @filemtime($launch));
        $destination = $request['destination'] ?? null;
        if ($age > self::REQUEST_TTL || ! is_string($destination) || $destination === '' || str_contains($destination, "\0")) {
            return null;
        }

        return ['run' => basename($dir), 'destination' => $destination, 'replaceFailed' => ($request['replaceFailed'] ?? false) === true];
    }

    /**
     * The `kit new` command of a run. On Mac and Linux it goes in its own session (setsid) so Ctrl+C and a closed
     * terminal do not reach it; without setsid, a shell that ignores INT and HUP and then execs it (same pid).
     *
     * @param  array{destination:string, replaceFailed:bool}  $request
     * @return list<string>
     */
    public static function kitNewCommand(string $php, string $kitRoot, string $dir, array $request, string $osFamily = PHP_OS_FAMILY, ?string $setsid = null): array
    {
        $s = $osFamily === 'Windows' ? '\\' : '/';
        $command = [
            $php, rtrim($kitRoot, '\\/').$s.'engine'.$s.'bin'.$s.'kit', 'new',
            '--plan', $dir.$s.'plan.json',
            '--destination', $request['destination'],
            '--events', $dir.$s.'events.ndjson',
        ];
        if ($request['replaceFailed'] === true) {
            $command[] = '--replace-failed';
        }
        if ($osFamily === 'Windows') {
            return $command;
        }

        return $setsid !== null ? array_merge([$setsid], $command) : array_merge(['/bin/sh', '-c', 'trap "" INT HUP; exec "$@"', 'sh'], $command);
    }

    /**
     * Starts a run's process: stdin from the null device, stdout and stderr to files in the run folder; on Windows its
     * own process group (Ctrl+C in kit ui's console does not reach it) and no shell. Writes pid.json. When it cannot
     * start, writes the reason to stderr.txt and exit.json (the run is lost at once) and returns null.
     *
     * @param  list<string>  $command
     * @param  array<string,string>  $env
     * @return array{0:resource, 1:int}|null the process and its pid
     */
    public static function launch(string $dir, array $command, string $cwd, array $env, string $osFamily = PHP_OS_FAMILY): ?array
    {
        $null = $osFamily === 'Windows' ? 'NUL' : '/dev/null';
        $spec = [
            0 => ['file', $null, 'r'],
            1 => ['file', $dir.DIRECTORY_SEPARATOR.'stdout.txt', 'w'],
            2 => ['file', $dir.DIRECTORY_SEPARATOR.'stderr.txt', 'w'],
        ];
        $options = $osFamily === 'Windows' ? ['bypass_shell' => true, 'create_process_group' => true] : [];
        $process = @proc_open($command, $spec, $pipes, $cwd, $env, $options);
        if (! is_resource($process)) {
            @file_put_contents($dir.DIRECTORY_SEPARATOR.'stderr.txt', Program::name().' ui could not start: '.implode(' ', $command)."\n");
            self::writeExit($dir, -1);

            return null;
        }
        $pid = (int) proc_get_status($process)['pid'];
        self::write($dir.DIRECTORY_SEPARATOR.'pid.json', json_encode(['pid' => $pid, 'launched' => gmdate('Y-m-d\TH:i:s\Z')], self::JSON)."\n");

        return [$process, $pid];
    }

    public static function writeExit(string $dir, int $code): void
    {
        @file_put_contents($dir.DIRECTORY_SEPARATOR.'exit.json', json_encode(['code' => $code], self::JSON)."\n");
    }

    // ---------------------------------------------------------------- processes

    /**
     * Whether $pid is a live process of this PHP (PID reuse: on Windows the image name must match PHP_BINARY's). When
     * the check itself cannot run, the process counts as alive (a live run is never taken for lost by mistake).
     */
    public static function pidAlive(int $pid, string $osFamily = PHP_OS_FAMILY, ?string $image = null): bool
    {
        if ($pid < 1) {
            return false;
        }
        if ($osFamily === 'Windows') {
            $image ??= basename(PHP_BINARY);
            $process = @proc_open(
                ['tasklist', '/FI', 'PID eq '.$pid, '/FO', 'CSV', '/NH'],
                [0 => ['file', 'NUL', 'r'], 1 => ['pipe', 'w'], 2 => ['file', 'NUL', 'w']],
                $pipes,
                null,
                null,
                ['bypass_shell' => true],
            );
            if (! is_resource($process)) {
                return true;
            }
            $out = (string) stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            proc_close($process);
            if (trim($out) === '') {
                return true;
            }
            foreach (preg_split('/\r?\n/', $out) ?: [] as $line) {
                $row = str_getcsv($line, ',', '"', '');
                if (count($row) >= 2 && (int) $row[1] === $pid) {
                    return strcasecmp((string) $row[0], $image) === 0;
                }
            }

            return false;
        }
        if (function_exists('posix_kill')) {
            return posix_kill($pid, 0) || posix_get_last_error() === 1; // EPERM: it exists
        }
        if (is_dir('/proc/self')) {
            return is_dir('/proc/'.$pid);
        }

        return self::exitCode(['kill', '-0', (string) $pid]) === 0;
    }

    /** Kills a process and its children: taskkill /F /T on Windows; SIGTERM, then SIGKILL after a second elsewhere. */
    public static function killTree(int $pid, string $osFamily = PHP_OS_FAMILY): void
    {
        if ($pid < 1) {
            return;
        }
        if ($osFamily === 'Windows') {
            self::exitCode(['taskkill', '/F', '/T', '/PID', (string) $pid]);

            return;
        }
        if (function_exists('posix_kill')) {
            posix_kill($pid, 15);
            for ($i = 0; $i < 10 && self::pidAlive($pid, $osFamily); $i++) {
                usleep(100000);
            }
            if (self::pidAlive($pid, $osFamily)) {
                posix_kill($pid, 9);
            }

            return;
        }
        self::exitCode(['kill', '-TERM', (string) $pid]);
    }

    /** @param list<string> $command */
    private static function exitCode(array $command): int
    {
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = @proc_open($command, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes, null, null, ['bypass_shell' => true]);

        return is_resource($process) ? proc_close($process) : -1;
    }

    // ---------------------------------------------------------------- files

    /** @return array<string,mixed>|null */
    public static function readJson(string $file): ?array
    {
        $text = @file_get_contents($file);
        $data = is_string($text) ? json_decode($text, true) : null;

        return is_array($data) ? $data : null;
    }

    private static function write(string $file, string $text): void
    {
        if (@file_put_contents($file, $text) !== strlen($text)) {
            throw new UiError('E_FILE', 'Could not write '.$file);
        }
    }

    private static function baseName(string $path): string
    {
        $parts = preg_split('#[\\\\/]#', rtrim($path, '\\/')) ?: [];

        return (string) end($parts);
    }

    public static function removeTree(string $dir): void
    {
        if (is_link($dir) || ! is_dir($dir)) {
            @unlink($dir);

            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::removeTree($dir.DIRECTORY_SEPARATOR.$entry);
            }
        }
        @rmdir($dir);
    }
}
