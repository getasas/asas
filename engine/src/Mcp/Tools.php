<?php

declare(strict_types=1);

namespace Kit\Mcp;

use Kit\KitException;
use Kit\Program;
use Kit\Support\Json;
use Kit\Wizard\RunBusy;
use Kit\Wizard\RunFolder;
use Kit\Wizard\RunHandle;
use KitUi\PlanPaths;
use KitUi\Runs;
use KitUi\UiError;

// The page's path rules and run folders (web/server) are shared with kit ui and the wizard.
foreach (['PlanPaths.php', 'Runs.php'] as $file) {
    if (is_file(dirname(__DIR__, 3).'/web/server/'.$file)) {
        require_once dirname(__DIR__, 3).'/web/server/'.$file;
    }
}

/**
 * The tools of `kit mcp`. Each one wraps engine code and holds no rule of its own: catalog, plan_check and preview run
 * the engine's --json commands (EngineBridge); create, run_status and run_cancel use the run folder, lock and NDJSON
 * events of kit ui and the wizard (KitUi\Runs, Kit\Wizard\RunFolder). Paths pass the page's rules (KitUi\PlanPaths)
 * against the --allow folders only.
 *
 * What it never does: push or change a remote (no tool reaches git), and write a plan (so it cannot add an
 * "acknowledged" key), and create with a plan sent inline that carries an "acknowledged" list (the agent would be the
 * one confirming; a plan file a person saved is the only way). A plan the engine refuses (E_ACK and every other refusal)
 * starts no run.
 */
final class Tools
{
    /** A plan file is much smaller; the page's limit (KitUi\Guard::MAX_BODY). */
    public const MAX_PLAN = 1048576;

    private const READ_ONLY = ['readOnlyHint' => true, 'openWorldHint' => false];

    /** @var array<string,RunHandle> runs started here that have not ended yet */
    private array $handles = [];

    /**
     * @param  bool  $hasRoots  whether any --allow folder was given (without one, every path is refused)
     * @param  string  $os  windows, mac or linux (for the open commands of a finished run)
     * @param  \Closure(string): void  $log
     */
    public function __construct(
        private readonly EngineBridge $engine,
        private readonly PlanPaths $paths,
        private readonly bool $hasRoots,
        private readonly RunFolder $runFolder,
        private readonly Runs $runs,
        private readonly string $os,
        private readonly \Closure $log,
        private readonly ?string $tempRoot = null,
    ) {
    }

    /** @return list<array<string,mixed>> the Tool objects of tools/list, in a fixed order */
    public function definitions(): array
    {
        $plan = [
            'plan' => ['type' => 'string', 'description' => 'The plan as JSON text (the plan file format, "kitPlan": 1). Give this or "path", not both.'],
            'path' => ['type' => 'string', 'description' => 'Full path of a .json plan file inside an allowed folder. Give this or "plan", not both.'],
        ];
        $run = ['type' => 'string', 'description' => 'The run id that create answered (YYYYMMDD-HHMMSS-xxxxxxxx).'];

        return [
            [
                'name' => 'catalog',
                'title' => 'Kit catalog',
                'description' => 'Lists what Asas can install: modules and pieces with their options, defaults, dependencies, conflicts and legal marks, and the presets. Same data as `'.Program::name().' catalog --json`. Read it before writing a plan.',
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false],
                'annotations' => self::READ_ONLY,
            ],
            [
                'name' => 'plan_check',
                'title' => 'Check a plan',
                'description' => 'Checks a plan against the catalog. Same data as `'.Program::name().' plan:check --json`: ok, errors and warnings (each "CODE  text. Fix: ..."), the resolved modules and options. Creates nothing. This server never edits a plan: an E_ACK error means the client must confirm a legal item in writing and a person adds it to "acknowledged".',
                'inputSchema' => ['type' => 'object', 'properties' => $plan, 'additionalProperties' => false],
                'annotations' => self::READ_ONLY,
            ],
            [
                'name' => 'preview',
                'title' => 'Preview a project',
                'description' => 'Shows what a plan would install and why: modules, what is left out, options, environment keys, what the client must provide, warnings. Same data as `'.Program::name().' new --plan <file> --dry-run --json`. Creates nothing. A refused plan answers { ok: false, errors, warnings }.',
                'inputSchema' => ['type' => 'object', 'properties' => $plan + [
                    'destination' => ['type' => 'string', 'description' => 'Optional. Full path of the allowed folder the project folder would be made in; then the answer also checks and names the target folder.'],
                ], 'additionalProperties' => false],
                'annotations' => self::READ_ONLY,
            ],
            [
                'name' => 'create',
                'title' => 'Create the project',
                'description' => 'Starts the install of a plan as a detached run (`'.Program::name().' new --plan`) and answers at once with a run id. The plan is checked first exactly as the command line checks it: a refused plan (for example E_ACK) starts nothing and answers the errors. A plan sent as "plan" must have no "acknowledged" list (E_ACK_INLINE): this server never confirms a legal item, so the user saves the plan file, confirms the item there, and create is called with "path". One run at a time (E_RUNNING names the live run). The install takes minutes: poll run_status with the run id. Nothing is pushed and no remote is set.',
                'inputSchema' => ['type' => 'object', 'properties' => $plan + [
                    'destination' => ['type' => 'string', 'description' => 'Full path of an existing allowed folder. The project folder <destination>/<project> is made in it.'],
                    'replace_failed' => ['type' => 'boolean', 'description' => 'Delete the target first when it is an unfinished install (it holds the .kit-incomplete marker). Default false. A finished project is never deleted.'],
                ], 'required' => ['destination'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => true],
            ],
            [
                'name' => 'run_status',
                'title' => 'Progress of a run',
                'description' => 'The state of a run (starting, running, cancelling, done, error, cancelled, lost) and its progress events since a cursor. Send "cursor": 0 first, then the "cursor" of the last answer. Stop polling when the state is done, error, cancelled or lost. Without "run": the live run and the last run, if any.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'run' => $run,
                    'cursor' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Where to read the events from: 0 at first, then the "cursor" of the last answer.'],
                ], 'additionalProperties' => false],
                'annotations' => self::READ_ONLY,
            ],
            [
                'name' => 'run_cancel',
                'title' => 'Cancel a run',
                'description' => 'Asks a live run to stop. The install stops at its current step and keeps the unfinished folder with a marker; keep polling run_status until the state is cancelled. A run that has ended is left as it is.',
                'inputSchema' => ['type' => 'object', 'properties' => ['run' => $run], 'required' => ['run'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
        ];
    }

    public function has(string $name): bool
    {
        return in_array($name, array_column($this->definitions(), 'name'), true);
    }

    /**
     * Runs one tool.
     *
     * @return array{0:mixed, 1:bool} the data (a JSON object) and whether the call ended in an error
     */
    public function call(string $name, \stdClass $args): array
    {
        $this->tick();
        try {
            return match ($name) {
                'catalog' => [$this->engine->json(['command' => 'catalog', '--json' => true]), false],
                'plan_check' => [$this->planCheck($args), false],
                'preview' => [$this->preview($args), false],
                'create' => $this->create($args),
                'run_status' => [$this->runStatus($args), false],
                'run_cancel' => [$this->runs->cancel(self::text($args, 'run', true)), false],
                default => throw new ToolError('E_TOOL', 'Unknown tool: '.$name),
            };
        } catch (ToolError $e) {
            return [self::failure($e->errorCode, $e->getMessage(), $e->extra), true];
        } catch (UiError $e) {
            return [self::failure($e->errorCode, str_replace(
                ['Start '.Program::name().' ui with --allow', 'as '.Program::name().' ui answered it'],
                ['Start '.Program::name().' mcp with --allow', 'as create answered it'],
                $e->getMessage(),
            )), true];
        } catch (KitException $e) {
            return [self::failure('E_ENGINE', $e->getMessage()), true];
        } catch (\Throwable $e) {
            ($this->log)('tool '.$name.' failed: '.$e::class.': '.$e->getMessage().' at '.$e->getFile().':'.$e->getLine());

            return [self::failure('E_SERVER', Program::name().' mcp failed: '.$e->getMessage()), true];
        }
    }

    /**
     * Looks at the runs started here: a run whose process has ended gets its exit.json and gives the lock back
     * (RunHandle::alive does both), as the wizard does while it watches.
     */
    public function tick(): void
    {
        foreach ($this->handles as $run => $handle) {
            if (! $handle->alive()) {
                unset($this->handles[$run]);
            }
        }
    }

    private function planCheck(\stdClass $args): \stdClass
    {
        return $this->withPlan($args, function (string $file, bool $temp): \stdClass {
            $data = $this->engine->json(['command' => 'plan:check', 'file' => $file, '--json' => true]);

            return $temp ? self::scrub($data, $file, '<plan>') : $data;
        });
    }

    private function preview(\stdClass $args): \stdClass
    {
        $given = self::text($args, 'destination', false);
        $destination = $given === null ? null : $this->folder($given);

        return $this->withPlan($args, function (string $file, bool $temp, string $out) use ($destination): \stdClass {
            $data = $this->engine->json([
                'command' => 'new', '--plan' => $file, '--dry-run' => true, '--json' => true, '--destination' => $destination ?? $out,
            ]);
            // Keys that name a temp path mean nothing to the caller (the page drops them too).
            if ($destination === null) {
                unset($data->destination, $data->target);
                $data = self::scrub($data, $out, '<destination>');
            }
            if ($temp) {
                unset($data->plan);
                $data = self::scrub($data, $file, '<plan>');
            }

            return $data;
        });
    }

    /** @return array{0:mixed, 1:bool} */
    private function create(\stdClass $args): array
    {
        $destination = $this->folder((string) self::text($args, 'destination', true));
        $replace = ($args->replace_failed ?? false) === true;
        $this->refuseInlineAcknowledged($args->plan ?? null);

        return $this->withPlan($args, function (string $file, bool $temp, string $out, string $text, ?string $real) use ($destination, $replace): array {
            // The command line's own checks, on the real destination: what `kit new --plan` refuses is refused here
            // with the same errors, before any run folder exists.
            $dry = ['command' => 'new', '--plan' => $file, '--dry-run' => true, '--json' => true, '--destination' => $destination];
            if ($replace) {
                $dry['--replace-failed'] = true;
            }
            $checked = $this->engine->json($dry);
            if ($temp) {
                unset($checked->plan);
                $checked = self::scrub($checked, $file, '<plan>');
            }
            if (($checked->ok ?? false) !== true) {
                return [$checked, true];
            }
            $target = $checked->target ?? null;
            $plan = Json::decode($text);
            if (! is_string($target) || $target === '' || ! $plan instanceof \stdClass) {
                throw new ToolError('E_ENGINE', 'The engine accepted the plan but named no target folder.');
            }

            try {
                $handle = $this->runFolder->start($plan, $real ?? '', $destination, $target, $replace);
            } catch (RunBusy $e) {
                throw new ToolError('E_RUNNING', 'A project is being created already (run '.$e->run.'). Wait for it to end, or cancel it.', ['run' => $e->run]);
            } catch (\RuntimeException $e) {
                throw new ToolError('E_FILE', $e->getMessage());
            }
            self::markFace($handle->dir);
            $this->handles[$handle->run] = $handle;
            ($this->log)('started run '.$handle->run.' for '.$target);

            return [[
                'ok' => true,
                'run' => $handle->run,
                'state' => $handle->state(),
                'target' => $target,
                'runDir' => $handle->dir,
                'log' => $handle->logFile,
                'warnings' => $checked->warnings ?? [],
                'next' => 'Call run_status with this run id and cursor 0, then with the cursor of each answer, until the state is done, error, cancelled or lost.',
            ], false];
        });
    }

    /**
     * A plan sent inline comes from the calling agent, so its "acknowledged" list would be the agent confirming a legal
     * item. create takes that list from a plan file only: a person saved it. The text is read as the engine reads it
     * (Json::decode); a plan that is not JSON goes on to the engine, which answers E_PLAN_JSON.
     *
     * @throws ToolError E_ACK_INLINE
     */
    private function refuseInlineAcknowledged(mixed $plan): void
    {
        if ($plan === null) {
            return;
        }
        if (is_string($plan)) {
            try {
                $plan = Json::decode($plan);
            } catch (KitException) {
                return;
            }
        }
        if (is_array($plan)) {
            $acknowledged = $plan['acknowledged'] ?? null;
        } elseif ($plan instanceof \stdClass) {
            $acknowledged = $plan->acknowledged ?? null;
        } else {
            return;
        }
        if ($acknowledged instanceof \stdClass) {
            $acknowledged = get_object_vars($acknowledged);
        }
        if (is_array($acknowledged) && $acknowledged !== []) {
            throw new ToolError('E_ACK_INLINE', 'create does not take "acknowledged" in a plan sent as "plan": this server never confirms a legal item. Ask the user to save the plan as a .json file in an allowed folder and to confirm each legal item in that file ("acknowledged"), then call create with "path" (the full path of that file).');
        }
    }

    private function runStatus(\stdClass $args): array
    {
        $run = self::text($args, 'run', false);
        if ($run === null) {
            return $this->runs->current();
        }
        $cursor = $args->cursor ?? 0;
        if (is_float($cursor) && floor($cursor) === $cursor) {
            $cursor = (int) $cursor;
        }
        if (! is_int($cursor) || $cursor < 0) {
            throw new ToolError('E_INPUT', 'Give "cursor": 0 at first, then the "cursor" of the last answer.');
        }
        $status = $this->runs->poll($run, $cursor, $this->os);
        $status['cursor'] = $status['offset'];

        return $status;
    }

    /**
     * Gives $work the plan as a file the engine can read: the file itself for "path" (the page's open rules), a temp
     * copy of the text for "plan" (deleted afterwards, it holds client text). The text goes to the engine as it came,
     * so a plan that is not JSON is answered by the engine (E_PLAN_JSON).
     *
     * @template T
     *
     * @param  callable(string, bool, string, string, ?string): T  $work  the plan file, whether it is a temp copy, an
     *                                                                    empty temp folder, the plan text, the real path of "path"
     * @return T
     */
    private function withPlan(\stdClass $args, callable $work): mixed
    {
        $plan = $args->plan ?? null;
        $path = self::text($args, 'path', false);
        if (($plan === null) === ($path === null)) {
            throw new ToolError('E_INPUT', 'Give "plan" (the plan as JSON text) or "path" (the full path of a .json plan file), one of the two.');
        }

        $real = null;
        if ($path !== null) {
            $this->needRoots();
            $real = $this->paths->forOpen($path);
            if (filesize($real) > self::MAX_PLAN) {
                throw new UiError('E_FILE', 'The file is over 1 MB; a plan file is much smaller: '.$real);
            }
            $text = file_get_contents($real);
            if ($text === false) {
                throw new UiError('E_FILE', 'Could not read the file: '.$real);
            }
        } else {
            // An agent may send the plan as an object instead of text: it is the same plan.
            $text = is_string($plan) ? $plan : json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (strlen($text) > self::MAX_PLAN) {
                throw new ToolError('E_INPUT', 'The plan is over 1 MB; a plan is much smaller.');
            }
        }

        $dir = rtrim($this->tempRoot ?? sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'kit-mcp-'.bin2hex(random_bytes(8));
        $out = $dir.DIRECTORY_SEPARATOR.'out';
        if (! @mkdir($dir, 0700) || ! @mkdir($out, 0700)) {
            @rmdir($dir);
            throw new ToolError('E_ENGINE', 'Could not create a temp folder: '.$dir);
        }
        try {
            $file = $real;
            if ($file === null) {
                $file = $dir.DIRECTORY_SEPARATOR.'plan.json';
                if (file_put_contents($file, $text) !== strlen($text)) {
                    throw new ToolError('E_ENGINE', 'Could not write the temp plan: '.$file);
                }
            }

            return $work($file, $real === null, $out, $text, $real);
        } finally {
            Runs::removeTree($dir);
        }
    }

    /** The resolved folder a project may be made in (the page's run destination rules). */
    private function folder(string $path): string
    {
        $this->needRoots();

        return $this->paths->forFolder($path);
    }

    private function needRoots(): void
    {
        if (! $this->hasRoots) {
            throw new ToolError('E_PATH', 'No folder is allowed: '.Program::name().' mcp was started without --allow. Ask the user to start it with --allow <folder> for each folder it may read plans from and create projects in.');
        }
    }

    /** run.json of a run started here says "face": "mcp" (RunFolder writes the wizard's). Never fails the call. */
    private static function markFace(string $dir): void
    {
        $file = $dir.DIRECTORY_SEPARATOR.'run.json';
        $meta = Runs::readJson($file);
        if ($meta === null) {
            return;
        }
        $meta['face'] = 'mcp';
        $tmp = $file.'.tmp';
        $text = json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
        if (@file_put_contents($tmp, $text) !== strlen($text) || ! @rename($tmp, $file)) {
            @unlink($tmp);
        }
    }

    /** A text argument. @throws ToolError E_INPUT when it is required and missing, or not text */
    private static function text(\stdClass $args, string $name, bool $required): ?string
    {
        $value = $args->{$name} ?? null;
        if ($value === null && ! $required) {
            return null;
        }
        if (! is_string($value) || $value === '') {
            throw new ToolError('E_INPUT', 'Give "'.$name.'" as text.');
        }

        return $value;
    }

    /** @param array<string,mixed> $extra */
    private static function failure(string $code, string $message, array $extra = []): array
    {
        return ['ok' => false, 'error' => ['code' => $code, 'message' => $message] + $extra];
    }

    /** Replaces a temp path in every text of the data. */
    private static function scrub(mixed $data, string $needle, string $with): mixed
    {
        if (is_string($data)) {
            return str_replace($needle, $with, $data);
        }
        if (is_array($data)) {
            return array_map(fn ($value) => self::scrub($value, $needle, $with), $data);
        }
        if ($data instanceof \stdClass) {
            foreach (get_object_vars($data) as $key => $value) {
                $data->{$key} = self::scrub($value, $needle, $with);
            }
        }

        return $data;
    }
}
