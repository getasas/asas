<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\Catalog\ResolvedModule;
use Kit\KitException;
use Kit\Plan\PlanResult;
use Kit\Support\Ps;

/**
 * Handover files of a new project: the plan copy (.docs/kit/kit.plan.json) and .docs/CUSTOM-WORK.md (the PowerShell installer,
 * "With a plan"), then .docs/getting-started.md with first-run steps, .docs/current-status.md and the module docs
 * (the PowerShell handover script). The project's docs folder is .docs/ (lead, 2026-12-14); the root holds no README.
 */
final class Handover
{
    /** The project's first-run guide, from the project root. */
    public const GETTING_STARTED = '.docs/getting-started.md';

    private const LABEL = '> Installed by Asas. The kit\'s install and test steps are left out here; first-run steps are in `.docs/getting-started.md`.';

    /** Where the client's document and its text go: local only (the project's .gitignore has .docs/private/). */
    public const BRD_DIR = '.docs/private/brd';

    /**
     * Copies the plan's brdFile (the client's document) and brdText (its text) into .docs/private/brd/, so the
     * document stays with the project without being committed or sent to the client's remote. Each is a full path
     * or a path relative to the plan's folder; one that is not found is left out (the plan still installs).
     *
     * @return list<string> the names of the client's document copied (not the text)
     */
    private static function copyBrd(string $target, mixed $p, string $planDir): array
    {
        $copied = [];
        foreach (['brdFile', 'brdText'] as $field) {
            $value = Ps::str(Ps::prop($p, $field));
            if ($value === '' || str_contains($value, "\0")) {
                continue;
            }
            $abs = preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/])#', $value) === 1 ? $value : Ps::joinPath($planDir, $value);
            $real = realpath($abs);
            if ($real === false || ! is_file($real)) {
                continue;
            }
            $dir = Ps::joinPath($target, str_replace('/', DIRECTORY_SEPARATOR, self::BRD_DIR));
            if (! is_dir($dir) && ! @mkdir($dir, 0777, true)) {
                continue;
            }
            $name = basename($real);
            if (@copy($real, Ps::joinPath($dir, $name)) && $field === 'brdFile') {
                $copied[] = $name;
            }
        }

        return $copied;
    }

    /** Copies the plan into the project as .docs/kit/kit.plan.json and writes .docs/CUSTOM-WORK.md from its unmet needs and assumptions. */
    public static function customWork(string $target, PlanResult $plan, string $planFile): void
    {
        $kitDir = Ps::joinPath($target, str_replace('/', DIRECTORY_SEPARATOR, ProjectState::KIT_DIR));
        if (! is_dir($kitDir)) {
            mkdir($kitDir, 0777, true);
        }
        if (! @copy($planFile, Ps::joinPath($kitDir, 'kit.plan.json'))) {
            throw new KitException("Cannot copy the plan $planFile into $target");
        }
        $cell = fn (mixed $t): string => str_replace(['|', "\r", "\n"], ['/', ' ', ' '], Ps::str($t));
        $p = $plan->plan;
        $source = ($p instanceof \stdClass && property_exists($p, 'source')) ? Ps::str($p->source) : 'unknown';
        $brd = self::copyBrd($target, $p, dirname($planFile));

        $md = [];
        $md[] = '# Custom work';
        $md[] = '';
        $md[] = "From the plan (`.docs/kit/kit.plan.json`, source: $source). These needs are not covered by a kit module.";
        foreach ($brd as $name) {
            $md[] = '';
            $md[] = "The client's document: `".self::BRD_DIR.'/'.$name.'` (local only: git ignores `.docs/private/`).';
        }
        $md[] = '';
        $md[] = '| Need | From the BRD | Planned kit module |';
        $md[] = '|---|---|---|';
        foreach (self::psArray(Ps::prop($p, 'unmet')) as $u) {
            $planned = ($u instanceof \stdClass && property_exists($u, 'planned') && Ps::truthy($u->planned)) ? Ps::str($u->planned) : '-';
            $md[] = '| '.$cell(Ps::prop($u, 'need')).' | '.$cell(Ps::prop($u, 'quote')).' | '.$planned.' |';
        }
        $md[] = '';
        $md[] = '## Assumptions to confirm with the client';
        $md[] = '';
        foreach (self::psArray(Ps::prop($p, 'assumptions')) as $a) {
            $md[] = '- '.Ps::str($a);
        }
        $docs = Ps::joinPath($target, '.docs');
        if (! is_dir($docs)) {
            mkdir($docs, 0777, true);
        }
        self::writeText(Ps::joinPath($docs, 'CUSTOM-WORK.md'), implode("\n", $md)."\n");
    }

    /**
     * Removes the kit-only "Install" and "Tests" sections from a module README copied into .docs/modules (the kit
     * already did those steps) and adds a one-line label under the first title.
     */
    public static function optimizeModuleDoc(string $path): void
    {
        $text = (string) file_get_contents($path);
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3); // ReadAllText drops the BOM
        }
        $out = [];
        $skip = false;
        $labelled = false;
        foreach (preg_split('/\r?\n/', $text) as $l) {
            if (preg_match('/^##\s+(Install|Tests)\s*$/iu', $l) === 1) {
                $skip = true;
                continue;
            }
            if ($skip && preg_match('/^#{1,2}\s/iu', $l) === 1) {
                $skip = false;
            }
            if ($skip) {
                continue;
            }
            $out[] = $l;
            if (! $labelled && preg_match('/^#\s/iu', $l) === 1) {
                $out[] = '';
                $out[] = self::LABEL;
                $labelled = true;
            }
        }
        self::writeText($path, self::trimEnd(implode("\n", $out))."\n");
    }

    /**
     * Writes .docs/getting-started.md and .docs/current-status.md and cleans .docs/modules. $modules are in install order; $date is
     * yyyy-MM-dd. Returns the queue warning to show the user (none when no module queues its work).
     *
     * @param  list<ResolvedModule>  $modules
     * @return list<string>
     */
    public static function write(string $target, string $name, string $client, array $modules, ?PlanResult $plan, string $postmanFile, string $date): array
    {
        $names = array_map(fn (ResolvedModule $m) => $m->name, $modules);
        $queue = array_values(array_map(fn (ResolvedModule $m) => $m->name, array_filter($modules, fn (ResolvedModule $m) => $m->queue)));
        $queueList = implode(', ', $queue);

        // Module docs
        $docs = Ps::joinPath($target, '.docs'.DIRECTORY_SEPARATOR.'modules');
        if (is_dir($docs)) {
            foreach (scandir($docs) ?: [] as $f) {
                $full = Ps::joinPath($docs, $f);
                if (is_file($full) && str_ends_with(strtolower($f), '.md') && ! str_starts_with($f, '_') && ! str_ends_with($f, ModuleFiles::FIRST_STEPS_SUFFIX)) {
                    self::optimizeModuleDoc($full);
                }
            }
        }

        // Getting started (the project's first-run guide; the root has no README)
        $r = [];
        $r[] = "# $name";
        $r[] = '';
        $r[] = "Laravel API for $client, started with Asas. The app is in `backend/`; project docs are in `.docs/`.";
        $r[] = '';
        $r[] = '## First run';
        $r[] = '';
        foreach (self::firstRun($modules, $postmanFile, $target) as $i => $step) {
            $r[] = ($i + 1).'. '.$step;
        }
        if (Ps::contains($names, 'payments')) {
            $r[] = '';
            $r[] = '## Payments';
            $r[] = '';
            $r[] = 'The stub gateway moves no real money; use it to test the flow. Set `PAYMENTS_RETURN_URL` in `backend/.env` to the page the customer returns to after paying (web page or app deep link); when empty it falls back to `APP_URL/payments/return`. A live gateway needs the client\'s keys and the checks in `.docs/DEPLOYMENT.md`.';
        }
        $r[] = '';
        $r[] = '## Where to read next';
        $r[] = '';
        if (file_exists(Ps::joinPath($target, '.docs'.DIRECTORY_SEPARATOR.'kit'.DIRECTORY_SEPARATOR.'kit.plan.json'))) {
            $r[] = '- `.docs/kit/kit.plan.json`: the approved plan (modules, options, assumptions).';
        }
        $r[] = '- `.docs/kit/kit.profile.json`: the modules and options this project was created with.';
        if (is_dir(Ps::joinPath($target, str_replace('/', DIRECTORY_SEPARATOR, self::BRD_DIR)))) {
            $r[] = '- `'.self::BRD_DIR.'/`: the client\'s document and its text (local only, not committed).';
        }
        $r[] = '- `.docs/current-status.md`: where the project is now.';
        if (file_exists(Ps::joinPath($target, '.docs'.DIRECTORY_SEPARATOR.'CUSTOM-WORK.md'))) {
            $r[] = '- `.docs/CUSTOM-WORK.md`: what the kit does not cover and still has to be built.';
        }
        // Each line only when the piece that owns the file is in this project.
        if (is_dir(Ps::joinPath($target, '.docs'.DIRECTORY_SEPARATOR.'modules'))) {
            $r[] = '- `.docs/modules/`: one guide per installed module.';
            foreach ($names as $module) {
                $steps = Ps::joinPath($target, '.docs'.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.$module.ModuleFiles::FIRST_STEPS_SUFFIX);
                if (is_file($steps)) {
                    $r[] = '- `.docs/modules/'.$module.ModuleFiles::FIRST_STEPS_SUFFIX.'`: '.self::firstLine($steps).'.';
                }
            }
        }
        if (file_exists(Ps::joinPath($target, '.docs'.DIRECTORY_SEPARATOR.'DEPLOYMENT.md'))) {
            $r[] = '- `.docs/DEPLOYMENT.md`: deploy and operate.';
        }
        if (! is_dir(Ps::joinPath($target, '.docs'))) {
            mkdir(Ps::joinPath($target, '.docs'), 0777, true);
        }
        self::writeText(Ps::joinPath($target, str_replace('/', DIRECTORY_SEPARATOR, self::GETTING_STARTED)), implode("\n", $r)."\n");

        // Current status: what was installed; never a claim that tests pass.
        $s = [];
        $s[] = '# Current status';
        $s[] = '';
        $s[] = "Updated: $date";
        $s[] = '';
        $s[] = '- Project created with Asas. The tests were not run at creation; run `php artisan test` in `backend/` before relying on them.';
        $s[] = '';
        $s[] = '## Installed modules';
        $s[] = '';
        foreach ($modules as $m) {
            $s[] = "- {$m->name} {$m->version}";
        }
        $s[] = '';
        $s[] = '## Next';
        $s[] = '';
        $unmet = $plan !== null ? self::psArray(Ps::prop($plan->plan, 'unmet')) : [];
        if ($unmet !== []) {
            $s[] = 'Custom work from the plan (details in `.docs/CUSTOM-WORK.md`):';
            $s[] = '';
            foreach ($unmet as $u) {
                $s[] = '- '.Ps::str(Ps::prop($u, 'need'));
            }
        } else {
            $s[] = '- Business work. Nothing built yet beyond the modules above.';
        }
        $s[] = '';
        $s[] = '## Open decisions';
        $s[] = '';
        $assume = $plan !== null ? self::psArray(Ps::prop($plan->plan, 'assumptions')) : [];
        if ($assume !== []) {
            foreach ($assume as $a) {
                $s[] = '- To confirm with the client: '.Ps::str($a);
            }
        } else {
            $s[] = 'None.';
        }
        $s[] = '';
        $s[] = '## Blockers';
        $s[] = '';
        $s[] = $queue !== [] ? "- A queue worker must run for $queueList (see `.docs/getting-started.md`)." : 'None.';
        self::writeText(Ps::joinPath($target, '.docs'.DIRECTORY_SEPARATOR.'current-status.md'), implode("\n", $s)."\n");

        return $queue !== []
            ? ["Queue: $queueList queue their work and the kit starts no worker. Run 'php artisan queue:work' (see .docs/getting-started.md)."]
            : [];
    }

    /**
     * The numbered "First run" steps of .docs/getting-started.md, in order and without their "N. " (markdown text). The
     * done event of `kit new` carries the same list (docs/KIT-EVENTS.md).
     *
     * @param  list<ResolvedModule>  $modules  in install order
     * @return list<string>
     */
    /** The production sentence names only a worker setup the project really has. */
    private static function queueInProduction(?string $target): string
    {
        $has = fn (string $rel) => $target !== null && is_file($target.DIRECTORY_SEPARATOR.'backend'.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel));
        if ($target === null || $has('ecosystem.yml')) {
            return 'In production use `backend/ecosystem.yml` (pm2) or your process manager.';
        }
        if ($has('supervisor/queue-worker.conf')) {
            return 'In production use `backend/supervisor/queue-worker.conf` (supervisor).';
        }
        if ($has('compose.production.yml')) {
            return 'In production the queue service of `backend/compose.production.yml` runs it.';
        }

        return 'In production run it under your process manager.';
    }

    public static function firstRun(array $modules, string $postmanFile, ?string $target = null): array
    {
        $names = array_map(fn (ResolvedModule $m) => $m->name, $modules);
        $queue = array_values(array_map(fn (ResolvedModule $m) => $m->name, array_filter($modules, fn (ResolvedModule $m) => $m->queue)));
        $queueList = implode(', ', $queue);

        $steps = [];
        $steps[] = 'Create an empty MySQL database and set `DB_*` in `backend/.env` (copy `backend/.env.example` if there is no `.env`).';
        // The kit already ran composer install, key:generate and (with identity) jwt:secret; they are needed again only after -SkipInstall.
        $jwt = array_filter($modules, fn (ResolvedModule $m) => $m->needsJwt) !== [] ? ' and `php artisan jwt:secret`' : '';
        $steps[] = "Dependencies and the app key are already installed (the kit ran `composer install` and `php artisan key:generate`$jwt). Run them in `backend/` only if the project was created with `--skip-install` or `vendor/` is missing.";
        $steps[] = 'In `backend/`: `php artisan migrate --seed`.';
        if (Ps::contains($names, 'identity')) {
            $steps[] = 'Local only: the seeders create one account per role with a known password (see `database/seeders/UserSeeder.php`). They do not run outside the local and testing environments; never use them in production.';
        }
        if ($queue !== []) {
            $steps[] = "**Start a queue worker** (in `backend/`): `php artisan queue:work`. The modules $queueList queue their work; without a worker nothing is sent or confirmed. ".self::queueInProduction($target);
        }
        $steps[] = '**Scheduler**: add one cron line so scheduled commands run: `* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1` (list them with `php artisan schedule:list`).';
        $steps[] = "In `backend/`: `php artisan serve`, then call `/api/v1/...`. Import `.docs/$postmanFile` into Postman for every route.";

        return $steps;
    }

    /** The first title of a Markdown file, without its #, as a sentence for a list ("Your first booking, step by step"). */
    private static function firstLine(string $path): string
    {
        foreach (preg_split('/\r?\n/', (string) file_get_contents($path)) ?: [] as $line) {
            if (preg_match('/^#\s+(.+)$/', $line, $m) === 1) {
                return trim($m[1]);
            }
        }

        return 'first steps';
    }

    /** `@($v)` as PowerShell gives it: a list stays a list, anything else (null too) becomes a one-item list. */
    private static function psArray(mixed $v): array
    {
        return is_array($v) ? array_values($v) : [$v];
    }

    /** .NET String.TrimEnd(): every trailing whitespace character (char.IsWhiteSpace), not NUL. */
    private static function trimEnd(string $s): string
    {
        return preg_replace('/[\s\x{85}\x{A0}\p{Z}]+\z/u', '', $s) ?? rtrim($s, " \t\n\r\x0B\f");
    }

    /** [IO.File]::WriteAllText with UTF-8 without BOM. */
    private static function writeText(string $path, string $text): void
    {
        if (@file_put_contents($path, $text) === false) {
            throw new KitException("Cannot write $path");
        }
    }
}
