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
use Kit\Support\Json;
use Kit\Support\Ps;

/**
 * A project that exists, as its two records say: kit.profile.json (what the PowerShell module script reads and writes) and
 * kit.lock.json (the engine's record, with the hash of every file a piece installed). `kit add`, `kit remove`,
 * `kit status`, `kit update` and `kit adopt` read it, change it in memory and save both files together.
 *
 * The records live in .docs/kit/ (with kit.plan.json). A project made before 2026-12-14 has them at its root: they
 * are read there and written back there.
 */
final class ProjectState
{
    /** The lock version that has "files" (path => piece and sha256). */
    public const LOCK_WITH_FILES = 2;

    /** The folder of the project's kit records (kit.profile.json, kit.lock.json, kit.plan.json), from the root. */
    public const KIT_DIR = '.docs/kit';

    /** Where this project keeps its records, from the root: KIT_DIR, or '' for a project made before it. */
    private string $records = self::KIT_DIR;

    public \stdClass $profile;

    /** @var array<string,mixed> kit.lock.json, objects as arrays */
    public array $lock;

    private function __construct(public readonly string $root, private readonly Runner $runner)
    {
    }

    /** Opens the project in $dir. Refuses a folder that is not a kit project or has no lock file. */
    public static function open(string $dir, ?Runner $runner = null): self
    {
        $root = rtrim($dir, '/\\');
        if (! is_dir($root)) {
            throw new KitException("Project folder not found: $dir");
        }
        $root = realpath($root) ?: $root;
        $records = self::recordsDir($root);
        if ($records === null) {
            throw new KitException('Not an Asas project (no '.self::KIT_DIR."/kit.profile.json): $root");
        }
        $state = new self($root, $runner ?? new Runner());
        $state->records = $records;
        $profilePath = $state->record('kit.profile.json');
        $lockPath = $state->record('kit.lock.json');
        if (! is_file($lockPath)) {
            throw new KitException('No '.$state->recordName('kit.lock.json')." in $root. The project was not created by `".Program::command('new')."`; the engine cannot change it.");
        }
        $profile = Json::read($profilePath);
        $state->profile = $profile instanceof \stdClass ? $profile : throw new KitException($state->recordName('kit.profile.json').' must hold one JSON object');
        $lock = json_decode(Fs::read($lockPath), true);
        $state->lock = is_array($lock) ? $lock : throw new KitException($state->recordName('kit.lock.json').' must hold one JSON object');

        return $state;
    }

    /**
     * Where the records of the project in $root are, from the root: KIT_DIR, '' for a project made before it (its
     * kit.profile.json at the root), or null when $root is not a kit project.
     */
    public static function recordsDir(string $root): ?string
    {
        $root = rtrim($root, '/\\');
        if (is_file($root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, self::KIT_DIR).DIRECTORY_SEPARATOR.'kit.profile.json')) {
            return self::KIT_DIR;
        }

        return is_file($root.DIRECTORY_SEPARATOR.'kit.profile.json') ? '' : null;
    }

    /** True when $dir is a kit project (its kit.profile.json in .docs/kit/, or at the root for an older one). */
    public static function isProject(string $dir): bool
    {
        return self::recordsDir($dir) !== null;
    }

    /** The full path of one record of this project (kit.profile.json, kit.lock.json or kit.plan.json). */
    public function record(string $file): string
    {
        return $this->path($this->recordName($file));
    }

    /** One record's path from the project root, with /: `.docs/kit/kit.lock.json` (or `kit.lock.json` in an older project). */
    public function recordName(string $file): string
    {
        return $this->records === '' ? $file : $this->records.'/'.$file;
    }

    /** The project's docs folder, from the root: `.docs`, or `docs` in a project made before 2026-12-14 (records at its root). */
    public function docsDir(): string
    {
        return $this->records === '' ? 'docs' : '.docs';
    }

    public function path(string $rel): string
    {
        return $this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
    }

    public function backend(): string
    {
        return $this->root.DIRECTORY_SEPARATOR.'backend';
    }

    /** @return list<string> installed backend modules, in install order */
    public function moduleNames(): array
    {
        return array_values(array_map(fn ($m) => Ps::str(Ps::prop($m, 'name')), Ps::list(Ps::prop($this->profile, 'modules'))));
    }

    /** @return list<string> installed pieces that are not backend modules, in install order */
    public function pieceNames(): array
    {
        return array_values(array_map(fn ($m) => Ps::str(Ps::prop($m, 'name')), Ps::list(Ps::prop($this->profile, 'pieces'))));
    }

    /** @return list<string> everything installed: modules, then pieces */
    public function names(): array
    {
        return [...$this->moduleNames(), ...$this->pieceNames()];
    }

    public function has(string $name): bool
    {
        return Ps::contains($this->names(), $name);
    }

    /** The version recorded at install (or at the last update), null when the name is not installed. */
    public function version(string $name): ?string
    {
        foreach ([...Ps::list(Ps::prop($this->profile, 'modules')), ...Ps::list(Ps::prop($this->profile, 'pieces'))] as $m) {
            if (Ps::eq(Ps::prop($m, 'name'), $name)) {
                return Ps::str(Ps::prop($m, 'version'));
            }
        }

        return null;
    }

    /** @return list<string> */
    public function links(): array
    {
        return array_values(array_map('strval', Ps::list(Ps::prop($this->profile, 'links'))));
    }

    /** @return array<string,string> option id => value, of modules and pieces */
    public function options(): array
    {
        $out = [];
        foreach (['moduleOptions', 'pieceOptions'] as $field) {
            $o = Ps::prop($this->profile, $field);
            foreach ($o instanceof \stdClass ? get_object_vars($o) : [] as $id => $value) {
                $out[(string) $id] = Ps::str($value);
            }
        }

        return $out;
    }

    /** True when the lock has the hash of every installed file (lock version 2). */
    public function hasFileHashes(): bool
    {
        return (int) ($this->lock['lockVersion'] ?? 1) >= self::LOCK_WITH_FILES && array_key_exists('files', $this->lock);
    }

    /** Stops a command that needs the file hashes, naming what to do. */
    public function requireFileHashes(string $command): void
    {
        if (! $this->hasFileHashes()) {
            throw new KitException("E_LOCK_V1  `".Program::name()." $command` needs the hash of every installed file, and this project has none ({$this->recordName('kit.lock.json')} is lock version ".(int) ($this->lock['lockVersion'] ?? 1).', made before hashes were recorded). Fix: run `'.Program::command('adopt').'` in the project once; it records the current files as the base');
        }
    }

    /** @return array<string, array{piece: string, sha256: string}> path (with /) => owner and hash at install */
    public function files(): array
    {
        $files = $this->lock['files'] ?? [];

        // A path that is not a plain relative one (.., a drive, a leading slash) is ignored: the kit never follows it.
        return is_array($files) ? array_filter($files, fn ($rel) => PieceFiles::safe((string) $rel), ARRAY_FILTER_USE_KEY) : [];
    }

    public function setFile(string $rel, string $piece, string $sha256): void
    {
        $files = $this->files();
        $files[$rel] = ['piece' => $piece, 'sha256' => $sha256];
        $this->lock['files'] = $files;
    }

    public function dropFile(string $rel): void
    {
        $files = $this->files();
        unset($files[$rel]);
        $this->lock['files'] = $files;
    }

    /**
     * The installed pieces as the kit has them today, in the order a new project would install them: the pieces of
     * the project's workspace preset first, then the others in the order they were added. $extra are pieces being
     * added now. A piece the kit no longer has, or one that is planned, is left out and named in $gone.
     *
     * @param  list<string>  $extra
     * @param  list<string>  $gone
     * @return list<ResolvedModule> pieces that are not backend modules
     */
    public function resolvePieces(Catalog $catalog, string $kitRoot, array $extra = [], array &$gone = []): array
    {
        $installed = [...$this->pieceNames(), ...$extra];
        $preset = Options::workspacePieces(Paths::profiles($kitRoot), Ps::str(Ps::prop($this->profile, 'workspace') ?? Options::DEFAULT_WORKSPACE)) ?? [];
        $ordered = [...array_values(array_filter($preset, fn ($p) => Ps::contains($installed, $p))), ...$installed];
        $out = [];
        foreach ($ordered as $name) {
            if (array_filter($out, fn (ResolvedModule $m) => Ps::eq($m->name, $name)) !== []) {
                continue;
            }
            if (! $catalog->has($name)) {
                $gone[] = $name;

                continue;
            }
            try {
                foreach ($catalog->resolve([$name]) as $m) {
                    // A dependency comes first, as in a new project; one that is not installed is not pulled in here.
                    if (! $m->isModule() && Ps::contains($installed, $m->name) && array_filter($out, fn (ResolvedModule $o) => Ps::eq($o->name, $m->name)) === []) {
                        $out[] = $m;
                    }
                }
            } catch (\RuntimeException) {
                $gone[] = $name;
            }
        }

        return $out;
    }

    /** Refuses when the project is not a git repository or has uncommitted changes. */
    public function requireCleanTree(): void
    {
        [$code, $lines] = $this->runner->capture([$this->git(), 'status', '--porcelain'], $this->root);
        if ($code !== 0) {
            throw new KitException("The project is not a git repository (git status failed in {$this->root}).");
        }
        $dirty = array_values(array_filter($lines, fn ($l) => trim($l) !== ''));
        if ($dirty !== []) {
            throw new KitException("The project has uncommitted changes. Commit or stash them first:\n".implode("\n", $dirty));
        }
    }

    /** Writes kit.profile.json (the layout of the PowerShell module script) and kit.lock.json, where they were read. */
    public function save(): void
    {
        foreach (['moduleOptions', 'pieceOptions'] as $field) {
            if (property_exists($this->profile, $field) && is_array($this->profile->$field)) {
                $this->profile->$field = (object) $this->profile->$field;
            }
        }
        Fs::write($this->record('kit.profile.json'), PsJson::encode($this->profile)."\n");

        $lock = $this->lock;
        if (array_key_exists('options', $lock)) {
            $lock['options'] = (object) (is_array($lock['options']) ? $lock['options'] : []);
        }
        if (array_key_exists('files', $lock)) {
            $files = is_array($lock['files']) ? $lock['files'] : [];
            ksort($files);
            $lock['files'] = $files === [] ? new \stdClass() : $files;
        }
        Fs::write($this->record('kit.lock.json'), Json::encode($lock)."\n");
    }

    /**
     * Stages everything and makes one commit. Throws when the commit did not happen (a hook refused it): the files
     * are in place and staged, and the message says how to finish by hand.
     *
     * @param  (callable(list<string>, string): void)|null  $run  runs a command in a folder and throws when it fails
     */
    public function commit(string $message, ?callable $run = null): void
    {
        $git = $this->git();
        $run ??= function (array $command, string $cwd): void {
            [$code, $lines] = $this->runner->capture($command, $cwd);
            if ($code !== 0) {
                throw new KitException(implode("\n", $lines));
            }
        };
        $before = $this->head();
        $run([$git, 'add', '-A'], $this->root);
        try {
            $run([$git, 'commit', '-m', $message], $this->root);
        } catch (\RuntimeException) {
            // judged by the head below, as the PowerShell module script does
        }
        if ($this->head() === $before) {
            throw new KitException("The files are in place and staged, but the commit did not happen (a git hook probably refused it, or nothing changed). Fix the problem, then run: git commit -m \"$message\"");
        }
    }

    public function head(): string
    {
        [, $lines] = $this->runner->capture([$this->git(), 'rev-parse', 'HEAD'], $this->root);

        return trim(implode('', $lines));
    }

    private function git(): string
    {
        return $this->runner->findGit() ?? 'git';
    }
}
