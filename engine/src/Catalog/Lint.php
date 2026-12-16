<?php

declare(strict_types=1);

namespace Kit\Catalog;

use Kit\Install\Fs;
use Kit\KitException;
use Kit\Paths;
use Kit\Support\Ps;

/**
 * `kit catalog --lint`: the test of the rule every piece follows: an agent never reads an instruction about
 * something that is not installed (docs/PIECE-CONVENTIONS.md).
 *
 *   L_OWNER     a file of template/ outside backend/ has no owning piece, or a file has two; or a file a piece carries
 *               in its own files/ folder would land on a file of the template or of another piece that can be
 *               installed with it (the installer never writes over a file)
 *   L_GLOB      a "template" entry of a piece matches no file
 *   L_PROVIDES  a piece's "provides" does not list the rules, skills and agents it owns, or two pieces that can be
 *               installed together provide one name
 *   L_DEPENDS   "depends" or "conflicts" names something unknown, "depends" makes a cycle, or a piece needs two
 *               pieces that conflict
 *   L_SCOPE     a text of a piece names (in backticks) something other pieces provide, and none of them is the piece
 *               itself or one it depends on, directly or through another
 *
 * A piece's files are the files of template/ it owns plus the files it carries in pieces/<kind>/<name>/files/.
 *
 * Variants: two pieces that conflict with each other (declared on either side) are never in one project, so they may
 * provide the same name (the command `ship` from two delivery tools) and carry the same path (docs/DEPLOYMENT.md).
 * A reference is in scope when ANY piece that provides the name is in the dependencies.
 *   L_PRESET    a workspace preset names an unknown piece, or leaves out a piece one of its pieces needs
 *   L_TITLE     a module or piece has no title.en and title.ar (the name the web page and the wizard show), or two
 *               share one title
 *   L_TR_*      a message of the shell or of a translated module has no Arabic line, or a broken one
 *               (L_TR_MISSING, L_TR_ORPHAN, L_TR_EMPTY, L_TR_PLACEHOLDER, L_TR_NONLITERAL, L_TR_CLASH, L_TR_BARE,
 *               L_TR_FILE, L_TR_ALLOW: see TranslationLint)
 *   L_LANG_UNLOADED  a module has a lang folder that no service provider loads (see LangLoadLint)
 *   L_VERSION   a package module whose composer.json version is missing or differs from module.json (see VersionLint)
 *   L_MIGRATION_DATE  a module or template migration file dated after today (UTC) (see MigrationDateLint)
 *
 * Because every reference stays inside a piece's own dependencies, any selection the installer accepts (it adds what
 * a piece needs and refuses to leave out what is needed) has no dangling name. So the lint checks each piece once
 * and does not need to try the selections one by one.
 *
 * Limits: it reads names, not meaning: a sentence that describes a missing tool without a backticked name passes.
 * Text about backend modules is not judged. Shell scripts, PHP and JSON are not scanned.
 */
final class Lint
{
    /** Files of template/ that belong to no piece: always installed. */
    private const CORE = ['.docs/kit/kit.profile.json'];

    private readonly Catalog $catalog;

    private readonly string $template;

    public function __construct(private readonly string $kitRoot)
    {
        $this->catalog = new Catalog(Paths::modulesOptional($kitRoot));
        $this->template = $kitRoot.DIRECTORY_SEPARATOR.'template';
    }

    /** @return list<string> one line per problem: "<CODE>  <what is wrong>" */
    public function run(): array
    {
        $problems = [];
        $files = $this->templateFiles();
        $pieces = [];
        foreach ($this->catalog->pieceNames() as $name) {
            try {
                $pieces[$name] = $this->catalog->info($name);
            } catch (KitException $e) {
                $problems[] = 'L_DEPENDS  '.$e->getMessage();
            }
        }

        // Ownership
        $owner = [];
        $owned = [];
        foreach ($pieces as $name => $info) {
            $owned[$name] = [];
            foreach (Ps::list($info->template ?? null) as $entry) {
                $entry = str_replace('\\', '/', Ps::str($entry));
                $hit = array_values(array_filter($files, fn ($f) => str_ends_with($entry, '/**') ? str_starts_with($f, substr($entry, 0, -2)) : $f === $entry));
                if ($hit === []) {
                    $problems[] = "L_GLOB  $name: template entry '$entry' matches no file of template/";
                }
                foreach ($hit as $f) {
                    if (isset($owner[$f]) && $owner[$f] !== $name) {
                        $problems[] = "L_OWNER  template/$f is owned by two pieces: {$owner[$f]} and $name";
                    }
                    $owner[$f] = $name;
                    $owned[$name][] = $f;
                }
            }
        }
        // The files a piece carries itself (files/): they must not land on a file that can be there already
        $carried = [];
        $carrier = [];
        foreach ($pieces as $name => $info) {
            $carried[$name] = $this->carriedFiles($name);
            foreach ($carried[$name] as $f) {
                if (in_array($f, $files, true) && ! (isset($owner[$f]) && $this->conflict($pieces, $name, $owner[$f]))) {
                    $problems[] = "L_OWNER  $name carries $f, which is also a file of template/".(isset($owner[$f]) ? " (owned by {$owner[$f]})" : '').'. The installer never writes over a file: carry it only in a piece that conflicts with its owner';
                }
                foreach ($carrier[$f] ?? [] as $other) {
                    if (! $this->conflict($pieces, $name, $other)) {
                        $problems[] = "L_OWNER  $f is carried by two pieces that can be installed together: $other and $name";
                    }
                }
                $carrier[$f][] = $name;
            }
        }
        foreach ($files as $f) {
            if (! isset($owner[$f]) && ! str_starts_with($f, 'backend/') && ! in_array($f, self::CORE, true)) {
                $problems[] = "L_OWNER  template/$f belongs to no piece. Add it to the \"template\" list of the piece it is part of";
            }
        }

        // What each piece provides
        $provider = [];
        foreach ($pieces as $name => $info) {
            $all = [...$owned[$name], ...$carried[$name]];
            $mine = [
                'rules' => $this->namesUnder($all, '.claude/rules/', true),
                'skills' => $this->namesUnder($all, '.claude/skills/', false),
                'agents' => $this->namesUnder($all, '.claude/agents/', true),
            ];
            foreach ($mine as $what => $names) {
                $listed = array_map('strval', Ps::list(Ps::prop(Ps::prop($info, 'provides'), $what)));
                sort($names);
                sort($listed);
                if ($names !== $listed) {
                    $problems[] = "L_PROVIDES  $name: provides.$what is [".implode(', ', $listed).'] but its files give ['.implode(', ', $names).']';
                }
            }
            foreach (['rules', 'skills', 'agents', 'commands', 'paths'] as $what) {
                foreach (Ps::list(Ps::prop(Ps::prop($info, 'provides'), $what)) as $provided) {
                    $key = $what.':'.Ps::str($provided);
                    foreach ($provider[$key] ?? [] as $other) {
                        // Two variants of one thing (they conflict, so they are never in one project) may share a name.
                        if ($other !== $name && ! $this->conflict($pieces, $name, $other)) {
                            $problems[] = "L_PROVIDES  '".Ps::str($provided)."' ($what) is provided by two pieces that can be installed together: $other and $name. Make one conflict with the other, or rename";
                        }
                    }
                    if (! in_array($name, $provider[$key] ?? [], true)) {
                        $provider[$key][] = $name;
                    }
                }
            }
        }

        // Dependencies: known names, no cycle; the closure of each piece
        $closure = [];
        foreach ($pieces as $name => $info) {
            foreach (Ps::list($info->depends ?? null) as $dep) {
                if (! $this->catalog->has(Ps::str($dep))) {
                    $problems[] = "L_DEPENDS  $name depends on '".Ps::str($dep)."', which is not in the catalog";
                }
            }
            foreach (Ps::list($info->conflicts ?? null) as $c) {
                if (Ps::truthy($c) && ! $this->catalog->has(Ps::str($c))) {
                    $problems[] = "L_DEPENDS  $name conflicts with '".Ps::str($c)."', which is not in the catalog";
                }
            }
            try {
                $closure[$name] = array_map(fn (ResolvedModule $m) => $m->name, $this->catalog->resolve([$name]));
            } catch (KitException $e) {
                $problems[] = "L_DEPENDS  $name: ".$e->getMessage();
                $closure[$name] = [$name];
            }
            foreach ($closure[$name] as $a) {
                foreach ($closure[$name] as $b) {
                    if (strcmp($a, $b) < 0 && $this->conflict($pieces, $a, $b)) {
                        $problems[] = "L_DEPENDS  $name can never be installed: it needs $a and $b, which conflict";
                    }
                }
            }
        }

        // Scope: a piece's text names only itself and what it depends on
        foreach ($pieces as $name => $info) {
            $own = $this->catalog->dir($name).DIRECTORY_SEPARATOR.'files';
            $texts = [];
            foreach ($owned[$name] as $f) {
                $texts["template/$f"] = $this->template.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $f);
            }
            foreach ($carried[$name] as $f) {
                $texts["$name/files/$f"] = $own.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $f);
            }
            foreach ($texts as $label => $path) {
                if (! str_ends_with(mb_strtolower($label), '.md')) {
                    continue;
                }
                $lines = preg_split('/\R/', (string) file_get_contents($path)) ?: [];
                foreach ($lines as $i => $line) {
                    preg_match_all('/`([^`]+)`/', $line, $m);
                    foreach ($m[1] as $span) {
                        foreach ($this->refs($span, $provider) as [$what, $providers]) {
                            // In scope when any piece that provides the name is the piece itself or one it depends on.
                            if (array_filter($providers, fn ($other) => Ps::contains($closure[$name], $other)) === []) {
                                $other = implode(' or ', $providers);
                                $problems[] = "L_SCOPE  $label:".($i + 1).": `$span` names $what of the piece $other, which $name does not depend on. Move the sentence to $other, or add the dependency";
                            }
                        }
                    }
                }
            }
        }

        // Workspace presets
        $profiles = Paths::profiles($this->kitRoot);
        foreach (\Kit\Plan\Options::workspaces($profiles) as $w) {
            $list = \Kit\Plan\Options::workspacePieces($profiles, $w) ?? [];
            foreach ($list as $piece) {
                if (! isset($pieces[$piece])) {
                    $problems[] = "L_PRESET  workspace $w names '$piece', which is not a piece";

                    continue;
                }
                foreach ($closure[$piece] ?? [] as $needed) {
                    if ($this->catalog->kind($needed) !== 'module' && ! Ps::contains($list, $needed)) {
                        $problems[] = "L_PRESET  workspace $w has $piece but not $needed, which it needs";
                    }
                }
            }
            foreach ($pieces as $name => $info) {
                if (($info->always ?? null) === true && ! Ps::contains($list, $name)) {
                    $problems[] = "L_PRESET  workspace $w leaves out $name, which every project needs";
                }
            }
        }

        // Every module and piece has a title in English and Arabic, and no two share one.
        $problems = [...$problems, ...$this->titles()];

        // Every message of the shell and of the translated modules has its Arabic line (TranslationLint).
        $problems = [...$problems, ...(new TranslationLint($this->kitRoot))->run()];

        // A lang folder is loaded by a provider (LangLoadLint).
        $problems = [...$problems, ...(new LangLoadLint($this->kitRoot))->run()];

        // A package module has the same version in composer.json and module.json (VersionLint).
        $problems = [...$problems, ...(new VersionLint($this->kitRoot))->run()];

        // No migration is dated after today (MigrationDateLint).
        $problems = [...$problems, ...(new MigrationDateLint($this->kitRoot))->run()];

        return array_values(array_unique($problems));
    }

    /**
     * What a backticked span refers to: [what, providing pieces] for each provided name it uses.
     *
     * @param  array<string,list<string>>  $provider  "<what>:<name>" => the pieces that provide it
     * @return list<array{0:string, 1:list<string>}>
     */
    /** @return list<string> L_TITLE problems */
    private function titles(): array
    {
        $problems = [];
        $seen = [];
        foreach ($this->catalog->names() as $name) {
            $title = Ps::prop($this->catalog->rawInfo($name), 'title');
            foreach (['en', 'ar'] as $lang) {
                $t = $title instanceof \stdClass ? trim(Ps::str($title->$lang ?? null)) : '';
                if ($t === '') {
                    $problems[] = "L_TITLE  $name has no title.$lang: add \"title\": { \"en\": ..., \"ar\": ... } to its JSON";

                    continue;
                }
                $key = $lang.'|'.mb_strtolower($t);
                if (isset($seen[$key])) {
                    $problems[] = "L_TITLE  $name and {$seen[$key]} share the title.$lang '$t'";
                }
                $seen[$key] = $name;
            }
        }

        return $problems;
    }

    private function refs(string $span, array $provider): array
    {
        $span = trim($span);
        $norm = str_replace('\\', '/', $span);
        $out = [];
        foreach ($provider as $key => $providers) {
            [$what, $name] = explode(':', $key, 2);
            $hit = match ($what) {
                'rules', 'skills', 'agents' => $span === $name,
                'commands' => $span === $name || str_starts_with($span, $name.' '),
                default => $norm === $name || $norm === rtrim($name, '/') || str_contains($norm, $name),
            };
            if ($hit) {
                $out[$key] = ["the ".rtrim($what, 's')." $name", $providers];
            }
        }
        // A folder that a longer matched path sits in does not count: `gitship/deploy.sh` is the deploy piece's file,
        // not the gitship piece's folder gitship/.
        foreach (array_keys($out) as $key) {
            [$what, $name] = explode(':', $key, 2);
            if (in_array($what, ['rules', 'skills', 'agents', 'commands'], true) || ! str_ends_with($name, '/')) {
                continue;
            }
            foreach (array_keys($out) as $other) {
                [$w2, $n2] = explode(':', $other, 2);
                if ($other !== $key && ! in_array($w2, ['rules', 'skills', 'agents', 'commands'], true) && strlen($n2) > strlen($name) && str_starts_with($n2, $name)) {
                    unset($out[$key]);
                    break;
                }
            }
        }

        return array_values($out);
    }

    /**
     * @param  list<string>  $files
     * @return list<string> the rule, skill or agent names under a prefix (a file name without .md, or a folder name)
     */
    private function namesUnder(array $files, string $prefix, bool $isFile): array
    {
        $names = [];
        foreach ($files as $f) {
            if (! str_starts_with($f, $prefix)) {
                continue;
            }
            $rest = substr($f, strlen($prefix));
            $names[] = $isFile ? preg_replace('/\.md$/', '', $rest) : explode('/', $rest)[0];
        }

        return array_values(array_unique(array_filter($names, fn ($n) => $n !== '' && ! str_contains((string) $n, '/') && $n !== 'README')));
    }

    /**
     * Do two pieces conflict? Declared on either side is enough.
     *
     * @param  array<string,\stdClass>  $pieces
     */
    private function conflict(array $pieces, string $a, string $b): bool
    {
        $names = fn (string $p) => isset($pieces[$p]) ? array_map(fn ($c) => mb_strtolower(Ps::str($c)), Ps::list($pieces[$p]->conflicts ?? null)) : [];

        return $a !== $b && (in_array(mb_strtolower($b), $names($a), true) || in_array(mb_strtolower($a), $names($b), true));
    }

    /** @return list<string> the files a piece carries in its own files/ folder, relative to the project root, with / */
    private function carriedFiles(string $piece): array
    {
        $dir = $this->catalog->dir($piece).DIRECTORY_SEPARATOR.'files';
        $out = [];
        foreach (is_dir($dir) ? Fs::files($dir) : [] as $file) {
            $out[] = str_replace('\\', '/', ltrim(substr($file, strlen($dir)), '/\\'));
        }
        sort($out);

        return $out;
    }

    /** @return list<string> every file of template/, relative with /, without vendor, node_modules and .git */
    private function templateFiles(): array
    {
        $out = [];
        foreach (Fs::files($this->template, ['vendor', 'node_modules', '.git']) as $file) {
            $out[] = str_replace('\\', '/', ltrim(substr($file, strlen($this->template)), '/\\'));
        }
        sort($out);

        return $out;
    }
}
