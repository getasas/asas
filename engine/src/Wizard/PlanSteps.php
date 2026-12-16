<?php

declare(strict_types=1);

namespace Kit\Wizard;

use Kit\KitException;
use KitUi\PlanPaths;
use KitUi\UiError;

// Open, save and the destination folder follow the page's rules, read as they are (engine/README.md, kit wizard).
if (is_file(dirname(__DIR__, 3).'/web/server/PlanPaths.php')) {
    require_once dirname(__DIR__, 3).'/web/server/PlanPaths.php';
}

/**
 * Steps 1 to 7 of `kit wizard` and the destination part of step 8 (engine/README.md, "kit wizard"): start or open a
 * plan, then the plan menu (modules, options, check, preview, save, create, quit). It edits the plan object as the kit
 * ui page does and asks the engine about everything else: what is installed, added or refused comes from the check and
 * the preview; names, descriptions, options and legal flags come from the catalog.
 */
final class PlanSteps
{
    public const PICKED = 'Picked in the terminal wizard';

    public const LEFT_OUT = 'Left out in the terminal wizard';

    public const CHOSEN = 'Chosen in the terminal wizard';

    /** The heading of modules that have no topic ("group" empty). */
    public const OTHER_TOPIC = 'Other';

    /** A plan file over this size is refused (as the page's open). */
    private const MAX_FILE = 1048576;

    private const JSON_FILE = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /** @var array<string,array>|null catalog modules by name */
    private ?array $modules = null;

    public function __construct(
        private readonly Io $io,
        private readonly EngineCalls $engine,
        private readonly PlanPaths $paths,
        private readonly string $cwd,
    ) {
    }

    /** Step 1. With $planPath: open it (on a refused path or bad JSON print the error and fall back to the start menu). */
    public function start(?string $planPath = null): PlanSession
    {
        if ($planPath !== null && trim($planPath) !== '') {
            $session = $this->open($planPath);
            if ($session !== null) {
                return $session;
            }
        }
        while (true) {
            $this->io->title('Start');
            $pick = $this->io->choose('Choose', ['n' => 'A new plan', 'o' => 'Open a plan file']);
            if ($pick === 'n') {
                return $this->newPlan();
            }
            $path = $this->io->ask('Full path of the plan file (.json)');
            if ($path !== '' && ($session = $this->open($path)) !== null) {
                return $session;
            }
        }
    }

    /** Steps 2-8 (the plan menu loop) up to a confirmed destination for Create. Null when the user quits. */
    public function menu(PlanSession $s): ?ReadyPlan
    {
        if ($s->check === null) {
            $this->review($s);
        }
        while (true) {
            $this->status($s);
            $pick = $this->io->choose('Choose', [
                '1' => 'Modules',
                '2' => 'Options',
                '3' => 'Check',
                '4' => 'Preview',
                '5' => 'Save',
                '6' => 'Create the project',
                'p' => 'Project name, client and preset',
                'w' => 'Workspace: with the AI layer (full) or without it (none)',
                'q' => 'Quit',
            ]);
            switch ($pick) {
                case '1':
                    $this->modulesStep($s);
                    break;
                case '2':
                    $this->optionsStep($s);
                    break;
                case '3':
                    $this->io->title('Check');
                    $this->review($s);
                    break;
                case '4':
                    $this->previewStep($s);
                    break;
                case '5':
                    $this->io->title('Save');
                    $this->save($s);
                    break;
                case 'w':
                    $this->io->title('Workspace');
                    if ($this->editWorkspace($s)) {
                        $this->review($s);
                    }
                    break;
                case 'p':
                    $this->io->title('Project name, client and preset');
                    if ($this->editBasics($s)) {
                        $this->review($s);
                    }
                    break;
                case '6':
                    $ready = $this->create($s);
                    if ($ready !== null) {
                        return $ready;
                    }
                    break;
                default:
                    if (! $s->dirty || $this->io->confirm('The plan has unsaved changes. Quit without saving?', false)) {
                        return null;
                    }
            }
        }
    }

    // ---------- step 1: new and open ----------

    private function newPlan(): PlanSession
    {
        $project = $this->io->ask('Project name (the folder name: lowercase letters, digits and dashes)', null, function (string $a): string {
            if ($a === '') {
                throw new \InvalidArgumentException('Type a project name, for example client-app.');
            }

            return $a;
        });
        $client = $this->io->ask('Client name', 'Client');

        return PlanSession::fresh($project, $client, $this->askPreset('standard'));
    }

    /** A preset from the catalog, numbered; $current is the default. */
    private function askPreset(string $current): string
    {
        $presets = array_map('strval', array_keys($this->catalog()['presets'] ?? []));
        if ($presets === []) {
            return $this->io->ask('Preset', $current);
        }
        $menu = [];
        $default = null;
        foreach ($presets as $i => $name) {
            $menu[(string) ($i + 1)] = $name.' ('.$this->plural(count($this->presetList($name, '')), 'module').')';
            if ($name === $current) {
                $default = (string) ($i + 1);
            }
        }
        $this->io->line('Preset (the starting set of modules):');

        return $presets[(int) $this->io->choose('Preset', $menu, $default ?? '1') - 1];
    }

    /**
     * Menu [p]: the project name, client and preset of the plan (the page edits the same fields). Modules and without
     * stay as they are after a preset change; the check shows what no longer fits. Returns whether anything changed.
     */
    private function editBasics(PlanSession $s): bool
    {
        $project = $this->io->ask('Project name', $s->project() !== '' ? $s->project() : null, function (string $a): string {
            if ($a === '') {
                throw new \InvalidArgumentException('Type a project name, for example client-app.');
            }

            return $a;
        });
        $client = $this->io->ask('Client name', $s->client() !== '' ? $s->client() : 'Client');
        $preset = $this->askPreset($s->preset());
        $changed = false;
        foreach (['project' => $project, 'client' => $client, 'preset' => $preset] as $field => $value) {
            if (($s->plan->{$field} ?? null) !== $value) {
                $s->plan->{$field} = $value;
                $changed = true;
            }
        }
        if ($changed) {
            $s->dirty = true;
        }

        return $changed;
    }

    /**
     * Menu [w]: what the project gets beside the backend. full: the AI rules, skills, agents and hooks, the docs and
     * the tools. none: the same without the AI layer. One piece is left out or put back in Modules, like a module.
     */
    private function editWorkspace(PlanSession $s): bool
    {
        $names = array_map('strval', array_keys($this->catalog()['workspaces'] ?? []));
        if ($names === []) {
            $this->io->line('This kit has no workspace presets.', 'warn');

            return false;
        }
        $words = ['full' => 'everything: AI rules, skills, agents and hooks, docs, git delivery, CI and deploy', 'none' => 'no AI layer: docs, git delivery, CI and deploy only'];
        $menu = [];
        $default = null;
        foreach ($names as $i => $name) {
            $menu[(string) ($i + 1)] = $name.(isset($words[$name]) ? '  ('.$words[$name].')' : '').($name === $s->workspace() ? ' (now)' : '');
            if ($name === $s->workspace()) {
                $default = (string) ($i + 1);
            }
        }
        $picked = $names[(int) $this->io->choose('Workspace', $menu, $default ?? '1') - 1];
        if ($picked === $s->workspace()) {
            return false;
        }
        $s->setWorkspace($picked);
        $this->io->line('Workspace: '.$picked.'. Leave one piece out, or put one back, in Modules.', 'ok');

        return true;
    }

    /** Opens a plan file with the page's rules; prints the error and returns null when it is refused. */
    private function open(string $path): ?PlanSession
    {
        try {
            $real = $this->paths->forOpen($this->absolute($path));
            if ((int) filesize($real) > self::MAX_FILE) {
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
        } catch (UiError $e) {
            $this->io->line($e->errorCode.'  '.$e->getMessage(), 'error');

            return null;
        }

        $session = new PlanSession($plan, $real, false);
        $this->io->line('Opened '.$real, 'ok');
        $this->brdSummary($session);

        return $session;
    }

    /** A plan from a BRD: its file, the assumption and custom-work counts, and whether the quotes were checked. */
    private function brdSummary(PlanSession $s): void
    {
        $p = $s->plan;
        if (($p->source ?? null) !== 'brd' && ! isset($p->brdFile)) {
            return;
        }
        $file = PlanSession::text($p->brdFile ?? '');
        $this->io->line('From a BRD: '.($file !== '' ? $file : '(file not named)'));
        $assumptions = is_array($p->assumptions ?? null) ? count($p->assumptions) : 0;
        $unmet = is_array($p->unmet ?? null) ? count($p->unmet) : 0;
        $this->io->line('  '.$this->plural($assumptions, 'assumption').', '.$this->plural($unmet, 'custom-work need'));
        $q = $p->quoteCheck ?? null;
        if ($q instanceof \stdClass) {
            $line = 'Quotes checked: '.PlanSession::text($q->found ?? '').' of '.PlanSession::text($q->checked ?? '').' found';
            if (! empty($q->unverified)) {
                $line .= ', '.PlanSession::text($q->unverified).' left to check by hand';
            }
            if (isset($q->date)) {
                $line .= ' ('.PlanSession::text($q->date).')';
            }
            $this->io->line('  '.$line, 'ok');
        } else {
            $this->io->line('  Quotes not checked against the BRD text', 'warn');
        }
    }

    // ---------- step 2: status and the engine's answers ----------

    private function status(PlanSession $s): void
    {
        $this->io->title('Plan: '.$s->project());
        $saved = $s->path === null ? 'not saved' : 'saved: '.$s->path.($s->dirty ? ' (unsaved changes)' : '');
        // Backend modules and the pieces beside the backend (AI packs, docs, tools) are counted apart.
        $catalog = $this->catalogModules();
        $installed = $this->installed($s);
        $pieces = count(array_filter($installed, fn ($n) => (($catalog[$n]['kind'] ?? 'module') !== 'module')));
        $this->io->line('Client '.$s->client().', preset '.$s->preset().', workspace '.$s->workspace().', '.$this->plural(count($installed) - $pieces, 'module').', '.$this->plural($pieces, 'piece')
            .', check: '.$this->checkWord($s).', '.$saved);
    }

    private function checkWord(PlanSession $s): string
    {
        if ($s->check === null) {
            return 'not done';
        }
        $errors = count($s->check['errors'] ?? []);
        $warnings = count($s->check['warnings'] ?? []);
        if ($s->checkOk()) {
            return 'OK'.($warnings > 0 ? ', '.$this->plural($warnings, 'warning') : '');
        }

        return $this->plural($errors, 'error').', '.$this->plural($warnings, 'warning');
    }

    /** Checks the plan again (and previews it when the check passes), then prints the errors and warnings. */
    private function review(PlanSession $s): void
    {
        try {
            $s->check = $this->engine->check($s->plan);
            $s->preview = $s->checkOk() ? $this->engine->preview($s->plan) : null;
        } catch (KitException|\JsonException $e) {
            $s->check = null;
            $s->preview = null;
            $this->io->line('The engine could not check the plan: '.$e->getMessage(), 'error');

            return;
        }
        $this->problems($s);
    }

    /** The last check's errors (red) and warnings (yellow) as the engine gives them, then the result. */
    private function problems(PlanSession $s): void
    {
        if ($s->check === null) {
            $this->io->line('The plan has not been checked.', 'warn');

            return;
        }
        foreach ($s->check['errors'] ?? [] as $line) {
            $this->io->line((string) $line, 'error');
        }
        foreach ($s->check['warnings'] ?? [] as $line) {
            $this->io->line((string) $line, 'warn');
        }
        if (! $s->checkOk()) {
            $this->io->line($this->plural(count($s->check['errors'] ?? []), 'error'), 'error');

            return;
        }
        if (! $s->previewOk()) {
            $this->io->line('The preview refused the plan:', 'error');
            foreach ($s->preview['errors'] ?? [] as $line) {
                $this->io->line((string) $line, 'error');
            }

            return;
        }
        $this->io->line('Plan OK', 'ok');
    }

    // ---------- step 3: modules ----------

    private function modulesStep(PlanSession $s): void
    {
        $show = true;
        while (true) {
            if ($show) {
                $rows = $this->moduleRows($s);
            }
            $show = false;
            $count = count($rows);
            $answer = $this->io->ask('Number to change, "i <number>" to see a module, Enter to go back', null, function (string $a) use ($count): string {
                if ($a === '' || (preg_match('/^i?\s*(\d+)$/i', $a, $m) && (int) $m[1] >= 1 && (int) $m[1] <= $count)) {
                    return $a;
                }
                throw new \InvalidArgumentException('Type a number from 1 to '.$count.', "i <number>", or press Enter to go back.');
            });
            if ($answer === '') {
                return;
            }
            preg_match('/^(i?)\s*(\d+)$/i', $answer, $m);
            $row = $rows[(int) $m[2]];
            if ($m[1] !== '') {
                $this->moduleInfo($row);
                continue;
            }
            if ($this->toggleModule($s, $row)) {
                $this->review($s);
                $show = true;
            }
        }
    }

    /**
     * Modules under their topic (module.json "group"), topics sorted by name; modules without a topic (an older catalog)
     * come last under "Other". The same rule as the kit ui page.
     *
     * @param  list<array>  $mods
     * @return array<string,list<array>> topic => modules, in catalog order inside a topic
     */
    /** The English title of a catalog entry, or its name when it has none. */
    public static function titleOf(array $m): string
    {
        $t = trim(PlanSession::text($m['title']['en'] ?? ''));

        return $t !== '' ? $t : PlanSession::text($m['name'] ?? '');
    }

    public static function byTopic(array $mods): array
    {
        $topics = [];
        $other = [];
        foreach ($mods as $m) {
            $topic = trim(PlanSession::text($m['group'] ?? ''));
            if ($topic === '') {
                $other[] = $m;
            } else {
                $topics[$topic][] = $m;
            }
        }
        uksort($topics, fn ($a, $b) => strcasecmp((string) $a, (string) $b));
        $out = [];
        foreach ($topics as $topic => $list) {
            $out[(string) $topic] = $list;
        }
        if ($other !== []) {
            $out[self::OTHER_TOPIC] = array_merge($out[self::OTHER_TOPIC] ?? [], $other);
        }

        return $out;
    }

    /**
     * Prints the app modules, then the workspace pieces, each split into "in the preset" and "optional" (under topic headings), then plan entries the
     * catalog does not know.
     *
     * @return array<int,array{kind:string,module?:array,field?:string,name:string}> rows by number
     */
    private function moduleRows(PlanSession $s): array
    {
        $preset = $this->presetList($s->preset(), $s->workspace());
        $installed = array_flip($this->installed($s));
        $addedBy = $s->check['addedBy'] ?? [];
        $groups = ['module' => [[], []], 'piece' => [[], []]];
        foreach ($this->catalogModules() as $name => $m) {
            $groups[($m['kind'] ?? 'module') === 'module' ? 'module' : 'piece'][in_array($name, $preset, true) ? 0 : 1][] = $m;
        }

        $this->io->title('Modules');
        $this->io->line('[x] installed  [+] added because another module needs it  [-] left out of the preset  [ ] not chosen', 'dim');
        $rows = [];
        $n = 0;
        $sections = [
            ['App modules in the preset ('.$s->preset().')', $groups['module'][0]],
            ['Optional app modules', $groups['module'][1]],
            ['Workspace pieces (workspace '.$s->workspace().')', $groups['piece'][0]],
            ['Optional workspace pieces', $groups['piece'][1]],
        ];
        foreach ($sections as [$heading, $mods]) {
            $this->io->title($heading);
            if ($mods === []) {
                $this->io->line('  (none)', 'dim');
            }
            foreach (self::byTopic($mods) as $topic => $list) {
                $this->io->line('  '.$topic, 'step');
                foreach ($list as $m) {
                    $rows[++$n] = ['kind' => 'module', 'module' => $m, 'name' => $m['name']];
                    $this->moduleLine($s, $n, $m, isset($installed[$m['name']]), in_array($m['name'], $preset, true), $addedBy);
                }
            }
        }

        $unknown = [];
        foreach (['modules', 'without'] as $field) {
            foreach ($s->list($field) as $e) {
                $name = PlanSession::text($e->name ?? '');
                if (! isset($this->catalogModules()[$name])) {
                    $unknown[] = [$field, $name, PlanSession::text($e->reason ?? '')];
                }
            }
        }
        if ($unknown !== []) {
            $this->io->title('In the plan but not in the catalog');
            foreach ($unknown as [$field, $name, $reason]) {
                $rows[++$n] = ['kind' => 'unknown', 'field' => $field, 'name' => $name];
                $this->io->line(sprintf('%3d [?] %s  (%s; its number removes it from the plan)', $n, $name !== '' ? $name : '(no name)', $field === 'modules' ? 'picked' : 'left out'));
                if ($reason !== '') {
                    $this->io->line('        '.$reason, 'dim');
                }
            }
        }

        return $rows;
    }

    private function moduleLine(PlanSession $s, int $n, array $m, bool $installed, bool $inPreset, array $addedBy): void
    {
        $name = (string) $m['name'];
        $picked = $s->entry('modules', $name);
        $leftOut = $s->entry('without', $name);
        $neededBy = isset($addedBy[$name]) ? PlanSession::text($addedBy[$name]) : null;
        $addedOnly = $neededBy !== null && $installed && $picked === null && ! $inPreset;

        $mark = match (true) {
            $leftOut !== null => '[-]',
            $addedOnly => '[+]',
            $installed => '[x]',
            default => '[ ]',
        };
        $flags = [];
        if ($m['legal'] ?? false) {
            $flags[] = '(legal)';
        }
        if (($m['status'] ?? '') === 'planned') {
            $flags[] = '(planned: not built)';
        }
        if (! empty($m['depends'])) {
            $flags[] = 'needs: '.implode(', ', $m['depends']);
        }
        $this->io->line(sprintf('%3d %s %s', $n, $mark, $name).($flags !== [] ? '  '.implode('  ', $flags) : ''), $installed && $leftOut === null ? null : 'dim');
        $this->io->line('        '.$this->shorten(self::titleOf($m).': '.PlanSession::text($m['description'] ?? '')), 'dim');
        if ($addedOnly) {
            $this->io->line('        added: needed by '.$neededBy);
        }
        if ($picked !== null) {
            $this->io->line('        picked: '.PlanSession::text($picked->reason ?? ''));
        }
        if ($leftOut !== null) {
            $this->io->line('        left out: '.PlanSession::text($leftOut->reason ?? ''));
        }
    }

    /**
     * The page's pick and unpick: an installed module goes out (a preset one into "without"), another one comes in
     * (back from "without", or into "modules"). A module added only because another needs it, or a planned module, is
     * not toggled. Returns whether the plan changed.
     */
    private function toggleModule(PlanSession $s, array $row): bool
    {
        $name = $row['name'];
        if ($row['kind'] === 'unknown') {
            $s->removeEntry($row['field'], $name);
            $this->io->line('Removed '.$name.' from the plan.', 'ok');

            return true;
        }
        $m = $row['module'];
        $inPreset = in_array($name, $this->presetList($s->preset(), $s->workspace()), true);
        $installed = in_array($name, $this->installed($s), true);
        $picked = $s->entry('modules', $name);
        $leftOut = $s->entry('without', $name);
        $neededBy = $s->check['addedBy'][$name] ?? null;
        $addedOnly = $neededBy !== null && $installed && $picked === null && ! $inPreset;

        if ($addedOnly && $leftOut === null) {
            $this->io->line($name.' is added because '.PlanSession::text($neededBy).' needs it. To remove it, take out '.PlanSession::text($neededBy).'.', 'warn');

            return false;
        }
        if (($m['status'] ?? '') === 'planned' && $picked === null && $leftOut === null) {
            $this->io->line($name.' is planned: not built yet, so it cannot be installed.', 'warn');

            return false;
        }

        if ($installed) {
            $s->removeEntry('modules', $name);
            if ($inPreset) {
                $s->addEntry('without', $name, $this->io->ask('Why leave out '.$name, self::LEFT_OUT));
                $this->io->line('Left out: '.$name, 'ok');
            } else {
                $this->io->line('Taken out: '.$name, 'ok');
            }

            return true;
        }
        $s->removeEntry('without', $name);
        if (! $inPreset) {
            $s->addEntry('modules', $name, $this->io->ask('Why pick '.$name, self::PICKED));
            $this->io->line('Picked: '.$name, 'ok');
        } else {
            $this->io->line('Put back: '.$name, 'ok');
        }

        return true;
    }

    private function moduleInfo(array $row): void
    {
        if ($row['kind'] === 'unknown') {
            $this->io->line($row['name'].': the kit has no module by this name.', 'warn');

            return;
        }
        $m = $row['module'];
        $this->io->title(self::titleOf($m).' ['.$m['name'].'] ('.PlanSession::text($m['status'] ?? '').')'.(($m['legal'] ?? false) ? '  (legal)' : ''));
        $this->io->line(PlanSession::text($m['description'] ?? ''));
        $covers = $m['covers'] ?? [];
        if (! empty($covers['en'])) {
            $this->io->line('Covers: '.implode(', ', $covers['en']));
        }
        if (! empty($covers['ar'])) {
            $this->io->line(implode('، ', $covers['ar']));
        }
        $this->io->line('Needs: '.(empty($m['depends']) ? '(nothing)' : implode(', ', $m['depends'])));
        $this->io->line('Conflicts with: '.(empty($m['conflicts']) ? '(nothing)' : implode(', ', $m['conflicts'])));
        if (! empty($m['integrations'])) {
            $this->io->line('Works with: '.implode('; ', $m['integrations']));
        }
        if (empty($m['options'])) {
            $this->io->line('Options: (none)');

            return;
        }
        $this->io->line('Options:');
        foreach ($m['options'] as $o) {
            $this->io->line('  '.$o['id'].': '.$this->choiceText($o).$this->optionFlags($o));
            $this->io->line('    '.PlanSession::text($o['question'] ?? ''), 'dim');
        }
    }

    // ---------- step 4: options, country, client confirmed ----------

    private function optionsStep(PlanSession $s): void
    {
        $show = true;
        while (true) {
            if ($show) {
                [$rows, $acks] = $this->optionRows($s);
            }
            $show = false;
            $count = count($rows);
            $ackCount = count($acks);
            $answer = $this->io->ask('Number to change, "c" for the country, "a <number>" for client confirmed, Enter to go back', null, function (string $a) use ($count, $ackCount): string {
                if ($a === '' || strcasecmp($a, 'c') === 0) {
                    return $a;
                }
                if (preg_match('/^(\d+)$/', $a, $m) && (int) $m[1] >= 1 && (int) $m[1] <= $count) {
                    return $a;
                }
                if (preg_match('/^a\s*(\d+)$/i', $a, $m) && (int) $m[1] >= 1 && (int) $m[1] <= $ackCount) {
                    return $a;
                }
                throw new \InvalidArgumentException('Type an option number'.($count > 0 ? ' (1 to '.$count.')' : '').', "c", "a <number>"'
                    .($ackCount > 0 ? ' (1 to '.$ackCount.')' : '').', or press Enter to go back.');
            });
            if ($answer === '') {
                return;
            }
            if (strcasecmp($answer, 'c') === 0) {
                $changed = $this->country($s);
            } elseif (preg_match('/^a\s*(\d+)$/i', $answer, $m)) {
                $key = $acks[(int) $m[1]];
                $on = ! in_array($key, $s->acknowledged(), true);
                $s->setAck($key, $on);
                $this->io->line($key.': '.($on ? 'the client confirmed it' : 'not confirmed'), 'ok');
                $changed = true;
            } else {
                $row = $rows[(int) $answer];
                if ($row['kind'] === 'stray') {
                    $s->removeOption($row['id']);
                    $this->io->line('Removed '.$row['id'].' from the plan.', 'ok');
                    $changed = true;
                } else {
                    $changed = $this->changeOption($s, $row['option']);
                }
            }
            if ($changed) {
                $this->review($s);
                $show = true;
            }
        }
    }

    /**
     * Prints the options of every installed module, plan options the catalog or the install does not know, the country
     * and the legal keys that apply.
     *
     * @return array{0:array<int,array{kind:string,option?:array,id:string}>,1:array<int,string>} option rows and
     *                                                                                             legal keys by number
     */
    private function optionRows(PlanSession $s): array
    {
        $installed = $this->installed($s);
        $effective = $s->check['options'] ?? [];
        $planOptions = $s->options();

        $this->io->title('Options');
        $rows = [];
        $shown = [];
        $n = 0;
        foreach ($this->catalogModules() as $name => $m) {
            if (! in_array($name, $installed, true) || empty($m['options'])) {
                continue;
            }
            $this->io->line('  '.$name, 'step');
            foreach ($m['options'] as $o) {
                $id = (string) $o['id'];
                $shown[$id] = true;
                $rows[++$n] = ['kind' => 'option', 'option' => $o, 'id' => $id];
                $value = $this->optionValue($s, $o, $effective);
                $choices = array_map([PlanSession::class, 'text'], $o['choices'] ?? []);
                $isText = ($o['type'] ?? '') === 'text';
                $flags = $this->optionFlags($o);
                if (! $isText && ! in_array($value, $choices, true)) {
                    $flags .= '  (not a choice)';
                }
                if (array_key_exists($id, $planOptions)) {
                    $flags .= '  (set in the plan)';
                }
                $this->io->line(sprintf('%3d %s = %s', $n, $id, $value).$flags);
                $this->io->line('      '.PlanSession::text($o['question'] ?? ''), 'dim');
                $this->io->line($isText ? '      any text (default: '.PlanSession::text($o['default'] ?? '').')' : '      choices: '.$this->choiceText($o), 'dim');
                $entry = $planOptions[$id] ?? null;
                if ($entry instanceof \stdClass && isset($entry->reason)) {
                    $this->io->line('      why: '.PlanSession::text($entry->reason), 'dim');
                }
            }
        }
        if ($n === 0) {
            $this->io->line('None of the modules to install has options.', 'dim');
        }

        $stray = array_values(array_filter(array_keys($planOptions), fn ($id) => ! isset($shown[(string) $id])));
        if ($stray !== []) {
            $this->io->title('In the plan for modules not installed or not in the catalog');
            foreach ($stray as $id) {
                $id = (string) $id;
                $rows[++$n] = ['kind' => 'stray', 'id' => $id];
                $this->io->line(sprintf('%3d %s = %s  (its number removes it from the plan)', $n, $id, (string) $s->optionValue($id)));
            }
        }

        $country = PlanSession::text($s->plan->country ?? '');
        $this->io->title('Country');
        $this->io->line('  c   '.($country === '' ? 'sa (the default)' : $country));

        $this->io->title('Client confirmed');
        $this->io->line('A tick means the client confirmed it in writing (legal or licensing weight).', 'dim');
        $acks = [];
        $acknowledged = $s->acknowledged();
        $a = 0;
        foreach ($this->legalKeys($s, $installed, $effective) as $key => $kind) {
            $acks[++$a] = $key;
            $this->io->line(sprintf('  a%-3d %s %s  (%s)', $a, in_array($key, $acknowledged, true) ? '[x]' : '[ ]', $key, $kind));
        }
        if ($a === 0) {
            $this->io->line('  Nothing with legal weight applies.', 'dim');
        }

        return [$rows, $acks];
    }

    /** The value shown for an option: the plan's, else the check's, else the default. */
    private function optionValue(PlanSession $s, array $o, array $effective): string
    {
        $id = (string) $o['id'];

        return $s->optionValue($id) ?? (array_key_exists($id, $effective) ? PlanSession::text($effective[$id]) : PlanSession::text($o['default'] ?? ''));
    }

    /**
     * The keys the user may tick: installed legal modules, legal options off their default, and keys already in
     * "acknowledged".
     *
     * @param  list<string>  $installed
     * @return array<string,string> key => what it is
     */
    private function legalKeys(PlanSession $s, array $installed, array $effective): array
    {
        $keys = [];
        foreach ($this->catalogModules() as $name => $m) {
            if (in_array($name, $installed, true) && ($m['legal'] ?? false)) {
                $keys[$name] = 'module';
            }
        }
        foreach ($this->catalogModules() as $name => $m) {
            if (! in_array($name, $installed, true)) {
                continue;
            }
            foreach ($m['options'] ?? [] as $o) {
                if (($o['legal'] ?? false) && $this->optionValue($s, $o, $effective) !== PlanSession::text($o['default'] ?? '')) {
                    $keys[(string) $o['id']] = 'option';
                }
            }
        }
        foreach ($s->acknowledged() as $key) {
            $keys[$key] ??= 'in the plan';
        }

        return $keys;
    }

    /** Lists the choices of one option: the default removes the entry, another choice sets { value, reason }. */
    private function changeOption(PlanSession $s, array $o): bool
    {
        $id = (string) $o['id'];
        $def = PlanSession::text($o['default'] ?? '');
        $current = $this->optionValue($s, $o, $s->check['options'] ?? []);
        $choices = array_values(array_map([PlanSession::class, 'text'], $o['choices'] ?? []));
        if (($o['type'] ?? '') === 'text') { // free text checked by the option's pattern (a branch name, a remote name)
            $this->io->line(PlanSession::text($o['question'] ?? $id));
            $pattern = '/'.str_replace('/', '\\/', PlanSession::text($o['pattern'] ?? '')).'/';
            $value = $this->io->ask('Value for '.$id, $current !== '' ? $current : $def, function (string $a) use ($pattern, $o): string {
                if ($a === '' || @preg_match($pattern, $a) !== 1) {
                    throw new \InvalidArgumentException('It must match '.PlanSession::text($o['pattern'] ?? '').'.');
                }

                return $a;
            });
            if ($value === $def) {
                if (! array_key_exists($id, $s->options())) {
                    return false;
                }
                $s->removeOption($id);
                $this->io->line($id.' = '.$value.' (the default): removed from the plan', 'ok');

                return true;
            }
            if ($s->optionValue($id) === $value) {
                return false;
            }
            $s->setOption($id, $value, $this->io->ask('Why '.$id.' = '.$value, self::CHOSEN));
            $this->io->line($id.' = '.$value, 'ok');

            return true;
        }
        if ($choices === []) {
            $this->io->line($id.' has no choices in the catalog.', 'warn');

            return false;
        }
        $this->io->line(PlanSession::text($o['question'] ?? $id));
        $menu = [];
        $defaultKey = null;
        foreach ($choices as $i => $c) {
            $key = (string) ($i + 1);
            $menu[$key] = $c.($c === $def ? ' (default)' : '').($c === $current ? ' (now)' : '');
            if ($c === $current) {
                $defaultKey = $key;
            }
        }
        $value = $choices[(int) $this->io->choose('Value for '.$id, $menu, $defaultKey) - 1];

        if ($value === $def) {
            if (! array_key_exists($id, $s->options())) {
                return false;
            }
            $s->removeOption($id);
            $this->io->line($id.' = '.$value.' (the default): removed from the plan', 'ok');

            return true;
        }
        if ($s->optionValue($id) === $value) {
            return false;
        }
        $s->setOption($id, $value, $this->io->ask('Why '.$id.' = '.$value, self::CHOSEN));
        $this->io->line($id.' = '.$value, 'ok');

        return true;
    }

    /** The country code; the engine refuses one the kit has no data for. */
    private function country(PlanSession $s): bool
    {
        $current = PlanSession::text($s->plan->country ?? '');
        $answer = strtolower($this->io->ask('Country (lowercase ISO code; the kit has data for sa only)', $current !== '' ? $current : 'sa'));
        if ($answer === '' || $answer === $current || ($current === '' && $answer === 'sa')) {
            return false;
        }
        $s->setCountry($answer);
        $this->io->line('Country: '.$answer, 'ok');

        return true;
    }

    private function choiceText(array $o): string
    {
        $def = PlanSession::text($o['default'] ?? '');

        return implode(' | ', array_map(fn ($c) => PlanSession::text($c).(PlanSession::text($c) === $def ? ' (default)' : ''), $o['choices'] ?? []));
    }

    private function optionFlags(array $o): string
    {
        $flags = '';
        if ($o['legal'] ?? false) {
            $flags .= '  (legal)';
        }
        if (($o['reversible'] ?? true) === false) {
            $flags .= '  (cannot change after the first deploy)';
        }

        return $flags;
    }

    // ---------- step 6: preview ----------

    private function previewStep(PlanSession $s): void
    {
        $this->io->title('Preview');
        try {
            $lines = $this->engine->previewLines($s->plan);
        } catch (KitException|\JsonException $e) {
            $this->io->line('The engine could not preview the plan: '.$e->getMessage(), 'error');

            return;
        }
        foreach ($lines as $line) {
            $this->io->line($line);
        }
    }

    // ---------- step 7: save ----------

    /** Saves the plan in the page's JSON layout; an existing file is replaced only after a yes. */
    private function save(PlanSession $s): bool
    {
        $default = $s->path ?? rtrim($this->cwd, '\\/').DIRECTORY_SEPARATOR.$this->fileName($s);
        $answer = $this->io->ask('Save the plan to (full path of a .json file)', $default);
        try {
            $full = $this->paths->forSave($this->absolute($answer));
            $text = json_encode($s->plan, self::JSON_FILE)."\n";
        } catch (UiError $e) {
            $this->io->line($e->errorCode.'  '.$e->getMessage(), 'error');

            return false;
        } catch (\JsonException $e) {
            $this->io->line('The plan cannot be written as JSON: '.$e->getMessage(), 'error');

            return false;
        }

        $handle = @fopen($full, 'x');
        if ($handle === false) {
            if (! file_exists($full)) {
                $this->io->line('E_FILE  Could not create the file: '.$full, 'error');

                return false;
            }
            if (! $this->io->confirm('The file exists: '.$full.'. Replace it?', false)) {
                $this->io->line('Not saved.', 'warn');

                return false;
            }
            if (! $this->replace($full, $text)) {
                $this->io->line('E_FILE  Could not write the file: '.$full, 'error');

                return false;
            }
        } else {
            $written = fwrite($handle, $text);
            fclose($handle);
            if ($written !== strlen($text)) {
                @unlink($full);
                $this->io->line('E_FILE  Could not write the file: '.$full, 'error');

                return false;
            }
        }
        $s->path = $full;
        $s->dirty = false;
        $this->io->line('Saved: '.$full, 'ok');

        return true;
    }

    /** Writes a sibling temp file, then renames it over the target, so a failed write never leaves half a plan. */
    private function replace(string $full, string $text): bool
    {
        $tmp = dirname($full).DIRECTORY_SEPARATOR.'.'.basename($full).'.kit-wizard-'.bin2hex(random_bytes(4)).'.tmp';
        if (file_put_contents($tmp, $text) !== strlen($text) || ! @rename($tmp, $full)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    private function fileName(PlanSession $s): string
    {
        $project = $s->project();

        return (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $project) ? $project : 'plan').'.plan.json';
    }

    // ---------- step 8: the destination ----------

    /** Create: only a checked and previewed plan; saved first when needed; then the destination folder, confirmed. */
    private function create(PlanSession $s): ?ReadyPlan
    {
        $this->io->title('Create the project');
        if (! $s->checkOk() || ! $s->previewOk()) {
            $this->io->line('Create needs a plan that passes the check and the preview. Fix these first:', 'error');
            $this->problems($s);

            return null;
        }
        if ($s->dirty || $s->path === null) {
            $this->io->line('The plan is saved first.');
            if (! $this->save($s) || $s->path === null) {
                $this->io->line('The plan was not saved, so nothing was created.', 'warn');

                return null;
            }
        }
        $default = $s->destination ?? $this->cwd;
        while (true) {
            $answer = $this->io->ask('Create the project in this folder (full path)', $default);
            try {
                $destination = $this->paths->forFolder($this->absolute($answer));
                break;
            } catch (UiError $e) {
                $this->io->line($e->errorCode.'  '.$e->getMessage(), 'error');
                if (! $this->io->confirm('Try another folder?', true)) {
                    return null;
                }
            }
        }
        $target = $destination.DIRECTORY_SEPARATOR.$s->project();
        $this->io->line('The project folder: '.$target);
        if (! $this->io->confirm('Create the project there?', true)) {
            return null;
        }
        $s->destination = $destination;

        return new ReadyPlan($s->plan, $s->path, $destination, $target);
    }

    // ---------- catalog and helpers ----------

    private function catalog(): array
    {
        return $this->engine->catalog();
    }

    /** @return array<string,array> catalog modules by name, in catalog order */
    private function catalogModules(): array
    {
        if ($this->modules === null) {
            $this->modules = [];
            foreach ($this->catalog()['modules'] ?? [] as $m) {
                if (is_array($m) && isset($m['name'])) {
                    $this->modules[(string) $m['name']] = $m;
                }
            }
        }

        return $this->modules;
    }

    /**
     * The modules of a preset plus the pieces of a workspace (none for a name the kit does not have).
     *
     * @return list<string>
     */
    private function presetList(string $preset, string $workspace = 'full'): array
    {
        $list = $this->catalog()['presets'][$preset] ?? [];
        $pieces = $this->catalog()['workspaces'][$workspace] ?? [];

        return [...(is_array($list) ? array_values(array_map('strval', $list)) : []), ...(is_array($pieces) ? array_values(array_map('strval', $pieces)) : [])];
    }

    /**
     * The modules to install: the last check's list when it worked one out, else what the plan asks for (preset minus
     * "without" plus "modules") plus the check's added modules (as the page shows them).
     *
     * @return list<string>
     */
    private function installed(PlanSession $s): array
    {
        $c = $s->check;
        if ($c !== null && (($c['ok'] ?? false) === true || ! empty($c['modules']))) {
            return array_values(array_map('strval', $c['modules'] ?? []));
        }
        $set = array_fill_keys($this->presetList($s->preset(), $s->workspace()), true);
        foreach ($s->list('without') as $e) {
            unset($set[PlanSession::text($e->name ?? '')]);
        }
        foreach ($s->list('modules') as $e) {
            if (is_string($e->name ?? null)) {
                $set[$e->name] = true;
            }
        }
        foreach (array_keys($c['addedBy'] ?? []) as $name) {
            $set[(string) $name] = true;
        }

        return array_map('strval', array_keys($set));
    }

    /** A path typed relative to the folder the wizard was started in becomes absolute; the path rules then apply. */
    private function absolute(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return $path;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            if (preg_match('#^([A-Za-z]:|[\\\\/]{2})#', $path)) {
                return $path;
            }
            if ($path[0] === '\\' || $path[0] === '/') {
                return substr($this->cwd, 0, 2).$path;
            }
        } elseif ($path[0] === '/') {
            return $path;
        }

        return rtrim($this->cwd, '\\/').DIRECTORY_SEPARATOR.$path;
    }

    private function shorten(string $text, int $width = 110): string
    {
        if (function_exists('mb_strimwidth')) {
            return mb_strimwidth($text, 0, $width, '...', 'UTF-8');
        }

        return strlen($text) > $width ? substr($text, 0, $width - 3).'...' : $text;
    }

    private function plural(int $n, string $word): string
    {
        return $n.' '.$word.($n === 1 ? '' : 's');
    }
}
