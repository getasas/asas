<?php

declare(strict_types=1);

namespace Kit\Wizard;

/** The user stopped the wizard at a prompt (Ctrl+C or the end of the input). Nothing more is asked or written. */
final class Aborted extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Stopped.');
    }
}
