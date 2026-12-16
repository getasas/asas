<?php

declare(strict_types=1);

namespace Kit\Catalog;

use Kit\KitException;
use Kit\Support\Json;
use Kit\Support\Ps;

/**
 * The catalog of everything a project can get. Backend modules: modules-optional/<name>/module.json, or
 * modules-optional/<family>/<part>/module.json. Every other piece (kinds ai, mcp, docs, tool):
 * pieces/<kind>/<name>/piece.json (docs/PIECE-CONVENTIONS.md). One namespace: a name is unique across all kinds.
 * Port of Get-KitModuleIndex, Get-KitModuleManifest, Test-KitModuleContract and Resolve-KitModules (the PowerShell library).
 * Module names are matched ignoring case, as PowerShell does.
 */
final class Catalog
{
    /** Kinds of pieces beside the backend module, each a folder of pieces/. */
    public const PIECE_KINDS = ['ai', 'mcp', 'docs', 'tool'];

    /** @var array<string, array{name:string, dir:string, meta:string, kind:string}>|null lower-case name => module or piece */
    private ?array $index = null;

    public readonly string $piecesRoot;

    /** @var array<string, \stdClass> */
    private array $infos = [];

    /** $piecesRoot defaults to the pieces/ folder beside modules-optional/ (none there: the catalog has modules only). */
    public function __construct(public readonly string $optionalRoot, ?string $piecesRoot = null)
    {
        $this->piecesRoot = $piecesRoot ?? dirname($optionalRoot).DIRECTORY_SEPARATOR.'pieces';
    }

    /** Every module: name => folder, in folder order. A folder without module.json is a family; its sub-folders are modules. */
    public function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }
        $index = [];
        foreach ($this->subdirs($this->optionalRoot) as $top) {
            $dirs = is_file($top.DIRECTORY_SEPARATOR.'module.json') ? [$top] : $this->subdirs($top);
            foreach ($dirs as $dir) {
                $meta = $dir.DIRECTORY_SEPARATOR.'module.json';
                if (! is_file($meta)) {
                    continue;
                }
                $name = Ps::prop(Json::read($meta), 'name');
                if (! Ps::truthy($name)) {
                    throw new KitException("module.json in $dir lacks 'name'");
                }
                $key = mb_strtolower(Ps::str($name));
                if (isset($index[$key])) {
                    throw new KitException("Two modules are named '".Ps::str($name)."': {$index[$key]['dir']} and $dir");
                }
                $index[$key] = ['name' => Ps::str($name), 'dir' => $dir, 'meta' => $meta, 'kind' => 'module'];
            }
        }
        foreach (self::PIECE_KINDS as $kind) {
            foreach ($this->subdirs($this->piecesRoot.DIRECTORY_SEPARATOR.$kind) as $dir) {
                $meta = $dir.DIRECTORY_SEPARATOR.'piece.json';
                if (! is_file($meta)) {
                    continue;
                }
                $name = Ps::prop(Json::read($meta), 'name');
                if (! Ps::truthy($name)) {
                    throw new KitException("piece.json in $dir lacks 'name'");
                }
                $key = mb_strtolower(Ps::str($name));
                if (isset($index[$key])) {
                    throw new KitException("Two pieces are named '".Ps::str($name)."': {$index[$key]['dir']} and $dir");
                }
                $index[$key] = ['name' => Ps::str($name), 'dir' => $dir, 'meta' => $meta, 'kind' => $kind];
            }
        }

        return $this->index = $index;
    }

    public function has(string $name): bool
    {
        return isset($this->index()[mb_strtolower($name)]);
    }

    /** Module names in folder order. */
    public function names(): array
    {
        return array_values(array_map(fn ($m) => $m['name'], $this->index()));
    }

    public function dir(string $name): string
    {
        return $this->index()[mb_strtolower($name)]['dir'];
    }

    /** module, or the kind of a piece (ai, mcp, docs, tool). */
    public function kind(string $name): string
    {
        return $this->index()[mb_strtolower($name)]['kind'];
    }

    /** Names of the backend modules only, in folder order. */
    public function moduleNames(): array
    {
        return array_values(array_map(fn ($m) => $m['name'], array_filter($this->index(), fn ($m) => $m['kind'] === 'module')));
    }

    /** Names of the pieces that are not backend modules, in folder order. */
    public function pieceNames(): array
    {
        return array_values(array_map(fn ($m) => $m['name'], array_filter($this->index(), fn ($m) => $m['kind'] !== 'module')));
    }

    /** The raw module.json of a module, read without the contract checks (as Read-KitJson of the file). */
    public function rawInfo(string $name): \stdClass
    {
        $meta = $this->index()[mb_strtolower($name)]['meta'];
        $info = Json::read($meta);
        if (! $info instanceof \stdClass) {
            throw new KitException(basename($meta)." of '$name' must hold one JSON object");
        }

        return $info;
    }

    /** The module.json of a module, checked against the contract. */
    public function info(string $name): \stdClass
    {
        $key = mb_strtolower($name);
        if (isset($this->infos[$key])) {
            return $this->infos[$key];
        }
        if (! $this->has($name)) {
            throw new KitException("Unknown module '$name'. Available: ".implode(', ', $this->names()));
        }
        $info = $this->rawInfo($name);
        foreach (['name', 'version'] as $f) {
            if (! Ps::truthy(Ps::prop($info, $f))) {
                throw new KitException("module.json of '$name' lacks '$f'");
            }
        }
        foreach (Ps::list($info->env ?? null) as $e) {
            if (! $e instanceof \stdClass || ! Ps::truthy(Ps::prop($e, 'key'))) {
                throw new KitException("module.json of '$name': each env entry must be { key, default, description }");
            }
        }
        $kind = $this->kind($name);
        if ($kind !== 'module' && property_exists($info, 'kind') && ! Ps::eq($info->kind, $kind)) {
            throw new KitException("piece.json of '$name': kind '".Ps::str($info->kind)."' does not match its folder pieces/$kind/");
        }
        $kind === 'module' ? $this->checkContract($info) : $this->checkPieceContract($info);

        return $this->infos[$key] = $info;
    }

    /** ready (default) or planned. */
    public static function status(\stdClass $info): string
    {
        $s = Ps::prop($info, 'status');

        return Ps::truthy($s) ? Ps::str($s) : 'ready';
    }

    /** package (default) or copy-in for a backend module; piece for every other kind. */
    public static function type(\stdClass $info): string
    {
        if (Ps::truthy(Ps::prop($info, 'kind')) && ! Ps::eq(Ps::prop($info, 'kind'), 'module')) {
            return 'piece';
        }
        $t = Ps::prop($info, 'type');
        $type = Ps::truthy($t) ? Ps::str($t) : 'package';
        if (! in_array($type, ['package', 'copy-in'], true)) {
            throw new KitException("module.json of '".Ps::str($info->name ?? '')."': type must be package or copy-in, not '$type'");
        }

        return $type;
    }

    public static function studly(string $name): string
    {
        return implode('', array_map(fn ($p) => ucfirst($p), explode('-', $name)));
    }

    /** Checks the v3 fields of one module.json. Throws "module.json of '<name>': <what is wrong>". */
    private function checkContract(\stdClass $info): void
    {
        $n = Ps::str($info->name);
        $status = self::status($info);
        if (! in_array(mb_strtolower($status), ['ready', 'planned'], true)) {
            throw new KitException("module.json of '$n': status must be ready or planned, not '$status'");
        }

        $covers = Ps::prop($info, 'covers');
        if (! property_exists($info, 'covers') || ! Ps::truthy($covers)) {
            throw new KitException("module.json of '$n': covers is missing (needs en and ar lists of business-need phrases)");
        }
        foreach (['en', 'ar'] as $lang) {
            $list = Ps::has($covers, $lang) ? Ps::list($covers->$lang) : [];
            if ($list === []) {
                throw new KitException("module.json of '$n': covers.$lang must be a non-empty list");
            }
            foreach ($list as $phrase) {
                if (! is_string($phrase) || Ps::blank($phrase)) {
                    throw new KitException("module.json of '$n': covers.$lang must hold non-empty strings");
                }
            }
        }

        foreach (['conflicts', 'options', 'integrations'] as $field) {
            if (property_exists($info, $field) && $info->$field !== null && ! is_array($info->$field)) {
                throw new KitException("module.json of '$n': $field must be a list");
            }
        }

        $envEntries = Ps::list($info->env ?? null);
        foreach (Ps::list($info->options ?? null) as $o) {
            foreach (['key', 'question', 'choices', 'default', 'env'] as $f) {
                if (! $o instanceof \stdClass || ! property_exists($o, $f) || $o->$f === null || Ps::str($o->$f) === '') {
                    throw new KitException("module.json of '$n': an option lacks '$f'");
                }
            }
            $key = Ps::str($o->key);
            if (preg_match('/^[a-z][a-z0-9-]*$/i', $key) !== 1) {
                throw new KitException("module.json of '$n': option key '$key' must be lowercase letters, digits and dashes");
            }
            $choices = Ps::list($o->choices);
            if (count($choices) < 2) {
                throw new KitException("module.json of '$n': option '$key' needs at least 2 choices");
            }
            if (! Ps::contains($choices, Ps::str($o->default))) {
                throw new KitException("module.json of '$n': option '$key' default '".Ps::str($o->default)."' is not one of choices");
            }
            // A module's text option keeps choices too (examples; the frozen PowerShell scripts know only choices),
            // and every one of them must pass its pattern.
            if (self::optionType($o) === 'text') {
                $pattern = Ps::str($o->pattern ?? null);
                $regex = '/'.str_replace('/', '\\/', $pattern).'/';
                if ($pattern === '' || @preg_match($regex, '') === false) {
                    throw new KitException("module.json of '$n': text option '$key' needs a valid 'pattern'");
                }
                foreach ($choices as $choice) {
                    if (preg_match($regex, Ps::str($choice)) !== 1) {
                        throw new KitException("module.json of '$n': text option '$key' choice '".Ps::str($choice)."' does not match its pattern");
                    }
                }
            }
            $envEntry = array_values(array_filter($envEntries, fn ($e) => Ps::eq(Ps::prop($e, 'key'), $o->env)));
            if (count($envEntry) !== 1) {
                throw new KitException("module.json of '$n': option '$key' env '".Ps::str($o->env)."' is not an env key of this module");
            }
            if (! Ps::eq(Ps::prop($envEntry[0], 'default'), $o->default)) {
                throw new KitException("module.json of '$n': option '$key' default '".Ps::str($o->default)."' differs from the default of env ".Ps::str($o->env)." ('".Ps::str(Ps::prop($envEntry[0], 'default'))."')");
            }
            foreach (['structural', 'reversible'] as $b) {
                if (! property_exists($o, $b) || ! is_bool($o->$b)) {
                    throw new KitException("module.json of '$n': option '$key' needs '$b' as true or false");
                }
            }
            if (property_exists($o, 'legal') && ! is_bool($o->legal)) {
                throw new KitException("module.json of '$n': option '$key' legal must be true or false");
            }
        }
        if (property_exists($info, 'legal') && ! is_bool($info->legal)) {
            throw new KitException("module.json of '$n': legal must be true or false");
        }
    }

    /**
     * Checks one piece.json (kinds ai, mcp, docs, tool). A piece has no covers and no env: its options are a choice
     * (as a module's) or free text checked by a pattern, and may fill a placeholder (var).
     */
    private function checkPieceContract(\stdClass $info): void
    {
        $n = Ps::str($info->name);
        $status = self::status($info);
        if (! in_array(mb_strtolower($status), ['ready', 'planned'], true)) {
            throw new KitException("piece.json of '$n': status must be ready or planned, not '$status'");
        }
        foreach (['conflicts', 'options', 'integrations', 'depends', 'template'] as $field) {
            if (property_exists($info, $field) && $info->$field !== null && ! is_array($info->$field)) {
                throw new KitException("piece.json of '$n': $field must be a list");
            }
        }
        foreach (Ps::list($info->template ?? null) as $t) {
            if (! is_string($t) || Ps::blank($t) || str_contains($t, '..') || str_starts_with($t, '/')) {
                throw new KitException("piece.json of '$n': template must list paths inside template/ (a file, or a folder ending with /**)");
            }
        }
        foreach (Ps::list($info->options ?? null) as $o) {
            foreach (['key', 'question', 'default'] as $f) {
                if (! $o instanceof \stdClass || ! property_exists($o, $f) || $o->$f === null || Ps::str($o->$f) === '') {
                    throw new KitException("piece.json of '$n': an option lacks '$f'");
                }
            }
            $key = Ps::str($o->key);
            if (preg_match('/^[a-z][a-z0-9-]*$/', $key) !== 1) {
                throw new KitException("piece.json of '$n': option key '$key' must be lowercase letters, digits and dashes");
            }
            if (self::optionType($o) === 'text') {
                $pattern = Ps::str($o->pattern ?? null);
                if ($pattern === '' || @preg_match('/'.str_replace('/', '\\/', $pattern).'/', '') === false) {
                    throw new KitException("piece.json of '$n': text option '$key' needs a valid 'pattern'");
                }
                if (preg_match('/'.str_replace('/', '\\/', $pattern).'/', Ps::str($o->default)) !== 1) {
                    throw new KitException("piece.json of '$n': text option '$key' default does not match its pattern");
                }
            } else {
                $choices = Ps::list($o->choices ?? null);
                if (count($choices) < 2) {
                    throw new KitException("piece.json of '$n': option '$key' needs at least 2 choices");
                }
                if (! Ps::contains($choices, Ps::str($o->default))) {
                    throw new KitException("piece.json of '$n': option '$key' default '".Ps::str($o->default)."' is not one of choices");
                }
            }
            if (property_exists($o, 'var') && preg_match('/^[A-Z][A-Z0-9_]*$/', Ps::str($o->var)) !== 1) {
                throw new KitException("piece.json of '$n': option '$key' var must be upper-case letters, digits and underscores");
            }
            foreach (['structural', 'reversible'] as $b) {
                if (! property_exists($o, $b) || ! is_bool($o->$b)) {
                    throw new KitException("piece.json of '$n': option '$key' needs '$b' as true or false");
                }
            }
        }
        foreach (['legal', 'always'] as $b) {
            if (property_exists($info, $b) && ! is_bool($info->$b)) {
                throw new KitException("piece.json of '$n': $b must be true or false");
            }
        }
    }

    /** choice (default) or text. */
    public static function optionType(\stdClass $option): string
    {
        return Ps::eq(Ps::prop($option, 'type'), 'text') ? 'text' : 'choice';
    }

    /**
     * Resolves the requested modules plus their dependencies, dependencies first, skipping $skip (already installed).
     *
     * @param  list<string>  $requested
     * @param  list<string>  $skip
     * @return list<ResolvedModule>
     */
    public function resolve(array $requested, array $skip = []): array
    {
        $plan = [];
        $visiting = [];
        $visit = function (string $n) use (&$visit, &$plan, &$visiting, $skip): void {
            if (Ps::contains($skip, $n)) {
                return;
            }
            foreach ($plan as $done) {
                if (Ps::eq($done->name, $n)) {
                    return;
                }
            }
            if (isset($visiting[$n])) {
                throw new KitException("Module dependency cycle at '$n'");
            }
            $visiting[$n] = true;
            $info = $this->info($n);
            if (mb_strtolower(self::status($info)) === 'planned') {
                throw new KitException("Module '$n' is planned, not built yet. Put the need in the plan's \"unmet\" list.");
            }
            foreach (Ps::list($info->depends ?? null) as $dep) {
                if (Ps::truthy($dep)) {
                    $visit(Ps::str($dep));
                }
            }
            $plan[] = new ResolvedModule(
                name: $n,
                studly: self::studly($n),
                version: Ps::str($info->version),
                dir: $this->dir($n),
                group: Ps::str($info->group ?? null),
                env: array_values(Ps::list($info->env ?? null)),
                type: self::type($info),
                legal: ($info->legal ?? null) === true,
                conflicts: array_map('strval', Ps::list($info->conflicts ?? null)),
                options: array_values(Ps::list($info->options ?? null)),
                integrations: array_map('strval', Ps::list($info->integrations ?? null)),
                depends: array_values(array_map('strval', array_filter(Ps::list($info->depends ?? null), fn ($d) => Ps::truthy($d)))),
                queue: ($info->queue ?? null) === true,
                needsJwt: count(array_filter(Ps::list($info->env ?? null), fn ($e) => Ps::eq(Ps::prop($e, 'key'), 'JWT_SECRET'))) > 0,
                kind: $this->kind($n),
                template: array_values(array_map('strval', Ps::list($info->template ?? null))),
                always: ($info->always ?? null) === true,
                machine: array_values(array_map('strval', Ps::list(Ps::prop(Ps::prop($info, 'requires'), 'machine')))),
                secrets: array_values(array_map('strval', Ps::list(Ps::prop(Ps::prop($info, 'requires'), 'secrets')))),
            );
            unset($visiting[$n]);
        };
        foreach ($requested as $r) {
            if (Ps::truthy($r)) {
                $visit(mb_strtolower(trim($r)));
            }
        }

        return $plan;
    }

    /** @return list<string> sub-folders, full paths, in name order (case-insensitive) */
    private function subdirs(string $dir): array
    {
        $out = [];
        foreach ((is_dir($dir) ? scandir($dir) : false) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_dir($dir.DIRECTORY_SEPARATOR.$entry)) {
                $out[] = $dir.DIRECTORY_SEPARATOR.$entry;
            }
        }
        usort($out, fn ($a, $b) => strcasecmp(basename($a), basename($b)));

        return $out;
    }
}
