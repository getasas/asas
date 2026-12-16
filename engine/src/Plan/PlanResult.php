<?php

declare(strict_types=1);

namespace Kit\Plan;

use Kit\Catalog\ResolvedModule;

/**
 * What PlanChecker found. Errors and warnings are lines: "<CODE>  <what is wrong>. Fix: <what to do>".
 * Problems are the same lines as entries a page can place next to a plan field:
 * { code, level (error|warning), field (top-level plan field, null for the whole file), key (module, option id,
 * acknowledged key, unmet index, or the field name for a one-value field; null when none), text, fix ('' when none) }.
 */
final class PlanResult
{
    /**
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     * @param  list<string>  $presetModules  the preset minus "without"
     * @param  list<ResolvedModule>  $modules  resolved, in install order
     * @param  array<string,string>  $addedBy  module added automatically => the module that needs it
     * @param  array<string,string>  $options  option id => effective value
     * @param  array<string,string>  $env  ENV_KEY => value
     * @param  list<array{code: string, level: string, field: ?string, key: ?string, text: string, fix: string}>  $problems  the errors then the warnings as structured entries, one per line, same order
     */
    public function __construct(
        public bool $ok = false,
        public array $errors = [],
        public array $warnings = [],
        public mixed $plan = null,
        public array $presetModules = [],
        public array $modules = [],
        public array $addedBy = [],
        public array $options = [],
        public array $env = [],
        public string $country = 'sa',
        public array $problems = [],
        public string $workspace = Options::DEFAULT_WORKSPACE,
    ) {
    }

    /** @return list<string> */
    public function moduleNames(): array
    {
        return array_map(fn (ResolvedModule $m) => $m->name, $this->modules);
    }

    /** The data `kit plan:check --json` prints. */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'problems' => $this->problems,
            'presetModules' => $this->presetModules,
            'modules' => $this->moduleNames(),
            'addedBy' => (object) $this->addedBy,
            'options' => (object) $this->options,
            'env' => (object) $this->env,
            'country' => $this->country,
            'workspace' => $this->workspace,
            'pieces' => array_values(array_map(fn (ResolvedModule $m) => ['name' => $m->name, 'kind' => $m->kind], $this->modules)),
        ];
    }
}
