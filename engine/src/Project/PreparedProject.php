<?php

declare(strict_types=1);

namespace Kit\Project;

use Kit\Catalog\ResolvedModule;
use Kit\Plan\PlanResult;

/** Everything the PowerShell installer has decided when its checks pass: what would be installed, where and why. */
final class PreparedProject
{
    /**
     * @param  list<ResolvedModule>  $modules  in install order
     * @param  array<string,string>  $options  option id => effective value, in order
     * @param  array<string,string>  $env  ENV_KEY => value the options set
     * @param  array<string,string>  $requestedOptions  option id => value given with --option or --gateway (no plan)
     * @param  list<string>  $without  modules left out with --without (no plan), trimmed and lower-case
     * @param  list<string>  $warnings  printed before anything else
     * @param  bool  $replaceFailed  the target is an unfinished install (it has the marker) that the install deletes first
     */
    public function __construct(
        public readonly string $name,
        public readonly string $client,
        public readonly string $preset,
        public readonly string $country,
        public readonly string $destination,
        public readonly string $target,
        public readonly ?string $planFile,
        public readonly ?PlanResult $planResult,
        public readonly array $modules,
        public readonly array $options,
        public readonly array $env,
        public readonly array $requestedOptions,
        public readonly array $without,
        public readonly array $warnings,
        public readonly bool $replaceFailed = false,
        public readonly string $workspace = 'full',
    ) {
    }

    /** @return list<ResolvedModule> the backend modules only, in install order */
    public function backendModules(): array
    {
        return array_values(array_filter($this->modules, fn (ResolvedModule $m) => $m->isModule()));
    }

    /** @return list<ResolvedModule> the pieces that are not backend modules (AI, docs, tools, MCP), in install order */
    public function pieces(): array
    {
        return array_values(array_filter($this->modules, fn (ResolvedModule $m) => ! $m->isModule()));
    }
}
