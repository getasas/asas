<?php

declare(strict_types=1);

namespace Kit\Plan;

use Kit\Catalog\Catalog;
use Kit\Catalog\ResolvedModule;
use Kit\KitException;
use Kit\Paths;
use Kit\Program;
use Kit\Support\Json;
use Kit\Support\Ps;

/**
 * Checks a plan file (docs/PLAN-FILE.md) against the module catalog and the presets. Port of Test-KitPlan (the PowerShell library):
 * same error codes, same wording, same order. It never throws for plan mistakes: it collects them.
 */
final class PlanChecker
{
    public const PLAN_VERSION = 1;

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<array{code: string, level: string, field: ?string, key: ?string, text: string, fix: string}> */
    private array $errorProblems = [];

    /** @var list<array{code: string, level: string, field: ?string, key: ?string, text: string, fix: string}> */
    private array $warningProblems = [];

    private Catalog $catalog;

    public function __construct(
        string $optionalRoot,
        private readonly string $profilesRoot,
        private readonly ?string $kitRoot = null,
    ) {
        $this->catalog = new Catalog($optionalRoot);
    }

    public function check(string $planPath): PlanResult
    {
        $this->errors = [];
        $this->warnings = [];
        $this->errorProblems = [];
        $this->warningProblems = [];
        $result = new PlanResult();
        $this->run($planPath, $result);
        $result->errors = $this->errors;
        $result->warnings = $this->warnings;
        $result->problems = array_merge($this->errorProblems, $this->warningProblems);
        $result->ok = $this->errors === [];

        return $result;
    }

    /**
     * One error: the line "<CODE>  <what>. Fix: <fix>" and, built from the same parts, its structured entry.
     * $field is the top-level plan field it is about (null: the whole file); $key the module, option id,
     * acknowledged key or unmet index inside it.
     */
    private function fail(string $code, string $what, string $fix, ?string $field = null, ?string $key = null): void
    {
        $this->errors[] = "$code  $what. Fix: $fix";
        $this->errorProblems[] = self::problem($code, 'error', $field, $key, $what, $fix);
    }

    /** One warning, as fail(); an empty $fix gives the line "<CODE>  <what>" with no Fix part. */
    private function warn(string $code, string $what, string $fix, ?string $field = null, ?string $key = null): void
    {
        $this->warnings[] = $fix === '' ? "$code  $what" : "$code  $what. Fix: $fix";
        $this->warningProblems[] = self::problem($code, 'warning', $field, $key, $what, $fix);
    }

    /** A warning that arrives as a finished line (Options::warnings): kept as is, split into its parts. */
    private function warnLine(string $line, ?string $field, ?string $key): void
    {
        $this->warnings[] = $line;
        $code = strstr($line, '  ', true);
        $rest = $code === false ? $line : substr($line, strlen($code) + 2);
        $at = strpos($rest, '. Fix: ');
        $this->warningProblems[] = self::problem(
            $code === false ? '' : $code,
            'warning',
            $field,
            $key,
            $at === false ? $rest : substr($rest, 0, $at),
            $at === false ? '' : substr($rest, $at + strlen('. Fix: ')),
        );
    }

    /** @return array{code: string, level: string, field: ?string, key: ?string, text: string, fix: string} */
    private static function problem(string $code, string $level, ?string $field, ?string $key, string $text, string $fix): array
    {
        return ['code' => $code, 'level' => $level, 'field' => $field, 'key' => $key, 'text' => $text, 'fix' => $fix];
    }

    /**
     * The option id an Options::resolve error is about: every such error starts with "option '<id>'".
     * The requested ids are matched first (the longest wins), so an id holding a quote still comes out whole.
     *
     * @param  list<int|string>  $requested
     */
    private static function optionIdOf(string $error, array $requested): ?string
    {
        $best = null;
        foreach ($requested as $id) {
            $id = (string) $id;
            if (str_starts_with($error, "option '$id'") && ($best === null || strlen($id) > strlen($best))) {
                $best = $id;
            }
        }
        if ($best === null && preg_match("/^option '([^']+)'/", $error, $m) === 1) {
            $best = $m[1];
        }

        return $best;
    }

    private function run(string $planPath, PlanResult $result): void
    {
        // 1. The file itself
        try {
            if (! is_file($planPath)) {
                throw new KitException("file not found: $planPath");
            }
            $plan = Json::read($planPath);
            if (! $plan instanceof \stdClass) {
                throw new KitException('the file must hold one JSON object');
            }
        } catch (KitException $e) {
            $this->fail('E_PLAN_JSON', "cannot read the plan ({$e->getMessage()})", 'save the plan as UTF-8 JSON');

            return;
        }
        $result->plan = $plan;

        // 2. Version and required fields
        $v = Ps::prop($plan, 'kitPlan');
        if (! ((is_int($v) && $v === self::PLAN_VERSION) || (is_float($v) && $v === (float) self::PLAN_VERSION))) {
            $this->fail('E_PLAN_VERSION', 'kitPlan is missing or not '.self::PLAN_VERSION, 'set "kitPlan": '.self::PLAN_VERSION, 'kitPlan', 'kitPlan');
        }
        foreach (['project', 'client', 'preset'] as $f) {
            if (! Ps::has($plan, $f) || ! is_string($plan->$f) || Ps::blank($plan->$f)) {
                $this->fail('E_PLAN_FIELD', "$f is missing or empty", "add \"$f\" (text)", $f, $f);
            }
        }
        foreach (['modules', 'without', 'assumptions', 'unmet'] as $f) {
            if (! Ps::has($plan, $f) || ! is_array($plan->$f)) {
                $this->fail('E_PLAN_FIELD', "$f is missing or not a list", "add \"$f\" (list, may be empty)", $f);
            }
        }
        if (! Ps::has($plan, 'options') || ! $plan->options instanceof \stdClass) {
            $this->fail('E_PLAN_FIELD', 'options is missing or not an object', 'add "options" (object, may be empty)', 'options');
        }
        if (Ps::has($plan, 'acknowledged') && (! is_array($plan->acknowledged) || array_filter($plan->acknowledged, fn ($a) => ! is_string($a) || Ps::blank($a)) !== [])) {
            $this->fail('E_PLAN_FIELD', 'acknowledged is not a list of text keys', 'use a list such as ["payments.split", "wallet"], or leave it out', 'acknowledged');
        }
        if (! Ps::has($plan, 'source')) {
            $this->warn('W_NO_SOURCE', 'the plan does not say where it came from', 'set "source" to brd, questions or manual', 'source', 'source');
        } elseif (! Ps::contains(['brd', 'questions', 'manual'], $plan->source)) {
            $this->fail('E_PLAN_FIELD', 'source is \''.Ps::str($plan->source).'\'', 'set "source" to brd, questions or manual', 'source', 'source');
        } elseif (Ps::eq($plan->source, 'brd') && ! (Ps::has($plan, 'quoteCheck') && $plan->quoteCheck instanceof \stdClass)) {
            $this->warn('W_QUOTES_UNCHECKED', 'the quotes were not checked against the BRD text', 'make the text with '.Program::command('brd:text').' <BRD>, set "brdText", then run '.Program::command('plan:quotes').' <file>', 'brdText');
        }
        if (Ps::has($plan, 'country')) {
            $countries = Paths::countries($this->kitRoot);
            if (! is_string($plan->country) || ! Ps::contains($countries, $plan->country)) {
                $this->fail('E_COUNTRY', 'country \''.Ps::str($plan->country).'\' has no data in the kit', 'use one of: '.implode(', ', $countries).' (or leave country out for sa)', 'country', 'country');
            } else {
                $result->country = $plan->country;
            }
        }

        // PowerShell's -notmatch ignores case, so "Client-App" passes there; the same here until both engines are fixed. An empty name is E_PLAN_FIELD alone.
        if (Ps::has($plan, 'project') && is_string($plan->project) && trim($plan->project) !== '' && preg_match('/^[a-z0-9][a-z0-9-]*$/i', $plan->project) !== 1) {
            $this->fail('E_PROJECT_NAME', "project '{$plan->project}' is not kebab-case", 'use lowercase letters, digits and dashes', 'project', 'project');
        }

        // 3. Preset
        $presetModules = [];
        if (Ps::has($plan, 'preset') && is_string($plan->preset)) {
            $presetFile = $this->profilesRoot.DIRECTORY_SEPARATOR."{$plan->preset}.json";
            if (! is_file($presetFile)) {
                $have = [];
                foreach (glob($this->profilesRoot.'/*.json') ?: [] as $f) {
                    $have[] = pathinfo($f, PATHINFO_FILENAME);
                }
                usort($have, fn ($a, $b) => strcasecmp($a, $b));
                $this->fail('E_PRESET', "preset '{$plan->preset}' does not exist", 'use one of: '.implode(', ', $have), 'preset', 'preset');
            } else {
                $presetModules = array_values(array_filter(Ps::list(Ps::prop(Json::read($presetFile), 'modules')), fn ($m) => Ps::truthy($m)));
            }
        }

        // 3b. Workspace: the pieces every project gets beside the backend (AI layer, docs, tools). Default: full.
        $workspace = Options::DEFAULT_WORKSPACE;
        if (Ps::has($plan, 'workspace')) {
            $workspace = is_string($plan->workspace) ? $plan->workspace : '';
        }
        $workspacePieces = Options::workspacePieces($this->profilesRoot, $workspace);
        if ($workspacePieces === null) {
            $this->fail('E_WORKSPACE', 'workspace \''.Ps::str(Ps::prop($plan, 'workspace')).'\' does not exist', 'use one of: '.implode(', ', Options::workspaces($this->profilesRoot)).' (or leave workspace out for '.Options::DEFAULT_WORKSPACE.')', 'workspace', 'workspace');
            $workspacePieces = [];
        } else {
            $result->workspace = $workspace;
        }
        $presetModules = [...$presetModules, ...array_values(array_filter($workspacePieces, fn ($p) => $this->catalog->has($p)))];

        // Stop here when the shape is wrong: the checks below need the fields.
        if ($this->errors !== []) {
            return;
        }

        // 4. Entries of modules and without: name and reason
        $listed = ['modules' => [], 'without' => []];
        foreach (array_keys($listed) as $field) {
            foreach ($plan->$field as $e) {
                if (! Ps::has($e, 'name') || ! is_string($e->name) || Ps::blank($e->name)) {
                    $this->fail('E_PLAN_FIELD', "an entry of $field has no name", 'add "name" (text)', $field);
                    continue;
                }
                if (! Ps::has($e, 'reason') || ! is_string($e->reason) || Ps::blank($e->reason)) {
                    $this->fail('E_REASON', "$field entry '{$e->name}' has no reason", 'add a reason quoting the BRD or the person who decided', $field, $e->name);
                }
                if (in_array($e->name, $listed[$field], true)) {
                    $this->fail('E_DUPLICATE', "'{$e->name}' is in $field twice", 'keep it once', $field, $e->name);
                } else {
                    $listed[$field][] = $e->name;
                }
            }
        }
        $addNames = $listed['modules'];
        $dropNames = $listed['without'];
        foreach (array_filter($addNames, fn ($n) => Ps::contains($dropNames, $n)) as $n) {
            $this->fail('E_DUPLICATE', "'$n' is in both modules and without", 'keep it in one of them', 'modules', $n);
        }
        $requestedOptions = [];
        foreach (get_object_vars($plan->options) as $name => $o) {
            if (! Ps::has($o, 'value')) {
                $this->fail('E_PLAN_FIELD', "option '$name' has no value", 'add "value" (text)', 'options', (string) $name);
                continue;
            }
            if (! Ps::has($o, 'reason') || ! is_string($o->reason) || Ps::blank($o->reason)) {
                $this->fail('E_REASON', "option '$name' has no reason", 'add a reason quoting the BRD or the person who decided', 'options', (string) $name);
            }
            $requestedOptions[(string) $name] = Ps::str($o->value);
        }

        // 5. Modules against the catalog
        $usable = [];
        foreach ($addNames as $n) {
            if (! $this->catalog->has($n)) {
                $this->fail('E_MODULE_UNKNOWN', "module '$n' is not in the catalog", 'check catalog.index.json; if no module covers the need, move it to "unmet"', 'modules', $n);
                continue;
            }
            $info = $this->catalog->rawInfo($n);
            if (Ps::eq(Catalog::status($info), 'planned')) {
                $this->fail('E_MODULE_PLANNED', "module '$n' is planned, not built yet", "move it to \"unmet\" with \"planned\": \"$n\"", 'modules', $n);
                continue;
            }
            $usable[] = $n;
        }
        foreach ($dropNames as $n) {
            if (! Ps::contains($presetModules, $n)) {
                $this->fail('E_WITHOUT_NOT_IN_PRESET', "'$n' is not in preset '{$plan->preset}'", 'remove it from "without"', 'without', $n);
            } elseif ($this->catalog->has($n) && (Ps::prop($this->catalog->rawInfo($n), 'always') === true)) {
                $this->fail('E_WITHOUT_NEEDED', "'$n' cannot be left out: every project needs it", 'remove it from "without"', 'without', $n);
            }
        }
        $basePreset = array_values(array_filter($presetModules, fn ($m) => ! Ps::contains($dropNames, $m)));
        // A workspace piece that needs a left-out piece goes with it (ai-gitship with gitship).
        $kept = Options::withoutDependants($this->catalog, array_values(array_filter($basePreset, fn ($m) => $this->catalog->has($m) && $this->catalog->kind($m) !== 'module')), $dropNames);
        $basePreset = array_values(array_filter($basePreset, fn ($m) => ! isset($kept['dropped'][$m])));
        $result->presetModules = $basePreset;

        // 6. Resolve dependencies
        try {
            $resolved = $this->catalog->resolve(array_merge($basePreset, $usable));
        } catch (KitException $e) {
            $msg = rtrim($e->getMessage(), '.');
            $bad = preg_match("/^(?:Unknown module|Module) '([^']+)'(?:\\. Available| is planned)/", $e->getMessage(), $mm) === 1 ? $mm[1] : null;
            if (str_contains(mb_strtolower($e->getMessage()), 'is planned')) {
                $this->fail('E_MODULE_PLANNED', $msg, 'move the need to "unmet" or choose another module', 'modules', $bad);
            } else {
                $this->fail('E_MODULE_UNKNOWN', $msg, 'check catalog.index.json', 'modules', $bad);
            }

            return;
        }
        foreach ($resolved as $m) {
            if (Ps::contains($dropNames, $m->name)) {
                $needers = $this->needers($resolved, $m->name);
                $this->fail('E_WITHOUT_NEEDED', "'{$m->name}' cannot be left out: ".implode(', ', $needers).' needs it', 'keep it, or also drop '.implode(', ', $needers), 'without', $m->name);
            }
        }
        $names = array_map(fn (ResolvedModule $m) => $m->name, $resolved);
        $addedBy = [];
        foreach ($resolved as $m) {
            if (Ps::contains($basePreset, $m->name) || Ps::contains($usable, $m->name)) {
                continue;
            }
            $addedBy[$m->name] = $this->needers($resolved, $m->name)[0] ?? '?';
        }

        // 7. Conflicts (declared on either side), each pair once
        $seen = [];
        foreach ($resolved as $m) {
            foreach (array_filter($m->conflicts, fn ($c) => Ps::truthy($c)) as $c) {
                if (! Ps::contains($names, $c)) {
                    continue;
                }
                $pairKey = implode('|', Ps::sort([$m->name, $c]));
                if (! isset($seen[$pairKey])) {
                    $seen[$pairKey] = true;
                    $this->fail('E_CONFLICT', "'{$m->name}' conflicts with '$c'", "remove \"{$m->name}\" or \"$c\"", 'modules', $m->name);
                }
            }
        }

        // 8. Options
        $opt = Options::resolve($resolved, $requestedOptions);
        foreach ($opt['errors'] as $e) {
            $this->fail('E_OPTION', $e, 'see catalog.index.json for the options of each module', 'options', self::optionIdOf($e, array_keys($requestedOptions)));
        }
        foreach ($resolved as $m) {
            foreach ($m->options as $o) {
                $id = "{$m->name}.".Ps::str($o->key);
                if (($value = Ps::lookup($opt["values"], $id)) !== null && $o->reversible === false && ! Ps::eq($value, $o->default)) {
                    $this->warn('W_IRREVERSIBLE', "option '$id' = '$value' cannot be changed after the first deploy", '', 'options', $id);
                }
            }
        }

        // 8b. Legal weight: a legal module or a legal option moved off its default must be acknowledged
        $acknowledged = Ps::has($plan, 'acknowledged') ? array_values($plan->acknowledged) : [];
        $legalKeys = [];
        foreach ($resolved as $m) {
            if ($m->legal) {
                $legalKeys[] = $m->name;
            }
            foreach ($m->options as $o) {
                $id = "{$m->name}.".Ps::str($o->key);
                if (($o->legal ?? null) === true && ($value = Ps::lookup($opt["values"], $id)) !== null && ! Ps::eq($value, $o->default)) {
                    $legalKeys[] = $id;
                }
            }
        }
        foreach ($legalKeys as $k) {
            if (! Ps::contains($acknowledged, $k)) {
                $this->fail('E_ACK', "'$k' carries legal or licensing weight and the client must confirm it", "ask the client, then add \"$k\" to the plan's \"acknowledged\" list (or drop it from the plan)", 'acknowledged', $k);
            }
        }
        foreach ($acknowledged as $a) {
            if (! Ps::contains($legalKeys, $a)) {
                $this->warn('W_ACK_UNUSED', "acknowledged '$a' matches no legal module or legal option turned on in this plan", 'remove it from acknowledged', 'acknowledged', $a);
            }
        }

        // 8c. Marketplace money: providers with online booking payment records no earning and no commission unless split is on
        $getOpt = function (string $id) use ($opt, $resolved): string {
            if (($value = Ps::lookup($opt["values"], $id)) !== null) {
                return $value;
            }
            [$mn, $ok] = array_pad(explode('.', $id), 2, '');
            foreach ($resolved as $m) {
                if (Ps::eq($m->name, $mn)) {
                    foreach ($m->options as $o) {
                        if (Ps::eq($o->key, $ok)) {
                            return Ps::str($o->default);
                        }
                    }

                    return '';
                }
            }

            return '';
        };
        if (Ps::contains($names, 'providers') && Ps::contains($names, 'bookings') && Ps::contains($names, 'payments')
            && Ps::eq($getOpt('bookings.payment'), 'online') && ! Ps::eq($getOpt('payments.split'), 'on')) {
            $this->warn('W_NO_MARKETPLACE_MONEY', 'providers with bookings.payment=online and payments.split=off: the platform takes the whole payment and records no provider earning and no commission', "if the platform takes a commission, ask the client to confirm split payouts (payments.split=on is a legal option: list \"payments.split\" under acknowledged and set bookings.commission-percent); otherwise say in the plan's assumptions that the provider is paid outside the app", 'options', 'payments.split');
        }

        // 9. Unmet needs
        $index = -1;
        foreach ($plan->unmet as $u) {
            $index++;
            $label = Ps::has($u, 'need') ? "'".Ps::str($u->need)."'" : 'an entry';
            if (! Ps::has($u, 'need') || ! is_string($u->need) || Ps::blank($u->need) || ! Ps::has($u, 'quote') || ! is_string($u->quote) || Ps::blank($u->quote)) {
                $this->fail('E_UNMET', "unmet $label needs both a need and a quote", 'add "need" and "quote" (text)', 'unmet', (string) $index);
                continue;
            }
            if (Ps::has($u, 'planned')) {
                $ok = $this->catalog->has(Ps::str($u->planned)) && Ps::eq(Catalog::status($this->catalog->rawInfo(Ps::str($u->planned))), 'planned');
                if (! $ok) {
                    $this->fail('E_UNMET', "unmet $label names '".Ps::str($u->planned)."' as planned, but no planned module has that name", 'a ready module belongs in "modules"; an unknown one is "planned": null', 'unmet', (string) $index);
                }
            }
        }

        foreach (Options::warnings($opt['values'], $names) as $w) {
            $this->warnLine($w, 'options', str_starts_with($w, 'W_PUSH_NO_DEVICES  ') ? 'notifications.push' : null);
        }

        $result->modules = $resolved;
        $result->addedBy = $addedBy;
        $result->options = $opt['values'];
        $result->env = $opt['env'];
    }

    /**
     * @param  list<ResolvedModule>  $resolved
     * @return list<string> names of the resolved modules that depend on $name
     */
    private function needers(array $resolved, string $name): array
    {
        return array_values(array_map(
            fn (ResolvedModule $m) => $m->name,
            array_filter($resolved, fn (ResolvedModule $m) => Ps::contains($m->depends, $name)),
        ));
    }
}
