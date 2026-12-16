<?php

declare(strict_types=1);

namespace Kit\Project;

/**
 * The inputs of `kit new`, the same as the parameters of the PowerShell installer. A null (or an empty list) means "not given",
 * which matters: with a plan, anything the plan decides must not be given again.
 */
final class NewProjectInput
{
    /**
     * @param  list<string>  $modules
     * @param  list<string>  $without
     * @param  list<string>  $options  each module.key=value
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $client = null,
        public readonly ?string $destination = null,
        public readonly array $modules = [],
        public readonly array $without = [],
        public readonly ?string $gateway = null,
        public readonly array $options = [],
        public readonly ?string $preset = null,
        public readonly ?string $country = null,
        public readonly ?string $plan = null,
        public readonly bool $dryRun = false,
        public readonly bool $skipInstall = false,
        public readonly bool $replaceFailed = false,
        public readonly ?string $workspace = null,
    ) {
    }

    /**
     * The the PowerShell installer parameter names that were given, in the order the PowerShell installer lists them for the plan clash.
     *
     * @return list<string>
     */
    public function givenWithPlan(): array
    {
        $given = [
            'Name' => $this->name !== null,
            'Client' => $this->client !== null,
            'Modules' => $this->modules !== [],
            'Without' => $this->without !== [],
            'Gateway' => $this->gateway !== null,
            'Option' => $this->options !== [],
            'Preset' => $this->preset !== null,
            'Country' => $this->country !== null,
            'Workspace' => $this->workspace !== null,
        ];

        return array_keys(array_filter($given));
    }
}
