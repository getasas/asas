<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\Catalog;
use Kit\Catalog\ResolvedModule;
use Kit\KitException;
use Kit\Paths;
use Kit\Plan\Options;
use Kit\Process\Runner;
use Kit\Program;
use Kit\Support\Ps;

/**
 * `kit add`: puts a piece into a project that exists. For a backend module it is the port of the PowerShell module script, the
 * same steps in the same order (files, links, composer, Postman, env keys, test pins, profile, one commit). For the
 * other kinds (ai, docs, tool, mcp) it copies the piece's files, fills their placeholders and rebuilds the JSON
 * files the pieces share. Both records are updated: kit.profile.json and kit.lock.json (in .docs/kit/).
 *
 * Every check runs before anything is written; a refusal is a KitException. After that the steps are sent as
 * events (docs/KIT-EVENTS.md) and the method returns the exit code (0 done, 1 failed, 130 cancelled).
 */
final class Adder
{
    private float $clock;

    /** Runs commands with the events log and the cancel file, as the install does. */
    private readonly Installer $tools;

    /** @var list<string> files kept with the kit's version beside them as .kit-new */
    private array $conflicts = [];

    /** @var list<string> */
    private array $newLinks = [];

    /**
     * @param  callable(string, string=): void  $say  human text: a line and a style (info, step, warn, error, ok)
     */
    public function __construct(
        private readonly string $kitRoot,
        private readonly Events $events,
        private $say,
        private readonly Runner $runner = new Runner(),
    ) {
        $this->clock = microtime(true);
        $this->tools = new Installer($kitRoot, $events, $say, $runner);
    }

    /**
     * @param  list<string>  $names  pieces to add
     * @param  list<string>  $optionArgs  piece.key=value items, for the pieces being added
     * @param  list<string>  $acknowledged  names of legal pieces and ids of legal options the user confirmed
     */
    public function add(string $project, array $names, array $optionArgs, ?string $gateway, array $acknowledged, bool $skipInstall): int
    {
        // ---- checks: nothing is written before they all pass ----
        $state = ProjectState::open($project, $this->runner);
        $catalog = new Catalog(Paths::modulesOptional($this->kitRoot));
        $have = $state->names();

        $requested = [];
        foreach ($names as $n) {
            $n = mb_strtolower(trim($n));
            if ($n === '') {
                continue;
            }
            if (Ps::contains($have, $n)) {
                throw new KitException("'$n' is already installed.");
            }
            $requested[] = $n;
        }
        $optionRequest = self::optionArgs($optionArgs);
        if (Ps::truthy($gateway ?? '')) {
            if (Ps::lookup($optionRequest, 'payments.driver') !== null) {
                throw new KitException('Give --gateway or --option payments.driver=..., not both.');
            }
            $optionRequest['payments.driver'] = (string) $gateway;
            if (! Ps::contains($have, 'payments')) {
                $requested[] = 'payments';
            }
        }
        /** @var list<ResolvedModule> $plan */
        $plan = $catalog->resolve($requested, $have);
        if ($plan === []) {
            throw new KitException('Nothing to install.');
        }
        $planNames = array_map(fn (ResolvedModule $m) => $m->name, $plan);
        $modules = array_values(array_filter($plan, fn (ResolvedModule $m) => $m->isModule()));
        $pieces = array_values(array_filter($plan, fn (ResolvedModule $m) => ! $m->isModule()));
        $backend = $state->backend();

        if ($modules !== []) {
            if (! is_file($backend.DIRECTORY_SEPARATOR.'composer.json')) {
                throw new KitException("No backend/composer.json in {$state->root}");
            }
            if (! $skipInstall && ! is_dir($backend.DIRECTORY_SEPARATOR.'vendor')) {
                throw new KitException('Run composer install in backend/ first (no vendor folder), or add --skip-install.');
            }
        }
        if ($pieces !== []) {
            $state->requireFileHashes('add');
        }
        // Never mix a piece into someone's unfinished work.
        $state->requireCleanTree();

        foreach ($plan as $m) {
            foreach ($m->conflicts as $c) {
                if (Ps::truthy($c) && (Ps::contains($have, $c) || Ps::contains($planNames, $c))) {
                    throw new KitException("E_CONFLICT  '{$m->name}' conflicts with '$c'. Fix: a project has one of the two".(Ps::contains($have, $c) && $catalog->has($c) && $catalog->kind($c) !== 'module' ? " (".Program::command("remove $c")." first)" : ''));
                }
            }
        }
        foreach ($have as $h) {
            foreach ($catalog->has($h) ? Ps::list(Ps::prop($catalog->rawInfo($h), 'conflicts')) : [] as $c) {
                if (Ps::truthy($c) && Ps::contains($planNames, Ps::str($c))) {
                    throw new KitException("E_CONFLICT  '$h' (installed) conflicts with '".Ps::str($c)."'. Fix: a project has one of the two");
                }
            }
        }
        $resolved = Options::resolve($plan, $optionRequest);
        if ($resolved['errors'] !== []) {
            throw new KitException(implode("\n", $resolved['errors']));
        }
        foreach ($plan as $m) {
            if ($m->legal && ! Ps::contains($acknowledged, $m->name)) {
                throw new KitException("E_ACK  '{$m->name}' carries legal or licensing weight and the client must confirm it. Fix: ask the client, then run again with --acknowledge {$m->name}");
            }
            foreach ($m->options as $o) {
                $id = "{$m->name}.".Ps::str($o->key);
                $value = Ps::lookup($resolved['values'], $id);
                if (($o->legal ?? null) === true && $value !== null && ! Ps::eq($value, $o->default) && ! Ps::contains($acknowledged, $id)) {
                    throw new KitException("E_ACK  '$id' = '$value' carries legal or licensing weight and the client must confirm it. Fix: ask the client, then run again with --acknowledge $id");
                }
            }
        }
        foreach ($modules as $m) {
            if ($m->type === 'package' && file_exists($backend.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$m->studly)) {
                throw new KitException("backend/modules/{$m->studly} already exists but is not recorded in {$state->recordName('kit.profile.json')}. Resolve by hand.");
            }
        }
        $warnings = Options::warnings($resolved['values'], [...$have, ...$planNames]);
        $gone = [];
        $allPieces = $state->resolvePieces($catalog, $this->kitRoot, array_map(fn (ResolvedModule $m) => $m->name, $pieces), $gone);
        foreach ($pieces === [] ? [] : $gone as $g) {
            $warnings[] = "W_PIECE_GONE  the kit no longer has the installed piece '$g': its part of the shared JSON files is not in the rebuilt ones";
        }
        $values = PieceFiles::values($state, $allPieces, [...$state->options(), ...$resolved['values']]);

        // ---- the steps ----
        $steps = [];
        foreach ($modules as $m) {
            $label = "Adding module {$m->name} v{$m->version}".($m->type === 'copy-in' ? ' (copy-in)' : '');
            $steps[] = ["module:{$m->name}", $label, fn () => $this->module($state, $m), false];
        }
        foreach ($pieces as $m) {
            $steps[] = ["piece:{$m->name}", "Adding {$m->name} v{$m->version}", fn () => $this->piece($state, $catalog, $m, $values), false];
        }
        if ($modules !== []) {
            $steps[] = ['links', 'Adding links between modules', fn () => $this->links($state, $catalog, $planNames, $values), false];
        }
        if ($pieces !== []) {
            $steps[] = ['merge', 'Building the files the pieces share', fn () => $this->merge($state, $allPieces, $values), false];
        }
        if ($modules !== []) {
            $steps[] = ['packages', 'Registering package modules with composer (one resolve for all)', fn () => $this->packages($modules, $backend), true];
            $steps[] = ['postman', 'Generating the Postman collection from the real routes', fn () => $this->postman($state, $backend), true];
            $steps[] = ['env', 'Writing the env keys and test pins of the new modules', fn () => $this->environment($state, $modules, $backend, $resolved['env']), false];
        }
        $steps[] = ['records', 'Recording the new pieces and options', fn () => $this->records($state, $plan, $resolved['values']), false];
        $message = $pieces === [] ? 'feat(modules): add '.implode(', ', $planNames).' from Asas' : 'feat(kit): add '.implode(', ', $planNames);
        $steps[] = ['git', 'Committing', fn () => $state->commit($message, fn (array $command, string $cwd) => $this->tools->run($command, $cwd)), false];

        $this->events->start(array_map(fn ($s) => ['id' => $s[0], 'label' => $s[1]], $steps), [
            'title' => 'Adding '.implode(', ', $planNames),
            'kit' => ['version' => PieceFiles::kitVersion($this->kitRoot), 'commit' => PieceFiles::kitCommit($this->kitRoot, $this->runner), ...$this->tools->kitTags()],
            'project' => (string) ($state->lock['project'] ?? basename($state->root)),
            'target' => $state->root,
        ]);
        foreach ($warnings as $w) {
            $this->say($w, 'warn');
            $this->events->warn($w);
        }

        $undo = PieceFiles::UNDO;
        try {
            foreach ($steps as [$id, $label, $run, $installOnly]) {
                $this->events->tick();
                if ($id === 'git') {
                    $this->events->stopCancels();
                }
                $this->events->stepStart($id, $label);
                if ($installOnly && $skipInstall) {
                    $this->events->stepDone($id, $label, 'skipped');

                    continue;
                }
                $this->step($label);
                $run();
                $this->events->stepDone($id, $label);
            }
        } catch (Cancelled) {
            $this->say("Cancelled. $undo", 'warn');
            $this->events->finish('cancelled', "Cancelled on request. $undo", ['target' => $state->root, 'kept' => true]);

            return 130;
        } catch (\Throwable $e) {
            $code = $e instanceof StepFailed ? $e->errorCode : ($e instanceof KitException ? 'E_STEP' : 'E_INTERNAL');
            $this->say($e->getMessage(), 'error');
            $this->say($undo, 'error');
            $this->events->finish('error', $e->getMessage(), ['target' => $state->root, 'kept' => true, 'log' => $this->events->logFile()], $code);

            return 1;
        }

        $next = $this->next($state, $modules, $pieces);
        $this->events->finish('done', 'Added: '.implode(', ', $planNames), [
            'target' => $state->root,
            'seconds' => round(microtime(true) - $this->clock, 1),
            'added' => array_map(fn (ResolvedModule $m) => ['name' => $m->name, 'kind' => $m->kind, 'version' => $m->version], $plan),
            'links' => $this->newLinks,
            'kitNew' => $this->conflicts,
            'next' => $next,
        ]);
        $this->say('');
        $this->say('Added: '.implode(', ', $planNames), 'ok');
        foreach ($this->conflicts as $rel) {
            $this->say("Kept your $rel; the kit's version is beside it as $rel".PieceFiles::NEW_SUFFIX.'. Merge it by hand, then delete it.', 'warn');
        }
        if ($next !== []) {
            $this->say($modules !== [] ? 'Next (not run for you, it touches the database):' : 'Next:');
            foreach ($next as $line) {
                $this->say('  '.$line);
            }
        }

        return 0;
    }

    private function module(ProjectState $state, ResolvedModule $m): void
    {
        // The module's guide goes to .docs/modules/ only when the project has that docs piece (as `kit new`).
        $docs = is_dir($state->path($state->docsDir().'/modules')) ? $state->path($state->docsDir().'/modules') : '';
        try {
            ModuleFiles::install($state->backend(), $m, $docs, fn () => $this->events->tick());
        } catch (KitException $e) {
            throw new StepFailed($e->getMessage());
        }
        $doc = $docs.DIRECTORY_SEPARATOR.$m->name.'.md';
        if ($docs !== '' && is_file($doc)) {
            Handover::optimizeModuleDoc($doc);
        }
    }

    /** @param array<string,string> $values */
    private function piece(ProjectState $state, Catalog $catalog, ResolvedModule $m, array $values): void
    {
        foreach (PieceFiles::sources($this->kitRoot, $m) as $rel => $source) {
            // A phpunit file gets the test pins of the modules already installed, as it would at the start.
            $outcome = PieceFiles::place($state, $rel, PieceFiles::content($state, $catalog, $source, $rel, $values), $m->name);
            if ($outcome === 'conflict') {
                $this->conflicts[] = $rel;
            }
        }
    }

    /**
     * Links between the new modules and the installed ones (either side may be the new one). Then the placeholders
     * of every file the modules and links added: the files git sees as new (the tree was clean before).
     *
     * @param  list<string>  $planNames
     * @param  array<string,string>  $values
     */
    private function links(ProjectState $state, Catalog $catalog, array $planNames, array $values): void
    {
        try {
            $this->newLinks = ModuleFiles::links($state->backend(), $catalog, [...$state->moduleNames(), ...$planNames], $state->links());
        } catch (KitException $e) {
            throw new StepFailed($e->getMessage());
        }
        foreach ($this->newLinks as $l) {
            $this->step("Adding link $l");
        }
        [$code, $lines] = $this->runner->capture([$this->runner->findGit() ?? 'git', '-c', 'core.quotepath=false', 'ls-files', '--others', '--exclude-standard', '--', 'backend', $state->docsDir().'/modules'], $state->root);
        foreach ($code === 0 ? $lines : [] as $rel) {
            $rel = trim($rel);
            $path = $state->path($rel);
            if ($rel === '' || ! PieceFiles::isText($rel) || ! is_file($path)) {
                continue;
            }
            $text = Fs::read($path);
            if (str_contains($text, '{{') && ($filled = strtr($text, $values)) !== $text) {
                Fs::write($path, $filled);
            }
        }
    }

    /**
     * @param  list<ResolvedModule>  $allPieces
     * @param  array<string,string>  $values
     */
    private function merge(ProjectState $state, array $allPieces, array $values): void
    {
        try {
            foreach (PieceFiles::rebuildShared($state, $allPieces, $values) as $rel => $outcome) {
                if ($outcome !== 'same' && $outcome !== 'kept') {
                    $this->step("Building $rel");
                }
                if ($outcome === 'conflict') {
                    $this->conflicts[] = $rel;
                }
            }
        } catch (KitException $e) {
            throw new StepFailed($e->getMessage());
        }
    }

    /** @param list<ResolvedModule> $modules */
    private function packages(array $modules, string $backend): void
    {
        $composer = $this->tools->composerExe();
        $packages = array_values(array_filter($modules, fn (ResolvedModule $m) => $m->type === 'package'));
        foreach ($packages as $m) {
            $repo = '{"type":"path","url":"modules/'.$m->studly.'","options":{"symlink":true}}';
            $this->tools->run([$composer, 'config', "repositories.{$m->name}", $repo, '--json'], $backend);
        }
        if ($packages !== []) {
            $this->tools->run([$composer, 'require', ...array_map(fn ($m) => "kit/{$m->name}:@dev", $packages), '--no-interaction'], $backend);
        }
        foreach ($packages as $m) {
            $dir = $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'kit'.DIRECTORY_SEPARATOR.$m->name;
            if (! file_exists($dir) && ! Fs::isLink($dir)) {
                throw new StepFailed("Module {$m->name} was not installed by composer (vendor/kit/{$m->name} missing). See the composer output above.");
            }
        }
        // Copy-in files and links add classes to the app or to an installed module; refresh the class map.
        if (count($packages) < count($modules) || $this->newLinks !== []) {
            $this->tools->run([$composer, 'dump-autoload'], $backend);
        }
    }

    /** Regenerates the Postman collection so it matches the routes the new module adds. */
    private function postman(ProjectState $state, string $backend): void
    {
        $command = [PHP_BINARY, 'artisan', 'postman:generate'];
        // `kit new` names the collection after the project; write the same file again, not a second one.
        $project = (string) ($state->lock['project'] ?? '');
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $project), '-').'.postman_collection.json';
        $docs = $state->docsDir();
        if ($project !== '' && is_file(dirname($backend).DIRECTORY_SEPARATOR.$docs.DIRECTORY_SEPARATOR.$name)) {
            $command = [...$command, "--output=../$docs/$name", "--name=$project API"];
        }
        try {
            $this->tools->run($command, $backend);
        } catch (StepFailed $e) {
            $this->say('WARNING: Postman collection not regenerated: '.$e->getMessage(), 'warn');
            $this->events->warn('Postman collection not regenerated: '.$e->getMessage(), 'W_POSTMAN');
        }
    }

    /**
     * Module env keys (only the missing ones) in .env and .env.example, then the test pins.
     *
     * @param  list<ResolvedModule>  $modules
     * @param  array<string,string>  $env
     */
    private function environment(ProjectState $state, array $modules, string $backend, array $env): void
    {
        foreach ($modules as $m) {
            ModuleFiles::env($backend, $m, $env);
        }
        // A phpunit file a piece owns and nobody edited: the pins are the kit's own change, so its recorded hash
        // follows (else `kit status` would call it edited and `kit update` would see a conflict).
        $untouched = array_values(array_filter(PieceFiles::PINNED, fn ($rel) => isset($state->files()[$rel]) && PieceFiles::hashFile($state->path($rel)) === $state->files()[$rel]['sha256']));
        foreach ($modules as $m) {
            ModuleFiles::testPins($backend, $m);
        }
        foreach ($untouched as $rel) {
            $state->setFile($rel, (string) $state->files()[$rel]['piece'], (string) PieceFiles::hashFile($state->path($rel)));
        }
    }

    /**
     * @param  list<ResolvedModule>  $plan
     * @param  array<string,string>  $values  option id => value, of the pieces being added
     */
    private function records(ProjectState $state, array $plan, array $values): void
    {
        $profile = $state->profile;
        $modules = array_values(array_filter($plan, fn (ResolvedModule $m) => $m->isModule()));
        $pieces = array_values(array_filter($plan, fn (ResolvedModule $m) => ! $m->isModule()));
        $isModuleOption = function (string $id) use ($modules): bool {
            $owner = mb_strtolower(explode('.', $id)[0]);

            return array_filter($modules, fn (ResolvedModule $m) => mb_strtolower($m->name) === $owner) !== [];
        };
        $merge = function (string $field, bool $forModules) use ($profile, $values, $isModuleOption): \stdClass {
            $current = Ps::prop($profile, $field);
            $merged = $current instanceof \stdClass ? get_object_vars($current) : [];
            foreach ($values as $id => $value) {
                if ($isModuleOption((string) $id) === $forModules) {
                    $merged[(string) $id] = $value;
                }
            }

            return (object) $merged;
        };

        if ($modules !== []) {
            // As the PowerShell module script (Add-Member -Force): the three properties move to the end, in this order.
            $moved = [
                'modules' => [...Ps::list(Ps::prop($profile, 'modules')), ...array_map(fn (ResolvedModule $m) => (object) ['name' => $m->name, 'version' => $m->version], $modules)],
                'links' => [...$state->links(), ...$this->newLinks],
                'moduleOptions' => $merge('moduleOptions', true),
            ];
            foreach ($moved as $k => $v) {
                unset($profile->$k);
                $profile->$k = $v;
            }
            $state->lock['modules'] = [...(is_array($state->lock['modules'] ?? null) ? $state->lock['modules'] : []), ...array_map(fn (ResolvedModule $m) => ['name' => $m->name, 'version' => $m->version, 'type' => $m->type], $modules)];
            $state->lock['links'] = $moved['links'];
        }
        if ($pieces !== []) {
            $profile->pieces = [...Ps::list(Ps::prop($profile, 'pieces')), ...array_map(fn (ResolvedModule $m) => (object) ['name' => $m->name, 'kind' => $m->kind, 'version' => $m->version], $pieces)];
            $profile->pieceOptions = $merge('pieceOptions', false);
            $state->lock['pieces'] = [...(is_array($state->lock['pieces'] ?? null) ? $state->lock['pieces'] : []), ...array_map(fn (ResolvedModule $m) => ['name' => $m->name, 'kind' => $m->kind, 'version' => $m->version], $pieces)];
        }
        $state->lock['options'] = [...(is_array($state->lock['options'] ?? null) ? $state->lock['options'] : []), ...$values];
        $state->save();
    }

    /**
     * What the developer does next; nothing here is run by the kit.
     *
     * @param  list<ResolvedModule>  $modules
     * @param  list<ResolvedModule>  $pieces
     * @return list<string>
     */
    private function next(ProjectState $state, array $modules, array $pieces): array
    {
        $next = [];
        if ($modules !== []) {
            if (array_filter($modules, fn (ResolvedModule $m) => $m->needsJwt) !== []) {
                $next[] = 'cd backend; php artisan jwt:secret';
            }
            $sync = is_file($state->path('backend/app/Console/Commands/PermissionsSyncCommand.php'));
            $next[] = 'cd backend; php artisan migrate'.($sync ? '; php artisan permissions:sync' : '');
            if (is_dir($state->path($state->docsDir().'/modules'))) {
                $next[] = 'Read '.$state->docsDir()."/modules/<name>.md for the module's settings.";
            }
        }
        foreach ($pieces as $m) {
            foreach ($m->machine as $program) {
                $next[] = "{$m->name} needs $program on this machine.";
            }
            foreach ($m->secrets as $secret) {
                $next[] = "{$m->name} needs a value for $secret (set on the machine, never committed).";
            }
        }

        return $next;
    }

    /**
     * Port of ConvertFrom-KitOptionArgs: piece.key=value items into id => value; ids ignore case and keep their
     * first spelling.
     *
     * @param  list<string>  $items
     * @return array<string,string>
     */
    public static function optionArgs(array $items): array
    {
        $table = [];
        foreach ($items as $item) {
            if (! Ps::truthy($item)) {
                continue;
            }
            if (preg_match('/^([^=]+)=(.*)$/s', $item, $m) !== 1) {
                throw new KitException("--option must look like piece.key=value: '$item'");
            }
            $key = trim($m[1]);
            $existing = null;
            foreach (array_keys($table) as $k) {
                if (mb_strtolower((string) $k) === mb_strtolower($key)) {
                    $existing = $k;
                }
            }
            $table[$existing ?? $key] = trim($m[2]);
        }

        return $table;
    }

    private function step(string $text): void
    {
        $this->say(sprintf('==> [%4ds] %s', (int) round(microtime(true) - $this->clock), $text), 'step');
    }

    private function say(string $line, string $style = 'info'): void
    {
        ($this->say)($line, $style);
    }
}
