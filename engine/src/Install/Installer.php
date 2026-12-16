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
use Kit\Project\PreparedProject;
use Kit\Support\Json;
use Kit\Support\LocalDate;
use Kit\Support\Ps;
use Symfony\Component\Process\Process;

/**
 * The real install of `kit new`: port of the PowerShell installer from line 159 on, the same files in the same order, every
 * step sent as events (docs/KIT-EVENTS.md). Differences from the script, all on purpose: kit.lock.json is written,
 * the folder carries a .kit-incomplete marker until the end, and a cancel file is honoured.
 */
final class Installer
{
    public const MARKER = '.kit-incomplete';

    /** Text files whose placeholders are filled (the PowerShell installer $textExt). */
    public const TEXT_EXT = ['md', 'json', 'mdc', 'ps1', 'yml', 'yaml', 'txt', 'example', 'sh', 'conf'];

    /** The extra first-run step of the done event when demo-data is installed. */
    public const DEMO_DATA_STEP = 'Demo accounts: after `php artisan migrate --seed`, the one password is in `.docs/private/demo-logins.md` (local, never committed).';

    public const PLACEHOLDERS = ['{{PROJECT}}', '{{CLIENT}}', '{{DATE}}', '{{KIT_VERSION}}', '{{KIT_COMMIT}}'];

    private float $clock;

    private ?string $postmanFile = null;

    /** The project folder exists (made by this run): kept on failure or cancel. */
    private bool $created = false;

    private ?string $version = null;

    private ?string $commit = null;

    /** @var array{tag: ?string, describe: ?string}|null */
    private ?array $tags = null;

    /** @var list<string> the first-run steps of the project README (Handover::firstRun), plus the demo-data one */
    private array $firstRun = [];

    /**
     * What `composer audit` found in the new project's locked packages (beta.5): state found (advisories and packages
     * counted), clean, or unknown (no network, or composer gave no answer: never reported as clean). Null when composer did
     * not run (--skip-install) or the install stopped before the check.
     *
     * @var array{state: string, advisories: int, packages: int}|null
     */
    private ?array $audit = null;

    /** The end of what the running command printed: a failed git is explained from it (a path too long for Windows). */
    private string $lastOutput = '';

    private readonly LocalDate $localDate;

    /** @var list<string> */
    private array $links = [];

    /** @var array<string,mixed>|null */
    private ?array $lock = null;

    /** A test hook: the vendor cache to use instead of the one in the user's cache folder. */
    public ?VendorCache $vendorCache = null;

    /**
     * @param  callable(string, string=): void  $say  human text: a line and a style (info, step, warn, error, ok)
     */
    public function __construct(
        private readonly string $kitRoot,
        private readonly Events $events,
        private $say,
        private readonly Runner $runner = new Runner(),
        ?LocalDate $localDate = null,
    ) {
        $this->clock = microtime(true);
        $this->localDate = $localDate ?? new LocalDate(null, $runner);
    }

    /** Runs the install. Returns the exit code (0 done, 1 failed, 130 cancelled); the final event is written. */
    public function install(PreparedProject $p, bool $skipInstall): int
    {
        $target = $p->target;
        $steps = $this->steps($p);
        $this->events->start(array_map(fn ($s) => ['id' => $s[0], 'label' => $s[1]], $steps), [
            'kit' => ['version' => $this->kitVersion(), 'commit' => $this->kitCommit(), ...$this->kitTags()],
            'project' => $p->name,
            'target' => $target,
        ]);
        foreach ($p->warnings as $w) {
            $this->events->warn($w);
        }

        try {
            foreach ($steps as [$id, $label, $run, $installOnly]) {
                $this->events->tick();
                if ($installOnly && $skipInstall) {
                    $this->events->stepStart($id, $label);
                    $this->events->stepDone($id, $label, 'skipped');

                    continue;
                }
                if ($id === 'git') {
                    $this->events->stopCancels();
                }
                $this->events->stepStart($id, $label);
                $run();
                $this->events->stepDone($id, $label);
            }
        } catch (Cancelled) {
            $this->say("Cancelled. The unfinished project is kept: $target", 'warn');
            $this->events->finish('cancelled', 'Cancelled on request. The unfinished project is kept (marked '.self::MARKER.').', ['target' => $target, 'kept' => $this->created]);
            $this->say(Program::name().' new: cancelled '.$target);

            return 130;
        } catch (\Throwable $e) {
            $code = $e instanceof StepFailed ? $e->errorCode : ($e instanceof KitException ? 'E_STEP' : 'E_INTERNAL');
            $message = $e->getMessage();
            $this->say($message, 'error');
            if ($this->created) {
                $this->say("The unfinished project is kept: $target (delete it, or run again with --replace-failed)", 'error');
            }
            $this->events->finish('error', $message, ['target' => $target, 'kept' => $this->created, 'log' => $this->events->logFile()], $code);
            $this->say(Program::name()." new: failed $code $target");

            return 1;
        }

        @unlink($target.DIRECTORY_SEPARATOR.self::MARKER);
        $this->events->finish('done', "Project ready: $target", ['target' => $target, 'seconds' => round(microtime(true) - $this->clock, 1), 'lock' => $this->lock, 'firstRun' => $this->firstRun, 'audit' => $this->audit, 'readme' => $target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, Handover::GETTING_STARTED)]);
        $this->say(Program::name().' new: done '.$target);

        return 0;
    }

    /** @return list<array{0: string, 1: string, 2: \Closure, 3: bool}> id, label, work, skipped with --skip-install */
    private function steps(PreparedProject $p): array
    {
        $backend = $p->target.DIRECTORY_SEPARATOR.'backend';
        $steps = [['template', "Copying template to {$p->target}", fn () => $this->copyTemplate($p), false]];
        foreach ($p->backendModules() as $m) {
            $steps[] = ["module:{$m->name}", "Adding module {$m->name} v{$m->version}".($m->type === 'copy-in' ? ' (copy-in)' : ''), fn () => $this->module($p, $m), false];
        }
        $steps[] = ['links', 'Adding links between modules', fn () => $this->links($p), false];
        $steps[] = ['merge', 'Building the files the pieces share', fn () => $this->merge($p), false];
        $steps[] = ['placeholders', 'Filling placeholders', fn () => $this->placeholders($p), false];
        $steps[] = ['env', 'Writing the backend environment', fn () => $this->environment($p), false];
        $steps[] = ['composer', 'Installing PHP dependencies (composer)', fn () => $this->composer($backend), true];
        $steps[] = ['packages', 'Registering package modules with composer (one resolve for all)', fn () => $this->packages($p, $backend), true];
        $steps[] = ['keys', 'Generating app key and JWT secret', fn () => $this->keys($p, $backend), true];
        $steps[] = ['postman', 'Generating the Postman collection from the real routes', fn () => $this->postman($p, $backend), true];
        $steps[] = ['records', 'Recording modules, options and the plan', fn () => $this->records($p), false];
        $steps[] = ['handover', 'Writing the handover docs', fn () => $this->handover($p), false];
        $steps[] = ['check', 'Checking for leftover placeholders', fn () => $this->leftovers($p), false];
        $steps[] = ['git', 'Creating the git repository', fn () => $this->git($p), false];
        $steps[] = ['php', 'Checking for a php executable (Claude hooks)', fn () => $this->phpCheck($p), false];

        return $steps;
    }

    private function module(PreparedProject $p, ResolvedModule $m): void
    {
        $this->step("Adding module {$m->name} v{$m->version}".($m->type === 'copy-in' ? ' (copy-in)' : ''));
        // The module's guide goes to .docs/modules/ only when the project has that docs piece.
        $docs = is_dir($p->target.DIRECTORY_SEPARATOR.'.docs'.DIRECTORY_SEPARATOR.'modules') ? $p->target.DIRECTORY_SEPARATOR.'.docs'.DIRECTORY_SEPARATOR.'modules' : '';
        ModuleFiles::install($p->target.DIRECTORY_SEPARATOR.'backend', $m, $docs, fn () => $this->events->tick());
    }

    // 1. Copy the template (no vendor, no local env files, no caches)
    private function copyTemplate(PreparedProject $p): void
    {
        $this->step("Copying template to {$p->target}");
        if ($p->replaceFailed && file_exists($p->target)) {
            if (! is_file($p->target.DIRECTORY_SEPARATOR.self::MARKER)) {
                throw new StepFailed("Target already exists: {$p->target}");
            }
            $this->step("Deleting the unfinished project first: {$p->target}");
            Fs::removeTree($p->target, fn () => $this->events->tick());
        }
        $template = $this->kitRoot.DIRECTORY_SEPARATOR.'template';
        if (! @mkdir($p->target)) {
            throw new StepFailed("Cannot create the folder {$p->target}");
        }
        $this->created = true;
        Fs::write($p->target.DIRECTORY_SEPARATOR.self::MARKER, Json::encode(['run' => $this->events->run, 'started' => gmdate('Y-m-d\TH:i:s\Z'), 'events' => $this->events->file])."\n");
        $tb = $template.DIRECTORY_SEPARATOR.'backend';
        Fs::copyTree($template, $p->target, ['vendor', 'node_modules', '.git'], ['.env', '.phpunit.result.cache', '*.log'], [
            $tb.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'packages.php',
            $tb.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'services.php',
        ], fn () => $this->events->tick());
        foreach (glob($p->target.'/backend/storage/framework/views/*.php') ?: [] as $view) {
            @unlink($view);
        }
        // Whatever the template's own app left in its runtime folders on this machine (cache files, test uploads,
        // sessions; all ignored by git) must not reach a new project: only the .gitignore files stay there.
        $storage = $p->target.DIRECTORY_SEPARATOR.'backend'.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR;
        foreach (['framework'.DIRECTORY_SEPARATOR.'cache', 'framework'.DIRECTORY_SEPARATOR.'sessions', 'framework'.DIRECTORY_SEPARATOR.'testing', 'framework'.DIRECTORY_SEPARATOR.'views', 'logs'] as $runtime) {
            if (! is_dir($storage.$runtime)) {
                continue;
            }
            foreach (Fs::files($storage.$runtime) as $file) {
                if (basename($file) !== '.gitignore') {
                    @unlink($file);
                    for ($dir = dirname($file); strlen($dir) > strlen($storage.$runtime) && is_dir($dir) && count(scandir($dir) ?: []) === 2; $dir = dirname($dir)) {
                        @rmdir($dir);
                    }
                }
            }
        }
        $this->prune($p);
    }

    /**
     * Removes the template files of the pieces that were not chosen. The files of today's pieces stay in template/
     * and each piece.json lists the ones it owns ("template": a file, or a folder ending with /**).
     */
    private function prune(PreparedProject $p): void
    {
        $catalog = new Catalog(Paths::modulesOptional($this->kitRoot));
        $chosen = array_map(fn (ResolvedModule $m) => mb_strtolower($m->name), $p->modules);
        foreach ($catalog->pieceNames() as $name) {
            if (in_array(mb_strtolower($name), $chosen, true)) {
                continue;
            }
            foreach (Ps::list(Ps::prop($catalog->rawInfo($name), 'template')) as $entry) {
                $entry = str_replace('\\', '/', Ps::str($entry));
                $folder = str_ends_with($entry, '/**');
                $path = $p->target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $folder ? substr($entry, 0, -3) : $entry);
                $kitDir = $this->kitDir($p);
                if ($folder && is_dir($path) && str_starts_with($kitDir.DIRECTORY_SEPARATOR, rtrim($path, '/\\').DIRECTORY_SEPARATOR)) {
                    // A piece's folder that holds .docs/kit/ (`.docs/**`): the kit records are no piece's files and stay.
                    foreach (Fs::files($path) as $file) {
                        if (! str_starts_with($file, $kitDir.DIRECTORY_SEPARATOR)) {
                            @unlink($file);
                            for ($dir = dirname($file); strlen($dir) > strlen($path) && is_dir($dir) && count(scandir($dir) ?: []) === 2; $dir = dirname($dir)) {
                                @rmdir($dir);
                            }
                        }
                    }
                } elseif ($folder && is_dir($path)) {
                    Fs::removeTree($path);
                } elseif (! $folder && is_file($path)) {
                    @unlink($path);
                }
                // A folder left empty by this piece goes too (.claude/rules/ when no rule is installed).
                for ($dir = dirname($path); strlen($dir) > strlen($p->target) && is_dir($dir) && count(scandir($dir) ?: []) === 2; $dir = dirname($dir)) {
                    @rmdir($dir);
                }
            }
        }
    }

    /** The JSON files several pieces share (.claude/settings.json, .mcp.json), built from the chosen pieces. */
    private function merge(PreparedProject $p): void
    {
        try {
            // A piece may carry its own files (pieces/<kind>/<name>/files/**): copied into the project root, never over a file.
            foreach ($p->pieces() as $piece) {
                $files = $piece->dir.DIRECTORY_SEPARATOR.'files';
                if (is_dir($files)) {
                    $this->step("Adding the files of {$piece->name}");
                    ModuleFiles::copyNew($files, $p->target);
                }
            }
            foreach (JsonMerge::apply($p->target, $p->pieces()) as $rel) {
                $this->step("Building $rel");
            }
        } catch (KitException $e) {
            throw new StepFailed($e->getMessage());
        }
    }

    private function links(PreparedProject $p): void
    {
        $catalog = new Catalog(Paths::modulesOptional($this->kitRoot));
        $this->links = ModuleFiles::links($p->target.DIRECTORY_SEPARATOR.'backend', $catalog, array_map(fn (ResolvedModule $m) => $m->name, $p->modules));
        foreach ($this->links as $l) {
            $this->step("Adding link $l");
        }
        $ignore = $p->target.DIRECTORY_SEPARATOR.'_gitignore';
        if (file_exists($ignore)) {
            $dest = $p->target.DIRECTORY_SEPARATOR.'.gitignore';
            @unlink($dest);
            if (! @rename($ignore, $dest)) {
                throw new StepFailed("Cannot rename $ignore to .gitignore");
            }
        }
    }

    // 2. Fill the placeholders
    private function placeholders(PreparedProject $p): void
    {
        $this->step('Filling placeholders');
        $values = array_combine(self::PLACEHOLDERS, [$p->name, $p->client, $this->date(), $this->kitVersion(), $this->kitCommit()]);
        foreach (Options::vars($p->modules, $p->options) as $var => $value) { // options of pieces that fill a placeholder
            $values['{{'.$var.'}}'] = $value;
        }
        foreach ($this->textFiles($p->target, true) as $file) {
            $text = Fs::read($file);
            if (str_contains($text, '{{')) {
                Fs::write($file, strtr($text, $values));
            }
        }
    }

    // 3. Backend environment and the project's country
    private function environment(PreparedProject $p): void
    {
        $backend = $p->target.DIRECTORY_SEPARATOR.'backend';
        $envFile = $backend.DIRECTORY_SEPARATOR.'.env';
        if (! @copy($backend.DIRECTORY_SEPARATOR.'.env.example', $envFile)) {
            throw new StepFailed('Cannot copy backend/.env.example to backend/.env');
        }
        $env = Fs::read($envFile);
        $env = $this->replaceLines('/(*LF)^APP_NAME=.*$/mi', 'APP_NAME="'.$p->name.'"', $env);
        $env = $this->replaceLines('/(*LF)^DB_DATABASE=.*$/mi', 'DB_DATABASE='.str_replace('-', '_', $p->name), $env);
        Fs::write($envFile, $env);
        foreach ($p->backendModules() as $m) {
            ModuleFiles::env($backend, $m, $p->env);
        }
        foreach ($p->backendModules() as $m) {
            ModuleFiles::testPins($backend, $m);
        }

        $config = $backend.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'project.php';
        $text = Fs::read($config);
        $line = "/(*LF)^\\\$country = '[a-z]+';/mi";
        if (preg_match($line, $text) !== 1) {
            throw new StepFailed('config/project.php has no $country line to set');
        }
        Fs::write($config, $this->replaceLines($line, "\$country = '{$p->country}';", $text));
    }

    private function composer(string $backend): void
    {
        $this->step('Installing PHP dependencies (composer)');
        // Vendor cache: a copy of vendor/ built from this exact composer.json + composer.lock, kept in the user's cache
        // folder, not in the kit folder (Composer replaces that at every update). A cache problem is a warning, never a failure.
        $cache = $this->vendorCache ?? new VendorCache(VendorCache::defaultRoot());
        $key = VendorCache::keyOf($backend);
        $tick = fn () => $this->events->tick();
        $hit = $cache->has($key);
        if ($hit) {
            $this->step('Copying cached vendor');
            $failure = $cache->restore($backend, $tick);
            if ($failure !== null) {
                $hit = false;
                $this->events->warn('Vendor cache not used: '.$failure, 'W_CACHE');
            }
        }
        $this->run([$this->composerExe(), 'install', '--no-interaction', '--prefer-dist'], $backend);
        if (! $hit) {
            $this->step('Saving vendor cache for the next project');
            $failure = $cache->save($backend, $key, $tick);
            if ($failure !== null) {
                $this->events->warn('Vendor cache not saved: '.$failure, 'W_CACHE');
            }
        }
    }

    private function packages(PreparedProject $p, string $backend): void
    {
        // Copy-in modules need nothing here: their classes are App\... and autoload with the app.
        $this->step('Registering package modules with composer (one resolve for all)');
        $packages = array_values(array_filter($p->modules, fn (ResolvedModule $m) => $m->type === 'package'));
        foreach ($packages as $m) {
            $repo = '{"type":"path","url":"modules/'.$m->studly.'","options":{"symlink":true}}';
            $this->run([$this->composerExe(), 'config', "repositories.{$m->name}", $repo, '--json'], $backend);
        }
        if ($packages !== []) {
            $this->run([$this->composerExe(), 'require', ...array_map(fn ($m) => "kit/{$m->name}:@dev", $packages), '--no-interaction'], $backend);
        }
        foreach ($packages as $m) {
            $dir = $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'kit'.DIRECTORY_SEPARATOR.$m->name;
            if (! file_exists($dir) && ! Fs::isLink($dir)) {
                throw new StepFailed("Module {$m->name} was not installed by composer (vendor\\kit\\{$m->name} missing). See the composer output above.");
            }
        }
        $this->audit = $this->auditPackages($backend);
    }

    /**
     * `composer audit --locked` on the finished lock file, read as JSON. It never fails the install: a project with
     * advisories is one to update, not one that did not install. No answer (no network, a composer that does not know
     * `audit`) is "unknown", never "clean".
     *
     * @return array{state: string, advisories: int, packages: int}
     */
    private function auditPackages(string $backend): array
    {
        $this->step('Checking the packages for known security advisories (composer audit)');
        $this->events->raw("> composer audit --locked --format=json\n");
        $unknown = ['state' => 'unknown', 'advisories' => 0, 'packages' => 0];
        $process = null;
        try {
            $process = new Process([$this->composerExe(), 'audit', '--locked', '--format=json', '--no-interaction'], $backend, null, null, 30);
            $process->start();
            while ($process->isRunning()) {
                $this->events->tick();
                usleep(250000);
            }
        } catch (Cancelled $c) {
            $process?->stop(0);
            throw $c;
        } catch (\Throwable) {
            $process?->stop(0);

            return $unknown;
        }
        $json = json_decode($process->getOutput(), true);
        if (! is_array($json) || ! is_array($json['advisories'] ?? null)) {
            $this->events->raw("composer audit gave no result: the packages were not checked.\n");

            return $unknown;
        }
        $packages = array_filter($json['advisories'], fn ($list) => is_array($list) && $list !== []);
        $count = array_sum(array_map('count', $packages));
        $this->events->raw($count === 0 ? "No security advisories.\n" : $count.' security advisories in '.count($packages)." packages.\n");

        return ['state' => $count === 0 ? 'clean' : 'found', 'advisories' => $count, 'packages' => count($packages)];
    }

    /**
     * The one line the Done screen and the terminal show about advisories, or null when composer did not run.
     *
     * @param  array<string,mixed>|null  $audit
     */
    public static function auditLine(?array $audit): ?string
    {
        if ($audit === null) {
            return null;
        }
        $state = $audit['state'] ?? 'unknown';
        if ($state === 'found') {
            $n = (int) ($audit['advisories'] ?? 0);
            $k = (int) ($audit['packages'] ?? 0);

            return "Security: $n known ".($n === 1 ? 'advisory' : 'advisories')." in $k ".($k === 1 ? 'package' : 'packages').'. In backend/ run `composer audit` to see them, then `composer update` to fix.';
        }
        if ($state === 'clean') {
            return 'Security: composer audit found no known advisories in the packages.';
        }

        return 'Security: the packages were not checked for known advisories (no network, or composer audit did not answer). When online, run `composer audit` in backend/.';
    }

    private function keys(PreparedProject $p, string $backend): void
    {
        $this->step('Generating app key and JWT secret');
        $this->run([PHP_BINARY, 'artisan', 'key:generate', '--force'], $backend);
        if (array_filter($p->modules, fn (ResolvedModule $m) => $m->needsJwt) !== []) {
            $this->run([PHP_BINARY, 'artisan', 'jwt:secret', '--force'], $backend);
        }
        $env = Fs::read($backend.DIRECTORY_SEPARATOR.'.env');
        if (preg_match_all('/(*LF)^(?:APP_KEY|JWT_SECRET)=(.+)$/mi', $env, $m) > 0) {
            foreach ($m[1] as $secret) {
                $this->events->secret(trim($secret));
            }
        }
    }

    private function postman(PreparedProject $p, string $backend): void
    {
        $this->step('Generating the Postman collection from the real routes');
        // Named after the project: the generic file of the template is replaced by <project>.postman_collection.json
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $p->name), '-').'.postman_collection.json';
        try {
            $this->run([PHP_BINARY, 'artisan', 'postman:generate', "--output=../.docs/$name", "--name={$p->name} API"], $backend);
            // The collection lives in the project docs folder (.docs/) beside backend/.
            if (file_exists($p->target.DIRECTORY_SEPARATOR.'.docs'.DIRECTORY_SEPARATOR.$name)) {
                @unlink($p->target.DIRECTORY_SEPARATOR.'.docs'.DIRECTORY_SEPARATOR.'postman-collection.json');
                $this->postmanFile = $name;
            }
        } catch (StepFailed $e) {
            $this->say('WARNING: Postman collection not regenerated: '.$e->getMessage(), 'warn');
            $this->events->warn('Postman collection not regenerated: '.$e->getMessage(), 'W_POSTMAN');
        }
    }

    // Record the installed modules and versions (so fixes can be traced to old projects), and kit.lock.json, both in .docs/kit/.
    private function records(PreparedProject $p): void
    {
        Fs::mkdir($this->kitDir($p));
        $profilePath = $this->kitDir($p).DIRECTORY_SEPARATOR.'kit.profile.json';
        $profile = Json::read($profilePath);
        $profile = $profile instanceof \stdClass ? $profile : new \stdClass();
        $installed = array_map(fn (ResolvedModule $m) => (object) ['name' => $m->name, 'version' => $m->version], $p->backendModules());
        $pieces = array_map(fn (ResolvedModule $m) => (object) ['name' => $m->name, 'kind' => $m->kind, 'version' => $m->version], $p->pieces());
        $moduleOptions = array_filter($p->options, fn ($id) => $this->optionOwnerIsModule($p, (string) $id), ARRAY_FILTER_USE_KEY);
        $pieceOptions = array_diff_key($p->options, $moduleOptions);
        // Add-Member -Force: a property that exists already moves to the end.
        unset($profile->options); // the template's old flags (mem0, worktrees...) that nothing read
        foreach (['preset' => $p->preset, 'modules' => $installed, 'links' => $this->links, 'moduleOptions' => (object) $moduleOptions, 'country' => $p->country, 'workspace' => $p->workspace, 'pieces' => $pieces, 'pieceOptions' => (object) $pieceOptions] as $k => $v) {
            unset($profile->$k);
            $profile->$k = $v;
        }
        Fs::write($profilePath, PsJson::encode($profile)."\n");

        $this->lock = [
            'lockVersion' => 2,
            'kit' => ['version' => $this->kitVersion(), 'commit' => $this->kitCommit(), ...$this->kitTags()],
            'engine' => 'php',
            'createdAt' => $this->date(),
            'project' => $p->name,
            'client' => $p->client,
            'preset' => $p->preset,
            'country' => $p->country,
            'modules' => array_map(fn (ResolvedModule $m) => ['name' => $m->name, 'version' => $m->version, 'type' => $m->type], $p->backendModules()),
            'links' => $this->links,
            'workspace' => $p->workspace,
            'pieces' => array_map(fn (ResolvedModule $m) => ['name' => $m->name, 'kind' => $m->kind, 'version' => $m->version], $p->pieces()),
            'options' => (object) $p->options,
            'plan' => $p->planResult !== null ? ProjectState::KIT_DIR.'/kit.plan.json' : null,
        ];
        Fs::write($this->kitDir($p).DIRECTORY_SEPARATOR.'kit.lock.json', Json::encode($this->lock)."\n");

        // With a plan: keep it in the project, and turn its unmet needs and assumptions into the custom-work list.
        if ($p->planResult !== null && $p->planFile !== null) {
            Handover::customWork($p->target, $p->planResult, $p->planFile);
        }
    }

    // Handover: .docs/getting-started.md, current status, module docs without kit-only steps, queue warning
    private function handover(PreparedProject $p): void
    {
        $postman = $this->postmanFile ?? 'postman-collection.json';
        $warnings = Handover::write($p->target, $p->name, $p->client, $p->backendModules(), $p->planResult, $postman, $this->date());
        // The same steps for the done event; demo-data adds where its one password is (not in getting-started.md: install parity).
        $this->firstRun = Handover::firstRun($p->backendModules(), $postman, $p->target);
        if (Ps::contains(array_map(fn (ResolvedModule $m) => $m->name, $p->modules), 'demo-data')) {
            $this->firstRun[] = self::DEMO_DATA_STEP;
        }
        foreach ($warnings as $w) {
            $this->say($w, 'warn');
            $this->events->warn($w, 'W_QUEUE');
        }
        $this->lockFiles($p);
    }

    /**
     * Adds "files" to kit.lock.json: every file a non-module piece put into the project, with its piece and the
     * sha256 of its content as installed. An update compares the file on disk with it to tell a kit file the user
     * never touched from one they edited. Files several pieces build together are listed under "(shared)".
     */
    private function lockFiles(PreparedProject $p): void
    {
        if ($this->lock === null) {
            return;
        }
        $files = [];
        $add = function (string $rel, string $piece) use (&$files, $p): void {
            $rel = str_replace('\\', '/', $rel);
            $path = $p->target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (is_file($path)) {
                $files[$rel] = ['piece' => $piece, 'sha256' => hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($path)))];
            }
        };
        foreach ($p->pieces() as $piece) {
            // Only the kit's own files of the piece (its template entries and its files/ folder), never whatever
            // else is in the same project folder: .docs/modules/<module>.md comes from a module, not from the piece.
            foreach (array_keys(PieceFiles::sources($this->kitRoot, $piece)) as $rel) {
                $add($rel, $piece->name);
            }
            $merge = $piece->dir.DIRECTORY_SEPARATOR.'merge';
            foreach (is_dir($merge) ? Fs::files($merge) : [] as $file) {
                $add(ltrim(substr($file, strlen($merge)), '/\\'), '(shared)');
            }
        }
        ksort($files);
        $this->lock['files'] = $files === [] ? new \stdClass() : $files;
        Fs::write($this->kitDir($p).DIRECTORY_SEPARATOR.'kit.lock.json', Json::encode($this->lock)."\n");
    }

    /** The folder of the project's kit records (kit.profile.json, kit.lock.json, kit.plan.json): .docs/kit/. */
    private function kitDir(PreparedProject $p): string
    {
        return $p->target.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, ProjectState::KIT_DIR);
    }

    // 4. Check nothing was left behind
    private function leftovers(PreparedProject $p): void
    {
        $this->step('Checking for leftover placeholders');
        $left = [];
        foreach ($this->textFiles($p->target, false) as $file) {
            if (preg_match($this->leftoverPattern(), Fs::read($file)) === 1) {
                $left[] = $file;
            }
        }
        if ($left !== []) {
            throw new StepFailed('Placeholders left in: '.implode(', ', $left));
        }
    }

    /** The placeholders that must not be left: the kit's own five and the var of every option in the catalog. */
    private function leftoverPattern(): string
    {
        $names = ['PROJECT', 'CLIENT', 'DATE', 'KIT_VERSION', 'KIT_COMMIT'];
        $catalog = new Catalog(Paths::modulesOptional($this->kitRoot));
        foreach ($catalog->pieceNames() as $name) {
            foreach (Ps::list(Ps::prop($catalog->rawInfo($name), 'options')) as $o) {
                if (Ps::truthy(Ps::prop($o, 'var'))) {
                    $names[] = preg_quote(Ps::str($o->var), '/');
                }
            }
        }

        return '/\{\{('.implode('|', array_unique($names)).')\}\}/i';
    }

    private function optionOwnerIsModule(PreparedProject $p, string $id): bool
    {
        $owner = mb_strtolower(explode('.', $id)[0]);
        foreach ($p->modules as $m) {
            if (mb_strtolower($m->name) === $owner) {
                return $m->isModule();
            }
        }

        return true;
    }

    private function has(PreparedProject $p, string $name): bool
    {
        return Ps::contains(array_map(fn (ResolvedModule $m) => $m->name, $p->modules), $name);
    }

    // 5. Git
    private function git(PreparedProject $p): void
    {
        $this->step('Creating the git repository');
        $git = $this->runner->findGit() ?? 'git';
        $this->run([$git, 'init', '-b', Options::vars($p->modules, $p->options)['BASE_BRANCH'] ?? 'main'], $p->target);
        // The marker stays out of the first commit; it is deleted when the install ends.
        $exclude = $p->target.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'info'.DIRECTORY_SEPARATOR.'exclude';
        Fs::mkdir(dirname($exclude));
        file_put_contents($exclude, '/'.self::MARKER."\n", FILE_APPEND);
        // Quiet on purpose: no "create mode" line for every file, and no line-ending warning from the person's git settings.
        // The -c is for this one command: their git config is not touched. A real git error still reaches the log and the screen.
        $this->run([$git, '-c', 'core.safecrlf=false', 'add', '-A'], $p->target);
        $this->run([$git, '-c', 'core.safecrlf=false', 'commit', '-q', '-m', 'chore: initial project from Asas v'.$this->kitVersion()], $p->target);
        // Enabled after the first commit: the template is the reference, only later changes are checked.
        if (file_exists($p->target.DIRECTORY_SEPARATOR.'.githooks')) {
            $this->run([$git, 'config', 'core.hooksPath', '.githooks'], $p->target);
        }
    }

    // Claude hooks start `php` directly: only a real php executable on PATH works (a php.bat shim does not).
    private function phpCheck(PreparedProject $p): void
    {
        $this->say('');
        $this->say("Project ready: {$p->target}", 'ok');
        // How to run the project first: the same steps as the page's Done screen and .docs/getting-started.md (Handover::firstRun).
        // The git remotes and the ship script come last, and only when the project has the piece that uses them.
        $this->say('Next:');
        $this->say("  cd {$p->target}");
        foreach ($this->firstRun as $i => $step) {
            $this->say('  '.($i + 1).'. '.str_replace('**', '', $step));
        }
        $vars = Options::vars($p->modules, $p->options);
        if ($this->has($p, 'gitship') || $this->has($p, 'gitship-bash')) {
            $this->say('  To deliver with git:');
            $this->say('    git remote add '.($vars['REMOTE'] ?? 'origin').' <agency-repo-url>      # your repository');
            $this->say('    git remote add '.($vars['CLIENT_REMOTE'] ?? 'client').' <client-repo-url>      # receives only backend/ (ship-client)');
        }
        if ($this->has($p, 'gitship')) {
            $this->say('    . .\gitship\ship.ps1                          # ship, cancel, stop, ship-client');
        }
        if ($this->has($p, 'gitship-bash')) {
            $this->say('    . ./gitship/ship.sh                           # ship, cancel, stop, ship-client');
        }
        if (($line = self::auditLine($this->audit)) !== null) {
            $this->say('  '.$line);
        }
        $this->say($this->has($p, 'ai-core') ? '  Then open the folder in Claude Code and start on the business logic.' : '  Then start on the business logic.');
        $this->say('');
        if (! $this->has($p, 'ai-hooks')) {
            return; // no Claude hooks in this project: nothing to check
        }
        $php = $this->runner->find(DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php');
        if ($php !== null) {
            $this->say("Claude hooks: will run (php found: $php).", 'ok');
        } else {
            $message = 'Claude hooks: will NOT run on this machine. No real php executable is on PATH (a php.bat shim is not enough), so the migration guard and the PHP formatter are off. Put a php.exe on PATH (see .claude/hooks/README.md).';
            $this->say($message, 'warn');
            $this->events->warn($message, 'W_NO_PHP');
        }
    }

    /**
     * Runs a command in $cwd: its output goes to the log (or stdout), the cancel file is checked every 250 ms and a
     * cancel stops the command with its whole process tree. A non-zero exit throws StepFailed (E_PROCESS).
     *
     * @param  list<string>  $command
     */
    public function run(array $command, string $cwd): void
    {
        if (! is_dir($cwd)) {
            throw new StepFailed("Working folder not found: $cwd");
        }
        // Show the program and any file path by its name only; every other argument whole (a JSON argument has slashes).
        $this->events->raw('> '.implode(' ', array_map(fn ($a) => preg_match('~^(?:[A-Za-z]:)?[\\\\/][^{}"]*$~', $a) === 1 ? basename($a) : $a, $command))."\n");
        $this->lastOutput = '';
        $process = new Process($command, $cwd, null, null, null);
        $process->start();
        try {
            while ($process->isRunning()) {
                $this->pump($process);
                $this->events->tick();
                usleep(250000);
            }
        } catch (Cancelled $c) {
            $process->stop(0);
            throw $c;
        }
        $this->pump($process);
        $code = (int) $process->getExitCode();
        if ($code !== 0) {
            if (str_contains($this->lastOutput, 'Filename too long')) {
                throw new StepFailed(basename($command[0]).' could not write a file because a path is too long for Windows (260 characters). Choose a shorter folder for the project (for example C:\\work), or turn on Windows long paths and run `git config --global core.longpaths true`, then run the install again.', 'E_PROCESS');
            }
            $shown = [basename($command[0]), ...array_slice($command, 1)];
            throw new StepFailed(implode(' ', $shown)." failed with exit code $code", 'E_PROCESS');
        }
    }

    private function pump(Process $process): void
    {
        $out = $process->getIncrementalOutput().$process->getIncrementalErrorOutput();
        if ($out !== '') {
            $this->lastOutput = substr($this->lastOutput.$out, -4000);
            $this->events->raw($out);
        }
    }

    /**
     * Text files of the project, as the PowerShell installer selects them: not under vendor/, node_modules/ or .git/, with one of
     * the text extensions (ignoring case); for the fill also not composer.lock or package-lock.json.
     *
     * @return list<string>
     */
    private function textFiles(string $target, bool $forFill): array
    {
        $out = [];
        foreach (Fs::files($target, ['vendor', 'node_modules', '.git']) as $file) {
            $base = basename($file);
            if ($forFill && Ps::contains(['composer.lock', 'package-lock.json'], $base)) {
                continue;
            }
            if (in_array(mb_strtolower(pathinfo($base, PATHINFO_EXTENSION)), self::TEXT_EXT, true) && str_contains($base, '.')) {
                $out[] = $file;
            }
        }

        return $out;
    }

    private function replaceLines(string $pattern, string $line, string $text): string
    {
        return (string) preg_replace_callback($pattern, fn () => $line, $text);
    }

    public function composerExe(): string
    {
        return $this->runner->findComposer() ?? throw new StepFailed('composer was not found on the PATH. Install Composer, or run with --skip-install.');
    }

    private function kitVersion(): string
    {
        return $this->version ??= trim((string) @file_get_contents($this->kitRoot.DIRECTORY_SEPARATOR.'VERSION'));
    }

    private function kitCommit(): string
    {
        return $this->commit ??= PieceFiles::kitCommit($this->kitRoot, $this->runner);
    }

    /**
     * The kit's nearest tag (`git describe --tags --abbrev=0`, e.g. v0.9.0) and its exact place
     * (`git describe --tags --always`, e.g. v0.9.0-14-g5fed11b, or the short commit when there is no tag).
     * Both null when the kit folder is not itself a git checkout (a Composer install has no history: its version is
     * the VERSION file).
     *
     * @return array{tag: ?string, describe: ?string}
     */
    public function kitTags(): array
    {
        return $this->tags ??= [
            'tag' => KitGit::first($this->runner, $this->kitRoot, ['describe', '--tags', '--abbrev=0']),
            'describe' => KitGit::first($this->runner, $this->kitRoot, ['describe', '--tags', '--always']),
        ];
    }

    /**
     * The creation date written for {{DATE}}, createdAt and current-status.md: today on this machine, as Get-Date gives
     * it (asked once; --date wins). When the OS gives no date, PHP's date is used and W_DATE is sent once.
     */
    private function date(): string
    {
        $warned = $this->localDate->warning() !== null;
        $date = $this->localDate->today();
        $warning = $this->localDate->warning();
        if (! $warned && $warning !== null) {
            $this->say('WARNING: '.$warning, 'warn');
            $this->events->warn($warning, 'W_DATE');
        }

        return $date;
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
