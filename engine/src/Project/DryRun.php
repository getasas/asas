<?php

declare(strict_types=1);

namespace Kit\Project;

use Kit\Catalog\ResolvedModule;
use Kit\Support\Ps;

/**
 * What `kit new --dry-run` shows: the block the PowerShell installer -DryRun prints (lines 106 to 149 of the script), line for
 * line, and the same data as one structured object for the wizard and the web page (--json).
 */
final class DryRun
{
    public function __construct(private readonly PreparedProject $p)
    {
    }

    /** @return list<string> the printed lines, the warnings printed before them not included */
    public function lines(): array
    {
        $out = [];
        $out[] = "Plan: {$this->p->name} (client: {$this->p->client}), preset {$this->p->preset}, country {$this->p->country}";
        $out[] = 'Modules ('.count($this->p->backendModules()).'), in install order:';
        foreach ($this->modules() as $m) {
            $why = match ($m['source']) {
                'plan' => "plan: {$m['reason']}",
                'added' => "added: needed by {$m['reason']}",
                default => $m['source'],
            };
            $out[] = '  '.str_pad($m['name'], 18).'  '.$why;
        }
        $pieces = $this->pieces();
        $out[] = "Workspace {$this->p->workspace} (".count($pieces).' pieces beside the backend):';
        if ($pieces === []) {
            $out[] = '  (none)';
        }
        foreach ($pieces as $piece) {
            $out[] = '  '.str_pad($piece['name'], 18).'  '.$piece['kind'];
        }
        $out[] = 'Left out:';
        $leftOut = $this->leftOut();
        if ($leftOut === []) {
            $out[] = '  (none)';
        }
        foreach ($leftOut as $l) {
            $out[] = "  {$l['name']}  {$l['reason']}";
        }
        $out[] = 'Options:';
        $options = $this->options();
        if ($options === []) {
            $out[] = '  (none)';
        }
        foreach ($options as $o) {
            $src = $o['source'] === 'plan' ? "plan: {$o['reason']}" : $o['source'];
            $out[] = "  {$o['id']} = {$o['value']}  ($src)";
        }
        $out[] = 'Client must provide:';
        $provide = $this->clientMustProvide();
        if ($provide === []) {
            $out[] = '  (none)';
        }
        foreach ($provide as $c) {
            $out[] = "  {$c['module']}: {$c['text']}";
        }
        $notes = $this->moduleNotes();
        if ($notes !== []) {
            $out[] = 'How the modules work together (for developers):';
            foreach ($notes as $c) {
                $out[] = "  {$c['module']}: {$c['text']}";
            }
        }
        $needs = $this->developerMustProvide();
        if ($needs !== []) {
            $out[] = 'The developer\'s machine needs:';
            foreach ($needs as $n) {
                $out[] = "  {$n['piece']}: {$n['text']}";
            }
        }
        if ($this->p->planResult !== null) {
            $out[] = 'Assumptions:';
            $assumptions = $this->assumptions();
            if ($assumptions === []) {
                $out[] = '  (none)';
            }
            foreach ($assumptions as $a) {
                $out[] = "  - $a";
            }
            $out[] = 'Custom work (not covered by the kit):';
            $custom = $this->customWork();
            if ($custom === []) {
                $out[] = '  (none)';
            }
            foreach ($custom as $u) {
                $out[] = "  - {$u['need']}  ({$u['quote']})";
            }
            $out[] = 'Warnings:';
            if ($this->p->warnings === []) {
                $out[] = '  (none)';
            }
            foreach ($this->p->warnings as $w) {
                $out[] = "  $w";
            }
        }
        $out[] = 'Dry run: nothing was created.';

        return $out;
    }

    /** The data of the dry run for --json. */
    public function toArray(): array
    {
        return [
            'ok' => true,
            'dryRun' => true,
            'project' => $this->p->name,
            'client' => $this->p->client,
            'preset' => $this->p->preset,
            'country' => $this->p->country,
            'destination' => $this->p->destination,
            'target' => $this->p->target,
            'plan' => $this->p->planFile,
            'modules' => $this->modules(),
            'workspace' => $this->p->workspace,
            'pieces' => $this->pieces(),
            'leftOut' => $this->leftOut(),
            'options' => $this->options(),
            'env' => (object) $this->p->env,
            'clientMustProvide' => $this->clientMustProvide(),
            'moduleNotes' => $this->moduleNotes(),
            'developerMustProvide' => $this->developerMustProvide(),
            'assumptions' => $this->p->planResult !== null ? $this->assumptions() : null,
            'customWork' => $this->p->planResult !== null ? $this->customWork() : null,
            'warnings' => $this->p->warnings,
            'errors' => [],
        ];
    }

    /**
     * Each module with why it is installed. source: plan (reason from the plan), added (reason = the module that needs
     * it), preset (in the plan's preset), chosen (no plan: the preset, --module and --gateway are not told apart).
     *
     * @return list<array{name:string, version:string, type:string, source:string, reason:?string}>
     */
    private function modules(): array
    {
        $plan = $this->p->planResult;
        $planMods = [];
        foreach (Ps::list(Ps::prop($plan?->plan, 'modules')) as $e) {
            $planMods[] = [Ps::str(Ps::prop($e, 'name')), Ps::str(Ps::prop($e, 'reason'))];
        }

        return array_map(function (ResolvedModule $m) use ($plan, $planMods) {
            $source = 'chosen';
            $reason = null;
            if ($plan !== null) {
                $source = 'preset';
                $hit = array_values(array_filter($planMods, fn ($e) => Ps::eq($e[0], $m->name)));
                $needer = Ps::lookup($plan->addedBy, $m->name);
                if ($hit !== []) {
                    [$source, $reason] = ['plan', end($hit)[1]];
                } elseif ($needer !== null) {
                    [$source, $reason] = ['added', $needer];
                }
            }

            return ['name' => $m->name, 'version' => $m->version, 'type' => $m->type, 'source' => $source, 'reason' => $reason];
        }, $this->p->backendModules());
    }

    /**
     * The pieces beside the backend (AI layer, docs, tools, MCP servers), in install order.
     *
     * @return list<array{name:string, kind:string, version:string}>
     */
    private function pieces(): array
    {
        return array_map(fn (ResolvedModule $m) => ['name' => $m->name, 'kind' => $m->kind, 'version' => $m->version], $this->p->pieces());
    }

    /** @return list<array{name:string, reason:string}> sorted as Sort-Object sorts */
    private function leftOut(): array
    {
        $why = [];
        if ($this->p->planResult !== null) {
            foreach (Ps::list(Ps::prop($this->p->planResult->plan, 'without')) as $e) {
                $this->set($why, Ps::str(Ps::prop($e, 'name')), Ps::str(Ps::prop($e, 'reason')));
            }
        } else {
            foreach ($this->p->without as $w) {
                $this->set($why, $w, 'chosen');
            }
        }
        $out = [];
        foreach (Ps::sort(array_map('strval', array_keys($why))) as $k) {
            $out[] = ['name' => $k, 'reason' => $why[$k]];
        }

        return $out;
    }

    /**
     * Each option with where its value comes from: plan (reason from the plan), chosen (--option or --gateway),
     * default (the module's default; with a plan, any option the plan does not set).
     *
     * @return list<array{id:string, value:string, source:string, reason:?string}>
     */
    private function options(): array
    {
        $planWhy = [];
        $plan = $this->p->planResult;
        $planOptions = Ps::prop($plan?->plan, 'options');
        if ($planOptions instanceof \stdClass) {
            foreach (get_object_vars($planOptions) as $id => $o) {
                $this->set($planWhy, (string) $id, Ps::str(Ps::prop($o, 'reason')));
            }
        }
        $out = [];
        foreach ($this->p->options as $id => $value) {
            $id = (string) $id;
            $reason = Ps::lookup($planWhy, $id);
            if ($reason !== null) {
                $source = 'plan';
            } elseif ($plan !== null || Ps::lookup($this->p->requestedOptions, $id) === null) {
                $source = 'default';
            } else {
                $source = 'chosen';
            }
            $out[] = ['id' => $id, 'value' => (string) $value, 'source' => $source, 'reason' => $reason];
        }

        return $out;
    }

    /**
     * What a client really gives (keys, accounts, legal texts): the integrations lines that are not notes for developers.
     *
     * @return list<array{module:string, text:string}>
     */
    private function clientMustProvide(): array
    {
        return $this->integrationLines(false);
    }

    /**
     * How a module works with the others (the other integrations lines): for developers, not for the client.
     *
     * @return list<array{module:string, text:string}>
     */
    private function moduleNotes(): array
    {
        return $this->integrationLines(true);
    }

    /** @return list<array{module:string, text:string}> */
    private function integrationLines(bool $notes): array
    {
        $out = [];
        foreach ($this->p->modules as $m) {
            foreach ($m->integrations as $text) {
                if (Integrations::isNote($text) === $notes) {
                    $out[] = ['module' => $m->name, 'text' => $text];
                }
            }
        }

        return $out;
    }

    /**
     * What the pieces need on the developer's machine: programs (requires.machine) and keys the developer supplies
     * (requires.secrets, names only).
     *
     * @return list<array{piece:string, kind:string, text:string}>
     */
    private function developerMustProvide(): array
    {
        $out = [];
        foreach ($this->p->pieces() as $m) {
            foreach ($m->machine as $program) {
                $out[] = ['piece' => $m->name, 'kind' => 'program', 'text' => "the program $program"];
            }
            foreach ($m->secrets as $secret) {
                $out[] = ['piece' => $m->name, 'kind' => 'secret', 'text' => "a value for $secret (set on the machine, never committed)"];
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function assumptions(): array
    {
        return array_map(fn ($a) => Ps::str($a), Ps::list(Ps::prop($this->p->planResult?->plan, 'assumptions')));
    }

    /** @return list<array{need:string, quote:string, planned:?string}> */
    private function customWork(): array
    {
        return array_map(fn ($u) => [
            'need' => Ps::str(Ps::prop($u, 'need')),
            'quote' => Ps::str(Ps::prop($u, 'quote')),
            'planned' => Ps::truthy(Ps::prop($u, 'planned')) ? Ps::str(Ps::prop($u, 'planned')) : null,
        ], Ps::list(Ps::prop($this->p->planResult?->plan, 'unmet')));
    }

    /** A PowerShell hashtable write: keys ignore case and keep their first spelling. */
    private function set(array &$table, string $key, string $value): void
    {
        foreach (array_keys($table) as $k) {
            if (mb_strtolower((string) $k) === mb_strtolower($key)) {
                $table[$k] = $value;

                return;
            }
        }
        $table[$key] = $value;
    }
}
