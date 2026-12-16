<?php

declare(strict_types=1);

namespace Kit\Install;

/** A face asked for a cancel (the <events>.cancel file); the installer stops at the next check. */
final class Cancelled extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Cancelled on request.');
    }
}
