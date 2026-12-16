<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Guard.php';
require_once __DIR__.'/PlanPaths.php';
require_once __DIR__.'/Engine.php';
require_once __DIR__.'/Runs.php';
require_once __DIR__.'/Recent.php';
require_once __DIR__.'/RunCleanup.php';
require_once __DIR__.'/Opener.php';
require_once __DIR__.'/NativePicker.php';
require_once __DIR__.'/ClaudeLog.php';

/**
 * The kit ui server: http() turns one request into a response (guard, page files, API routing), handle() runs one API
 * call. The contract (paths, JSON shapes, error codes) is web/README.md.
 */
final class Api
{
    public const CALLS = ['session', 'catalog', 'check', 'preview', 'review', 'open', 'save', 'dest-check', 'dest-make', 'run-start', 'run-current', 'run-poll', 'run-log', 'run-cancel', 'recent', 'recent-forget', 'runs-old', 'runs-clean', 'runs-list', 'folders', 'run-open', 'ai-start', 'ai-watch', 'pick', 'doctor', 'skills', 'skills-install'];

    /** Served page files: request path => [file in web/, Content-Type]. Nothing else is served. */
    public const PAGE_FILES = [
        '/' => ['index.html', 'text/html; charset=utf-8'],
        '/app.js' => ['app.js', 'text/javascript; charset=utf-8'],
        '/app.css' => ['app.css', 'text/css; charset=utf-8'],
    ];

    /** Keys of `kit new --dry-run --json` that name temp paths; the page never sees them. */
    private const PREVIEW_TEMP_KEYS = ['dryRun', 'destination', 'target', 'plan'];

    private const JSON_FILE = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    private readonly string $kitRoot;

    private readonly PlanPaths $paths;

    private readonly string $os;

    private readonly string $tempRoot;

    private ?Runs $runs;

    private ?Recent $recent;

    /** @var (\Closure(): int)|null */
    private readonly ?\Closure $now;

    /**
     * @param  list<string>  $roots  folders open and save may touch whatever their place (home, the kit, --allow folders); any other folder that may hold a project works too
     * @param  list<string>  $never  folders nothing may be saved or created in (the kit's folder in a Composer install)
     * @param  string|null  $os  windows, mac or linux (default: this machine)
     * @param  string|null  $tempRoot  where the per-call temp folders go (default: the system temp folder)
     * @param  Runs|null  $runs  the run folders (default: Runs::defaultRoot(), made on the first run call)
     * @param  Recent|null  $recent  the recent plans (default: recent.json next to the runs folder)
     * @param  (callable(): int)|null  $now  the time for runs-old and runs-clean (default: time())
     */
    public function __construct(
        string $kitRoot,
        array $roots,
        private readonly ?string $home,
        private readonly Engine $engine,
        ?string $os = null,
        ?string $tempRoot = null,
        ?Runs $runs = null,
        ?Recent $recent = null,
        ?callable $now = null,
        array $never = [],
    ) {
        $this->kitRoot = realpath($kitRoot) ?: $kitRoot;
        $this->paths = new PlanPaths($roots, null, $never);
        $this->os = $os ?? self::thisOs();
        $this->tempRoot = rtrim($tempRoot ?? sys_get_temp_dir(), '\\/');
        $this->runs = $runs;
        $this->recent = $recent;
        $this->now = $now !== null ? \Closure::fromCallable($now) : null;
    }

    private function runs(): Runs
    {
        return $this->runs ??= new Runs(Runs::defaultRoot());
    }

    private function recent(): Recent
    {
        return $this->recent ??= Recent::forRunsRoot($this->runs()->root());
    }

    /** Adds a plan path to the recent list (never fails the call) and returns the answer unchanged. */
    private function remember(array $answer, string $path): array
    {
        $this->recent()->add($path);

        return $answer;
    }

    public static function thisOs(): string
    {
        return match (PHP_OS_FAMILY) {
            'Windows' => 'windows',
            'Darwin' => 'mac',
            default => 'linux',
        };
    }

    /** The home folder: USERPROFILE on Windows, HOME elsewhere. Null when it is not set or does not exist. */
    public static function homeFolder(): ?string
    {
        $home = getenv(PHP_OS_FAMILY === 'Windows' ? 'USERPROFILE' : 'HOME');
        $real = is_string($home) && $home !== '' ? realpath($home) : false;

        return $real === false ? null : $real;
    }

    /** The command to create the project from a terminal. It works from any folder (`asas new ...`). */
    public function createCommand(): string
    {
        return Program::command('new --plan "{file}" --destination "{dest}"', $this->os === 'windows');
    }

    /**
     * One HTTP request to its response. Order: Host, loopback and Origin; the ?t= login; the token cookie; the route;
     * on an API call the X-Kit-UI header, content type and body; then the call.
     *
     * @param  array<string,mixed>  $server  $_SERVER (REQUEST_METHOD, REQUEST_URI, HTTP_HOST, REMOTE_ADDR, ...)
     * @param  array<string,mixed>  $cookies  $_COOKIE
     * @param  string  $body  the raw request body (the router reads at most 1 MB + 1 byte)
     * @return array{status:int, headers:list<string>, body:string}
     */
    public function http(Guard $guard, array $server, array $cookies, string $body): array
    {
        $method = (string) ($server['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url('http://x'.(str_starts_with($uri, '/') ? $uri : '/'.$uri), PHP_URL_PATH) ?? '/');
        parse_str((string) parse_url('http://x'.(str_starts_with($uri, '/') ? $uri : '/'.$uri), PHP_URL_QUERY), $query);

        if ($refused = $guard->checkConnection($server)) {
            return $this->refusal($refused);
        }

        if ($path === '/' && array_key_exists('t', $query)) {
            if (! $guard->tokenMatches($query['t'])) {
                return $this->refusal([403, 'E_TOKEN', 'Wrong token: open the link the running '.Program::name().' ui printed.']);
            }
            if ($method !== 'GET') {
                return $this->refusal([405, 'E_METHOD', 'Use GET for the page.']);
            }

            return ['status' => 303, 'headers' => array_merge($this->securityHeaders(), [$guard->cookieHeader(), 'Location: /', 'Content-Length: 0']), 'body' => ''];
        }

        if ($refused = $guard->checkToken($cookies)) {
            return $this->refusal($refused);
        }

        if (isset(self::PAGE_FILES[$path])) {
            if ($method !== 'GET') {
                return $this->refusal([405, 'E_METHOD', 'Use GET for the page files.']);
            }
            [$file, $type] = self::PAGE_FILES[$path];
            $full = $this->kitRoot.DIRECTORY_SEPARATOR.'web'.DIRECTORY_SEPARATOR.$file;
            if (! is_file($full)) {
                return $this->refusal([404, 'E_NOT_FOUND', 'Page file missing: web/'.$file]);
            }

            return ['status' => 200, 'headers' => array_merge($this->securityHeaders(), ['Content-Type: '.$type]), 'body' => (string) file_get_contents($full)];
        }

        if (! preg_match('#^/api/([a-z]+(?:-[a-z]+)*)$#', $path, $m) || ! in_array($m[1], self::CALLS, true)) {
            return $this->refusal([404, 'E_NOT_FOUND', 'Not found: '.$path]);
        }
        if ($method !== 'POST') {
            return $this->refusal([405, 'E_METHOD', 'API calls use POST.']);
        }
        if ($refused = $guard->checkPost($server)) {
            return $this->refusal($refused);
        }
        if (strlen($body) > Guard::MAX_BODY) {
            return $this->refusal([400, 'E_BODY', 'The request body is over 1 MB.']);
        }
        $decoded = json_decode($body, false);
        if (! $decoded instanceof \stdClass) {
            return $this->refusal([400, 'E_BODY', 'The request body must be a JSON object ({} when there is nothing to send).']);
        }

        try {
            return $this->json(200, $this->handle($m[1], get_object_vars($decoded)));
        } catch (\Throwable $e) {
            return $this->json(500, ['ok' => false, 'error' => ['code' => 'E_SERVER', 'message' => Program::name().' ui failed: '.$e->getMessage()]]);
        }
    }

    /**
     * Runs one API call. Objects inside $body should be stdClass (as http() decodes them) so an empty {} stays an object
     * in the plan files it writes; an associative array plan is accepted too.
     *
     * @param  array<string,mixed>  $body
     * @return array<string,mixed> the JSON answer
     */
    public function handle(string $call, array $body): array
    {
        try {
            return match ($call) {
                'session' => $this->session(),
                'catalog' => ['ok' => true, 'catalog' => $this->catalog()],
                'check' => $this->withTemp($this->plan($body), fn (string $file) => ['ok' => true, 'check' => $this->check($file)]),
                'preview' => $this->withTemp($this->plan($body), fn (string $file, string $out) => ['ok' => true, 'preview' => $this->preview($file, $out)]),
                'review' => $this->withTemp($this->plan($body), fn (string $file, string $out) => $this->review($file, $out)),
                'open' => $this->remember($opened = $this->open($body), $opened['path']),
                'save' => $this->remember($saved = $this->save($body), $saved['path']),
                'dest-check' => $this->destCheck($body),
                'dest-make' => $this->destMake($body),
                'run-start' => $this->runStart($body),
                'run-current' => $this->runs()->current(),
                'run-poll' => $this->runs()->poll($body['run'] ?? null, $body['offset'] ?? 0, $this->os),
                'run-log' => $this->runs()->log($body['run'] ?? null),
                'run-cancel' => $this->runs()->cancel($body['run'] ?? null),
                'recent' => ['ok' => true, 'items' => $this->recent()->items($this->paths)],
                'recent-forget' => $this->recentForget($body),
                'runs-old' => (new RunCleanup($this->runs(), $this->now))->old(),
                'runs-clean' => (new RunCleanup($this->runs(), $this->now))->clean(),
                'run-open' => $this->runOpen($body),
                'folders' => ['ok' => true] + $this->paths->folders(is_string($body['path'] ?? null) ? $body['path'] : null, ($body['docs'] ?? false) === true),
                'ai-start' => $this->aiStart($body),
                'ai-watch' => $this->aiWatch($body),
                'pick' => $this->pick($body),
                'doctor' => ['ok' => true, 'doctor' => $this->engine->run(['doctor', '--json'], 40)],
                'skills' => ['ok' => true, 'skills' => $this->engine->run(['install-skills', '--check', '--json'])],
                'skills-install' => ['ok' => true, 'skills' => $this->engine->run(['install-skills', '--json'], 40)],
                'runs-list' => ['ok' => true, 'items' => $this->runs()->history()],
                default => throw new UiError('E_NOT_FOUND', 'Unknown call: '.$call),
            };
        } catch (UiError $e) {
            return ['ok' => false, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]];
        } catch (RunningError $e) {
            return ['ok' => false, 'error' => ['code' => 'E_RUNNING', 'message' => $e->getMessage(), 'run' => $e->run]];
        }
    }

    /**
     * run-start: the saved plan (the open rules) and the destination folder (the save folder rules), then a run folder
     * with a request for kit ui to launch. This server never starts the install itself.
     */
    private function runStart(array $body): array
    {
        $opened = $this->open($body);
        $plan = $opened['plan'];
        $project = $plan->project ?? null;
        if (! is_string($project) || trim($project) === '' || in_array($project, ['.', '..'], true) || preg_match('#[\\\\/:\x00]#', $project)) {
            throw new UiError('E_PLAN', 'The plan has no usable "project" name (a folder name, for example client-app).');
        }
        $destination = $body['destination'] ?? null;
        if (! is_string($destination)) {
            throw new UiError('E_PATH', 'Give "destination": the full path of the folder the project folder is made in.');
        }
        $folder = $this->paths->forProjectFolder($destination);
        if (! self::canWriteIn($folder)) {
            throw new UiError('E_PATH', 'The folder '.$folder.' cannot be written to. Choose a folder you can write to.');
        }
        // The run installs a copy of the plan from its run folder (open already made the document's paths full).


        $started = $this->runs()->create($plan, $opened['path'], $folder, $folder.DIRECTORY_SEPARATOR.$project, ($body['replaceFailed'] ?? false) === true);

        return $this->remember($started, $opened['path']);
    }

    /**
     * dest-check: can a project be made in this folder? The folder exists and may hold a project (the run-start rules), it
     * can be written to, and the project folder is not taken. With a plan that passes its own check ("deep": true), the
     * kit's dry run adds what only it knows: a path too deep for Windows, a target that exists. The answer lists
     * "problems" ([{code, text, fix}]): none means the run may start. It creates nothing (a probe file is made and removed).
     */
    private function destCheck(array $body): array
    {
        $problems = [];
        $add = function (string $code, string $text, string $fix) use (&$problems): void {
            $problems[] = ['code' => $code, 'text' => $text, 'fix' => $fix];
        };
        $dest = $body['destination'] ?? null;
        if (! is_string($dest) || trim($dest) === '') {
            $add('E_DEST', 'No folder is chosen to create the project in.', 'Type the full path of a folder, or press Browse.');

            return ['ok' => true, 'folder' => null, 'target' => null, 'problems' => $problems];
        }
        try {
            $folder = $this->paths->forProjectFolder(trim($dest));
        } catch (UiError $e) {
            if (str_starts_with($e->getMessage(), 'Folder not found: ')) {
                $canMake = $this->makeableParent(trim($dest)) !== null;
                $add('E_DEST', 'The folder '.trim($dest).' does not exist.', $canMake ? 'Press "Create this folder" under Create it in on Project, or choose another folder with Browse.' : 'Make the folder first, or choose another one with Browse.');
                $problems[0]['canMake'] = $canMake;
            } else {
                $add('E_DEST', $e->getMessage(), 'Choose another folder with Browse.');
            }

            return ['ok' => true, 'folder' => null, 'target' => null, 'problems' => $problems];
        }
        if (! self::canWriteIn($folder)) {
            $add('E_DEST', 'The folder '.$folder.' cannot be written to.', 'Choose a folder you can write to, with Browse.');
        }
        $name = is_string($body['project'] ?? null) ? trim($body['project']) : '';
        $target = null;
        $unfinished = false;
        if ($name !== '' && ! in_array($name, ['.', '..'], true) && ! preg_match('#[\\\\/:\x00]#', $name)) {
            $target = $folder.DIRECTORY_SEPARATOR.$name;
            if (file_exists($target)) {
                $unfinished = is_file($target.DIRECTORY_SEPARATOR.'.kit-incomplete');
                if (! $unfinished) {
                    $add('E_DEST_TAKEN', 'A folder named '.$name.' is already in '.$folder.'.', 'Change the project name, or choose another folder.');
                }
            }
        }
        if ($problems === [] && ($body['deep'] ?? false) === true && $target !== null && ($body['plan'] ?? null) !== null) {
            $dry = $this->withTemp($this->plan($body), fn (string $file) => $this->engine->run(
                array_merge(['new', '--plan', $file, '--destination', $folder, '--dry-run', '--json'], $unfinished ? ['--replace-failed'] : []),
                30,
            ));
            if (($dry['ok'] ?? false) !== true) {
                foreach ($dry['errors'] ?? [] as $line) {
                    $line = (string) $line;
                    if (str_contains($line, 'too deep for Windows')) {
                        $add('E_DEST_DEEP', $line, 'Choose a shorter folder, for example C:\\work.');
                    } elseif (str_starts_with($line, 'Target already exists')) {
                        $add('E_DEST_TAKEN', 'A folder named '.$name.' is already in '.$folder.'.', 'Change the project name, or choose another folder.');
                    } else {
                        $add('E_DEST', $line, '');
                    }
                }
            }
        }

        return ['ok' => true, 'folder' => $folder, 'target' => $target, 'problems' => $problems];
    }

    /**
     * The folder the typed path would be made in, when making it is allowed: one new level under a folder that exists and
     * may hold a project (the same rules as the destination itself; a drive root does not). Null otherwise.
     */
    private function makeableParent(string $dest): ?string
    {
        $dest = rtrim(trim($dest), '\\/');
        $name = basename($dest);
        $parent = dirname($dest);
        if ($dest === '' || $name === '' || $parent === $dest || $parent === '.' || file_exists($dest)) {
            return null;
        }
        if (preg_match('#[<>:"|?*\x00-\x1f]#', $name) === 1 || str_starts_with($name, '.') || str_starts_with($name, '$') || preg_match('/[. ]$/', $name) === 1) {
            return null;
        }
        try {
            return $this->paths->forProjectFolder($parent);
        } catch (UiError) {
        }
        // "C:\work": a drive's root cannot hold a project, but one new folder right under it can (the drive must be there).
        $child = $this->paths->rootChild($dest);

        return $child !== null && is_dir($child[0]) ? $child[0] : null;
    }

    /**
     * dest-make: make the one missing folder of "Create it in", only when the person presses the button. The new folder
     * must pass the destination rules too, else it is removed again.
     *
     * @return array<string, mixed>
     */
    private function destMake(array $body): array
    {
        $dest = $body['destination'] ?? null;
        if (! is_string($dest) || trim($dest) === '') {
            throw new UiError('E_PATH', 'No folder is given.');
        }
        $dest = rtrim(trim($dest), '\\/');
        $parent = $this->makeableParent($dest);
        if ($parent === null) {
            throw new UiError('E_PATH', 'This folder cannot be made here: its parent folder must exist and may not be a drive root or a system folder.');
        }
        $target = rtrim($parent, '\\/').DIRECTORY_SEPARATOR.basename($dest);
        if (! @mkdir($target, 0777) && ! is_dir($target)) {
            throw new UiError('E_PATH', 'The folder could not be made. Check that you may write in '.$parent.'.');
        }
        try {
            $folder = $this->paths->forProjectFolder($target);
        } catch (UiError $e) {
            @rmdir($target);
            throw $e;
        }

        return ['ok' => true, 'folder' => $folder];
    }

    /** Whether a file can be made in the folder (a probe file, removed at once): is_writable() is unreliable for folders on Windows. */
    private static function canWriteIn(string $folder): bool
    {
        $probe = rtrim($folder, '\\/').DIRECTORY_SEPARATOR.'.kit-ui-probe-'.bin2hex(random_bytes(4));
        if (@file_put_contents($probe, 'x') === false) {
            return false;
        }
        @unlink($probe);

        return true;
    }

    /** run-open: opens the target of a run that ended done (Opener: folder, vscode, terminal or claude). */
    private function runOpen(array $body): array
    {
        $summary = $this->runs()->summary(is_string($body['run'] ?? null) ? $body['run'] : '');
        if ($summary['state'] !== 'done' || ! is_string($summary['target'])) {
            throw new UiError('E_OPEN', 'Only a project whose install finished can be opened.');
        }

        return (new Opener($this->os))->open($summary['target'], is_string($body['with'] ?? null) ? $body['with'] : '');
    }

    /** How long a plan file must stay unchanged before ai-watch hands it to the page (Claude checks and fixes it after the first write). */
    public const AI_SETTLE = 12;

    /** The folder beside the runs folder that holds the AI watch state and the Claude Code start file. */
    private function aiFolder(): string
    {
        return dirname($this->runs()->root()).DIRECTORY_SEPARATOR.'ai';
    }

    /** The command a person runs, in the document's folder, to write the plan by hand (shown when the page cannot start it). */
    private static function aiCommand(string $doc): string
    {
        return 'claude "/brd-to-plan '.$doc.'"';
    }

    /**
     * ai-start: the client document (PlanPaths::forDocument), then the watch state (the plan files already in its folder
     * and their times), then, unless "launch" is false, Claude Code in a new terminal in the document's folder running
     * /brd-to-plan on it (never in the kit folder: with Composer that folder is replaced at every update). When the page cannot start it (not Windows, no claude command) the answer still has
     * ok true, launched false, the reason and the command to copy; the watch is on either way.
     */
    private function aiStart(array $body): array
    {
        $doc = $this->paths->forDocument(is_string($body['doc'] ?? null) ? $body['doc'] : '');
        $folder = dirname($doc);
        $before = [];
        foreach ($this->planFiles($folder) as $file => $time) {
            $before[basename($file)] = $time;
        }
        $dir = $this->aiFolder();
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true)) {
            throw new UiError('E_FILE', 'Could not create the folder '.$dir);
        }
        $state = ['doc' => $doc, 'folder' => $folder, 'since' => time(), 'before' => (object) $before, 'launched' => false];
        $answer = ['ok' => true, 'doc' => $doc, 'folder' => $folder, 'command' => self::aiCommand($doc), 'cwd' => $folder, 'launched' => false];
        if (($body['launch'] ?? true) !== false) {
            try {
                (new Opener($this->os))->claudeOnDocument($folder, $doc, $dir);
                $answer['launched'] = true;
            } catch (UiError $e) {
                $answer['reason'] = $e->getMessage();
            }
        }
        $state['launched'] = $answer['launched'];
        if (@file_put_contents($dir.DIRECTORY_SEPARATOR.'watch.json', json_encode($state, self::JSON_FILE)."\n") === false) {
            throw new UiError('E_FILE', 'Could not write the watch file in '.$dir);
        }

        return $answer;
    }

    /**
     * ai-watch: the newest *.plan.json in the document's folder that is new or changed since ai-start. state: idle (no
     * watch), waiting (none yet), writing (found, changed less than AI_SETTLE seconds ago, or not valid JSON yet) or
     * ready (with the plan, and inRoots when the open call accepts its path). {"stop": true} ends the watch.
     */
    private function aiWatch(array $body): array
    {
        $file = $this->aiFolder().DIRECTORY_SEPARATOR.'watch.json';
        if (($body['stop'] ?? false) === true) {
            @unlink($file);

            return ['ok' => true, 'state' => 'idle'];
        }
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($state) || ! is_string($state['folder'] ?? null) || ! is_string($state['doc'] ?? null)) {
            return ['ok' => true, 'state' => 'idle'];
        }
        $folder = $this->paths->forProjectFolder($state['folder']);
        $since = (int) ($state['since'] ?? 0);
        $before = is_array($state['before'] ?? null) ? $state['before'] : [];
        // The Claude Code session working on the document (ClaudeLog), remembered once found: its steps go to the page.
        $log = is_string($state['log'] ?? null) && is_file($state['log']) ? $state['log'] : null;
        if ($log === null && ($dir = ClaudeLog::folder($state['folder'], $this->home)) !== null) {
            $log = ClaudeLog::find($dir, $state['doc'], (int) ($state['since'] ?? 0));
            if ($log !== null) {
                $state['log'] = $log;
                @file_put_contents($file, json_encode($state, self::JSON_FILE)."\n");
            }
        }
        $claude = $log !== null ? ClaudeLog::steps($log) : null;
        $base = ['ok' => true, 'doc' => $state['doc'], 'folder' => $folder, 'since' => $since, 'now' => time(), 'command' => self::aiCommand($state['doc']), 'launched' => ($state['launched'] ?? false) === true, 'claude' => $claude];

        $found = null;
        $time = 0;
        foreach ($this->planFiles($folder) as $path => $mtime) {
            $old = $before[basename($path)] ?? null;
            if (($old === null || $mtime !== $old) && $mtime >= $since - 2 && $mtime > $time) {
                [$found, $time] = [$path, $mtime];
            }
        }
        if ($found === null) {
            return $base + ['state' => 'waiting'];
        }
        $base += ['path' => $found, 'changed' => $time];
        if (time() - $time < self::AI_SETTLE) {
            return $base + ['state' => 'writing'];
        }
        $text = filesize($found) <= Guard::MAX_BODY ? @file_get_contents($found) : false;
        $plan = is_string($text) ? json_decode(str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text, false) : null;
        if (! $plan instanceof \stdClass) {
            return $base + ['state' => 'writing'];
        }
        try {
            $this->paths->forOpen($found);
            $inRoots = true;
            $this->recent()->add($found);
        } catch (UiError) {
            $inRoots = false;
        }

        self::fullBrdPaths($plan, dirname($found));

        return $base + ['state' => 'ready', 'plan' => $plan, 'inRoots' => $inRoots];
    }

    /** @return array<string,int> the *.plan.json files right in $folder and their modified times */
    private function planFiles(string $folder): array
    {
        $out = [];
        foreach (@scandir($folder) ?: [] as $name) {
            if (str_ends_with(strtolower($name), '.plan.json') && ! str_starts_with($name, '.')) {
                $full = $folder.DIRECTORY_SEPARATOR.$name;
                clearstatcache(true, $full);
                if (@is_file($full)) {
                    $out[$full] = (int) @filemtime($full);
                }
            }
        }

        return $out;
    }

    /**
     * pick: the Windows Open window (NativePicker) for Browse. kind folder (the Create it in folder, checked as run-start
     * checks it) or doc (the client document, checked as ai-start checks it). Answers path null when cancelled.
     */
    private function pick(array $body): array
    {
        $kind = is_string($body['kind'] ?? null) ? $body['kind'] : '';
        $start = is_string($body['start'] ?? null) ? trim($body['start']) : '';
        $path = (new NativePicker($this->os))->pick($kind, $start, $this->tempRoot);
        if ($path === null) {
            return ['ok' => true, 'path' => null];
        }

        return ['ok' => true, 'path' => $kind === 'folder' ? $this->paths->forProjectFolder($path) : $this->paths->forDocument($path)];
    }

    /** recent-forget: removes the path from the recent list (compared as the list does), then answers as recent. */
    private function recentForget(array $body): array
    {
        $path = $body['path'] ?? null;
        if (! is_string($path) || $path === '') {
            throw new UiError('E_PATH', 'Give "path": the plan path as recent answered it.');
        }
        $this->recent()->forget($path);

        return ['ok' => true, 'items' => $this->recent()->items($this->paths)];
    }

    private function session(): array
    {
        return [
            'ok' => true,
            'kitRoot' => $this->kitRoot,
            'home' => $this->home,
            'roots' => $this->paths->roots(),
            'os' => $this->os,
            'createCommand' => $this->createCommand(),
            // The command works from any folder; null says so (the page shows no "run this in the kit folder").
            'createCommandCwd' => Program::known() ? null : $this->kitRoot,
            'program' => ['name' => Program::name(), 'command' => Program::command()],
            'nativePick' => (new NativePicker($this->os))->available(),
            'defaults' => ['destination' => $this->defaultDestination(), 'planFolder' => $this->defaultPlanFolder()],
        ];
    }

    /**
     * The folder new projects go in by default: the first of home/Projects, home/projects, home/source/repos, then home
     * itself, that exists and passes the run destination rules. Null when none does. Reads only; never creates a folder.
     */
    private function defaultDestination(): ?string
    {
        foreach ($this->homeCandidates(['Projects', 'projects', 'source'.DIRECTORY_SEPARATOR.'repos', '']) as $folder) {
            if (! is_dir($folder)) {
                continue;
            }
            try {
                return $this->paths->forFolder($folder);
            } catch (UiError) {
            }
        }

        return null;
    }

    /**
     * The folder a new plan is saved to by default: home/Documents, then home, when a save of a file inside it would be
     * accepted (the file need not exist). Null when neither is. Reads only.
     */
    private function defaultPlanFolder(): ?string
    {
        foreach ($this->homeCandidates(['Documents', '']) as $folder) {
            $real = is_dir($folder) ? realpath($folder) : false;
            if ($real === false) {
                continue;
            }
            try {
                $this->paths->forSave($folder.DIRECTORY_SEPARATOR.'x.json');
            } catch (UiError) {
                continue;
            }

            return rtrim($real, '\\/');
        }

        return null;
    }

    /**
     * @param  list<string>  $subfolders  '' for home itself
     * @return list<string> the full paths under home; empty when there is no home
     */
    private function homeCandidates(array $subfolders): array
    {
        if ($this->home === null || $this->home === '') {
            return [];
        }
        $home = rtrim($this->home, '\\/');

        return array_map(fn (string $sub) => $sub === '' ? $home : $home.DIRECTORY_SEPARATOR.$sub, $subfolders);
    }

    private function catalog(): array
    {
        return self::objects($this->engine->run(['catalog', '--json']), ['presets']);
    }

    private function check(string $file): array
    {
        return self::checkAnswer($this->engine->run(['plan:check', $file, '--json']));
    }

    private function preview(string $file, string $out): array
    {
        return self::previewAnswer($this->engine->run(['new', '--plan', $file, '--dry-run', '--json', '--destination', $out]));
    }

    /**
     * review: one engine process (`kit ui:review`, hidden) runs the check and, when it is ok, the dry run; the answer is
     * the same as check() then preview() would give.
     */
    private function review(string $file, string $out): array
    {
        $data = $this->engine->run(['ui:review', $file, '--destination', $out]);
        if (! is_array($data['check'] ?? null) || ! array_key_exists('preview', $data) || ! ($data['preview'] === null || is_array($data['preview']))) {
            throw new UiError('E_ENGINE', 'The kit engine answered ui:review without "check" and "preview".');
        }
        $check = self::checkAnswer($data['check']);

        return ['ok' => true, 'check' => $check, 'preview' => ($check['ok'] ?? false) === true && $data['preview'] !== null ? self::previewAnswer($data['preview']) : null];
    }

    private static function checkAnswer(array $data): array
    {
        return self::objects($data, ['addedBy', 'options', 'env']);
    }

    private static function previewAnswer(array $data): array
    {
        foreach (self::PREVIEW_TEMP_KEYS as $key) {
            unset($data[$key]);
        }

        return self::objects($data, ['env']);
    }

    private function open(array $body): array
    {
        $path = $body['path'] ?? null;
        if (! is_string($path)) {
            throw new UiError('E_PATH', 'Give "path": the full path of a .json plan file.');
        }
        $real = $this->paths->forOpen($path);
        if (filesize($real) > Guard::MAX_BODY) {
            throw new UiError('E_FILE', 'The file is over 1 MB; a plan file is much smaller: '.$real);
        }
        $text = file_get_contents($real);
        if ($text === false) {
            throw new UiError('E_FILE', 'Could not read the file: '.$real);
        }
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        try {
            $plan = json_decode($text, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UiError('E_JSON', 'Not valid JSON ('.$e->getMessage().'): '.$real);
        }
        if (! $plan instanceof \stdClass) {
            throw new UiError('E_JSON', 'The file does not hold a JSON object: '.$real);
        }

        self::fullBrdPaths($plan, dirname($real));

        return ['ok' => true, 'path' => $real, 'plan' => $plan];
    }

    /**
     * The client's document (brdFile) and its text (brdText) are named relative to the plan by /brd-to-plan. Once the
     * page has the plan, they become full paths (when the file is there), so the plan can be saved in any folder and the
     * install still copies them into the project's .docs/private/brd/.
     */
    private static function fullBrdPaths(\stdClass $plan, string $planDir): void
    {
        foreach (['brdFile', 'brdText'] as $field) {
            $v = $plan->{$field} ?? null;
            if (is_string($v) && $v !== '' && preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/])#', $v) !== 1) {
                $full = realpath($planDir.DIRECTORY_SEPARATOR.$v);
                if ($full !== false && is_file($full)) {
                    $plan->{$field} = $full;
                }
            }
        }
    }

    private function save(array $body): array
    {
        $plan = $this->plan($body);
        $path = $body['path'] ?? null;
        if (! is_string($path)) {
            throw new UiError('E_PATH', 'Give "path": the full path of the .json plan file to write.');
        }
        $full = $this->paths->forSave($path);
        $text = json_encode($plan, self::JSON_FILE)."\n";

        if (($body['overwrite'] ?? false) === true) {
            $this->replace($full, $text);
        } else {
            $handle = @fopen($full, 'x');
            if ($handle === false) {
                if (file_exists($full)) {
                    throw new UiError('E_EXISTS', 'The file exists already: '.$full.'. Send "overwrite": true to replace it.');
                }
                throw new UiError('E_FILE', 'Could not create the file: '.$full);
            }
            $written = fwrite($handle, $text);
            fclose($handle);
            if ($written !== strlen($text)) {
                @unlink($full);
                throw new UiError('E_FILE', 'Could not write the file: '.$full);
            }
        }

        return ['ok' => true, 'path' => $full, 'command' => str_replace(['{file}', '{dest}'], [$full, $this->defaultDestination() ?? $this->home ?? '.'], $this->createCommand())];
    }

    /** Writes a sibling temp file, then renames it over the target, so a failed write never leaves half a plan. */
    private function replace(string $full, string $text): void
    {
        $tmp = dirname($full).DIRECTORY_SEPARATOR.'.'.basename($full).'.kit-ui-'.bin2hex(random_bytes(4)).'.tmp';
        if (file_put_contents($tmp, $text) !== strlen($text) || ! @rename($tmp, $full)) {
            @unlink($tmp);
            throw new UiError('E_FILE', 'Could not write the file: '.$full);
        }
    }

    /** The plan field as an object. @throws UiError E_PLAN */
    private function plan(array $body): \stdClass
    {
        $plan = $body['plan'] ?? null;
        if ($plan instanceof \stdClass) {
            return $plan;
        }
        if (is_array($plan) && $plan !== [] && ! array_is_list($plan)) {
            return json_decode(json_encode($plan, JSON_THROW_ON_ERROR), false);
        }

        throw new UiError('E_PLAN', 'The "plan" field is missing or not a JSON object.');
    }

    /**
     * Runs $work in a fresh temp folder holding the plan as plan.json and an empty "out" folder, then deletes the
     * folder (the plan holds client text) whatever happens.
     *
     * @template T
     *
     * @param  callable(string, string): T  $work  gets the plan file and the empty folder
     * @return T
     */
    private function withTemp(\stdClass $plan, callable $work): mixed
    {
        $dir = $this->tempRoot.DIRECTORY_SEPARATOR.'kit-ui-'.bin2hex(random_bytes(8));
        if (! @mkdir($dir, 0700) || ! @mkdir($dir.DIRECTORY_SEPARATOR.'out', 0700)) {
            @rmdir($dir);
            throw new UiError('E_ENGINE', 'Could not create a temp folder under '.$this->tempRoot);
        }
        try {
            $file = $dir.DIRECTORY_SEPARATOR.'plan.json';
            file_put_contents($file, json_encode($plan, self::JSON_FILE)."\n");

            return $work($file, $dir.DIRECTORY_SEPARATOR.'out');
        } finally {
            self::removeTree($dir);
        }
    }

    private static function removeTree(string $dir): void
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

    /** Engine JSON decoded as arrays turns {} into []: put these keys back to objects so the page gets the README shapes. */
    private static function objects(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data) && $data[$key] === []) {
                $data[$key] = new \stdClass();
            }
        }

        return $data;
    }

    /** @return list<string> */
    private function securityHeaders(): array
    {
        $lines = [];
        foreach (Guard::SECURITY_HEADERS as $name => $value) {
            $lines[] = $name.': '.$value;
        }

        return $lines;
    }

    /** @param array{0:int,1:string,2:string} $refusal */
    private function refusal(array $refusal): array
    {
        return $this->json($refusal[0], ['ok' => false, 'error' => ['code' => $refusal[1], 'message' => $refusal[2]]]);
    }

    private function json(int $status, array $data): array
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        return ['status' => $status, 'headers' => array_merge($this->securityHeaders(), ['Content-Type: application/json; charset=utf-8']), 'body' => $body];
    }
}
