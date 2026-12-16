<?php

declare(strict_types=1);

namespace Kit\Project;

use Kit\Catalog\Catalog;
use Kit\Catalog\ResolvedModule;
use Kit\Install\Installer;
use Kit\KitException;
use Kit\Paths;
use Kit\Plan\Options;
use Kit\Plan\PlanChecker;
use Kit\Support\Json;
use Kit\Support\Ps;

/**
 * The checks the PowerShell installer runs before it creates anything (lines 52 to 103 of the script), in the same order and
 * with the same messages. The one change: a message naming a parameter names the `kit new` flag instead
 * (-Name becomes --name), see FLAGS. Refusals throw NewProjectRefused; nothing is ever written.
 */
final class NewProjectPreparer
{
    /** the PowerShell installer parameter => the `kit new` flag. The parity test maps the PowerShell messages with it. */
    public const FLAGS = [
        'Name' => '--name',
        'Client' => '--client',
        'Destination' => '--destination',
        'Modules' => '--module',
        'Without' => '--without',
        'Gateway' => '--gateway',
        'Option' => '--option',
        'Preset' => '--preset',
        'Country' => '--country',
        'Plan' => '--plan',
        'DryRun' => '--dry-run',
        'SkipInstall' => '--skip-install',
        'ReplaceFailed' => '--replace-failed',
        'Workspace' => '--workspace',
    ];

    private const PRESETS = ['standard', 'bare'];

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(private readonly string $kitRoot, private readonly string $cwd)
    {
    }

    public function prepare(NewProjectInput $in): PreparedProject
    {
        $this->warnings = [];
        $optionalRoot = Paths::modulesOptional($this->kitRoot);
        $profilesRoot = Paths::profiles($this->kitRoot);

        // Parameter binding: [ValidateSet("standard","bare")] (case-insensitive, as PowerShell compares).
        if ($in->preset !== null && ! Ps::contains(self::PRESETS, $in->preset)) {
            $this->refuse("Cannot validate argument on parameter 'Preset'. The argument \"{$in->preset}\" does not belong to the set \"standard,bare\" specified by the ValidateSet attribute. Supply an argument that is in the set and then try the command again.");
        }

        $name = $in->name ?? '';
        $client = $in->client ?? 'Client';
        $country = $in->country ?? 'sa';
        $presetName = $in->preset ?? 'standard';
        $workspace = $in->workspace ?? Options::DEFAULT_WORKSPACE;
        $plan = $in->plan ?? '';
        if (! Ps::truthy($name) && ! Ps::truthy($plan)) {
            $this->refuse('Give '.self::FLAGS['Name'].' or '.self::FLAGS['Plan']);
        }

        $planResult = null;
        $planFile = null;
        $requestedOptions = [];
        $without = [];
        if (Ps::truthy($plan)) {
            // With a plan, everything the plan decides must not be given again on the command line.
            $clash = $in->givenWithPlan();
            if ($clash !== []) {
                $this->refuse('With '.self::FLAGS['Plan'].', do not also give '.implode(', ', array_map(fn ($p) => self::FLAGS[$p], $clash)));
            }
            $resolved = Ps::resolvePath($plan, $this->cwd);
            $planFile = file_exists($resolved) ? $resolved : $plan;
            $planResult = (new PlanChecker($optionalRoot, $profilesRoot, $this->kitRoot))->check($planFile);
            $this->warnings = $planResult->warnings;
            if (! $planResult->ok) {
                throw new NewProjectRefused(
                    [...$planResult->errors, 'Plan has '.count($planResult->errors).' error(s). Nothing was created.'],
                    $planResult->errors,
                    $this->warnings,
                );
            }
            $name = Ps::str(Ps::prop($planResult->plan, 'project'));
            $client = Ps::str(Ps::prop($planResult->plan, 'client'));
            $presetName = Ps::str(Ps::prop($planResult->plan, 'preset'));
            $modules = $planResult->modules;
            $options = $planResult->options;
            $env = $planResult->env;
            $country = $planResult->country;
            $workspace = $planResult->workspace;
        }

        $countries = Paths::countries($this->kitRoot);
        if (! Ps::contains($countries, $country)) {
            $this->refuse("Country '$country' has no data in the kit. Available: ".implode(', ', $countries));
        }

        // -notmatch ignores case, so "Acme" passes (copied for parity; on the P9 list).
        if (preg_match('/^[a-z0-9][a-z0-9-]*$/i', $name) !== 1) {
            $this->refuse("Name must be kebab-case (letters, digits, dashes): '$name'");
        }
        $template = $this->kitRoot.DIRECTORY_SEPARATOR.'template';
        if (! file_exists($template)) {
            $this->refuse("Template folder not found: $template");
        }

        $destination = Ps::resolvePath($in->destination ?? $this->cwd, $this->cwd);
        if (! file_exists($destination)) {
            $this->refuse("Cannot find path '$destination' because it does not exist.");
        }
        $target = Ps::joinPath($destination, $name);
        // An install of `kit new` that failed or was cancelled keeps its folder with a marker (docs/KIT-EVENTS.md).
        $unfinished = file_exists($target) && is_file($target.DIRECTORY_SEPARATOR.Installer::MARKER);
        if ($unfinished && ! $in->replaceFailed) {
            $message = "Target is an unfinished install (it has ".Installer::MARKER."): $target. Delete it, or run again with --replace-failed.";
            throw new NewProjectRefused([$message], [$message], $this->warnings, 'E_TARGET_INCOMPLETE');
        }
        if (file_exists($target) && ! $unfinished) {
            $this->refuse("Target already exists: $target");
        }

        if ($planResult === null) {
            $without = array_values(array_map(fn ($w) => mb_strtolower(trim($w)), array_filter($in->without, fn ($w) => Ps::truthy($w))));
            $profile = Json::read($profilesRoot.DIRECTORY_SEPARATOR."$presetName.json");
            $requested = array_values(array_filter(Ps::list(Ps::prop($profile, 'modules')), fn ($m) => ! Ps::contains($without, $m)));
            $requested = [...array_map(fn ($m) => Ps::str($m), $requested), ...$in->modules];
            // The workspace: the pieces beside the backend (AI layer, docs, tools), after the backend modules.
            $catalog = new Catalog($optionalRoot);
            $workspacePieces = Options::workspacePieces($profilesRoot, $workspace);
            if ($workspacePieces === null) {
                $this->refuse("Workspace '$workspace' does not exist. Use one of: ".implode(', ', Options::workspaces($profilesRoot)));
            }
            foreach ($without as $w) {
                if ($catalog->has($w) && Ps::prop($catalog->rawInfo($w), 'always') === true) {
                    $this->refuse("Cannot leave out $w: every project needs it.");
                }
            }
            $kept = Options::withoutDependants($catalog, array_values(array_filter($workspacePieces, fn ($p) => $catalog->has($p))), $without);
            foreach ($kept['dropped'] as $piece => $needs) {
                $this->warnings[] = "Left out $piece too: it needs $needs.";
            }
            $requested = [...$requested, ...$kept['keep']];
            $requestedOptions = $this->optionArgs($in->options);
            if (Ps::truthy($in->gateway ?? '')) {
                if (Ps::lookup($requestedOptions, 'payments.driver') !== null) {
                    $this->refuse('Give '.self::FLAGS['Gateway'].' or '.self::FLAGS['Option'].' payments.driver=..., not both.');
                }
                $requestedOptions['payments.driver'] = (string) $in->gateway;
                $requested[] = 'payments'; // --gateway implies the payments module
            }
            try {
                $modules = $catalog->resolve($requested);
            } catch (KitException $e) {
                $this->refuse($e->getMessage());
            }
            $needed = array_values(array_map(fn (ResolvedModule $m) => $m->name, array_filter($modules, fn (ResolvedModule $m) => Ps::contains($without, $m->name))));
            if ($needed !== []) {
                $this->refuse('Cannot leave out '.implode(', ', $needed).': another chosen module depends on it.');
            }
            // Two chosen pieces that conflict are refused here too (before, only a plan file was checked for it).
            $names = array_map(fn (ResolvedModule $m) => $m->name, $modules);
            foreach ($modules as $m) {
                foreach ($m->conflicts as $c) {
                    if (Ps::truthy($c) && Ps::contains($names, $c)) {
                        $this->refuse("E_CONFLICT  '{$m->name}' conflicts with '$c'. Fix: leave one of them out (".self::FLAGS['Without'].')');
                    }
                }
            }
            $resolvedOptions = Options::resolve($modules, $requestedOptions);
            if ($resolvedOptions['errors'] !== []) {
                throw new NewProjectRefused($resolvedOptions['errors'], $resolvedOptions['errors'], $this->warnings);
            }
            // Legal weight: a plan file must list these under "acknowledged"; without a plan the user is told.
            foreach ($modules as $m) {
                if ($m->legal) {
                    $this->warnings[] = "W_LEGAL  '{$m->name}' carries legal or licensing weight: confirm it with the client (a plan file records that under \"acknowledged\")";
                }
                foreach ($m->options as $o) {
                    $id = "{$m->name}.".Ps::str($o->key);
                    $value = Ps::lookup($resolvedOptions['values'], $id);
                    if (($o->legal ?? null) === true && $value !== null && ! Ps::eq($value, $o->default)) {
                        $this->warnings[] = "W_LEGAL  '$id' = '$value' carries legal or licensing weight: confirm it with the client (a plan file records that under \"acknowledged\")";
                    }
                }
            }
            $options = $resolvedOptions['values'];
            $env = $resolvedOptions['env'];
            foreach (Options::warnings($options, array_map(fn (ResolvedModule $m) => $m->name, $modules)) as $w) {
                $this->warnings[] = $w;
            }
        }

        return new PreparedProject(
            name: $name,
            client: $client,
            preset: $presetName,
            country: $country,
            destination: $destination,
            target: $target,
            planFile: $planFile,
            planResult: $planResult,
            modules: $modules,
            options: $options,
            env: $env,
            requestedOptions: $requestedOptions,
            without: $without,
            warnings: $this->warnings,
            replaceFailed: $unfinished,
            workspace: $workspace,
        );
    }

    /**
     * Port of ConvertFrom-KitOptionArgs: module.key=value items into id => value. Like a PowerShell hashtable the ids
     * ignore case: a later item with another spelling replaces the value and keeps the first spelling.
     *
     * @param  list<string>  $items
     * @return array<string,string>
     */
    private function optionArgs(array $items): array
    {
        $table = [];
        foreach ($items as $item) {
            if (! Ps::truthy($item)) {
                continue;
            }
            if (preg_match('/^([^=]+)=(.*)$/s', $item, $m) !== 1) {
                $this->refuse(self::FLAGS['Option']." must look like module.key=value: '$item'");
            }
            $key = trim($m[1]);
            $existing = null;
            foreach (array_keys($table) as $k) {
                if (mb_strtolower((string) $k) === mb_strtolower($key)) {
                    $existing = $k;
                }
            }
            $table[$existing ?? $key] = trim($m[2]);
        }

        return $table;
    }

    private function refuse(string $message): never
    {
        throw new NewProjectRefused(explode("\n", $message), [$message], $this->warnings);
    }
}
