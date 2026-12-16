<?php

declare(strict_types=1);

namespace Kit\Project;

use Kit\KitException;

/**
 * `kit new` refused before creating anything. $lines are printed as errors (the plan errors plus their count line, or
 * the one message the PowerShell installer throws); $errors are the same problems for --json; $warnings were printed before.
 * $errorCode is the code of the refusal event (docs/KIT-EVENTS.md).
 */
final class NewProjectRefused extends KitException
{
    /**
     * @param  list<string>  $lines
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     */
    public function __construct(public readonly array $lines, public readonly array $errors, public readonly array $warnings = [], public readonly string $errorCode = 'E_REFUSED')
    {
        parent::__construct(implode("\n", $lines));
    }
}
