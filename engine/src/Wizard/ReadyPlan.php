<?php

declare(strict_types=1);

namespace Kit\Wizard;

/** A saved plan the user confirmed for Create: the plan, its file, the destination folder and the project folder. */
final class ReadyPlan
{
    public function __construct(
        public readonly \stdClass $plan,
        public readonly string $path,
        public readonly string $destination,
        public readonly string $target,
    ) {
    }
}
