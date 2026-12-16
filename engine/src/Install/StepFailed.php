<?php

declare(strict_types=1);

namespace Kit\Install;

/** A step of the install failed. $errorCode is one of the codes of docs/KIT-EVENTS.md (E_STEP, E_PROCESS). */
final class StepFailed extends \RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'E_STEP')
    {
        parent::__construct($message);
    }
}
