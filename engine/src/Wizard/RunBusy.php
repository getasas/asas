<?php

declare(strict_types=1);

namespace Kit\Wizard;

/** A run is live already (from kit ui or another wizard): nothing else starts until it ends. */
final class RunBusy extends \RuntimeException
{
    public function __construct(public readonly string $run)
    {
        parent::__construct('A project is being created already (run '.$run.'). Wait for it to end, or cancel it.');
    }
}
