<?php

declare(strict_types=1);

namespace Kit\Wizard;

/**
 * How a watched run ended, for the command: the state, the final event, the exit code, and whether "Try again" (a new
 * run with --replace-failed) or a return to the plan menu fits.
 */
final class RunResult
{
    public const DONE = 'done';

    public const ERROR = 'error';

    public const CANCELLED = 'cancelled';

    /** The process ended without a final event. */
    public const LOST = 'lost';

    /** A second Ctrl+C: the wizard stopped waiting; the install goes on by itself. */
    public const DETACHED = 'detached';

    private const EXIT = [self::DONE => 0, self::ERROR => 1, self::CANCELLED => 130, self::LOST => 1, self::DETACHED => 130];

    private function __construct(
        public readonly string $state,
        public readonly ?\stdClass $final,
        public readonly int $exitCode,
        /** A kept folder with the marker, E_TARGET_INCOMPLETE, cancelled or lost: a new run with --replace-failed fits. */
        public readonly bool $canRetry,
        /** A refusal (E_REFUSED): the plan needs a change, so the command goes back to the plan menu. */
        public readonly bool $backToPlan,
        public readonly string $run,
        public readonly string $dir,
        public readonly ?string $target,
    ) {
    }

    public static function of(string $state, ?\stdClass $final, RunHandle $handle): self
    {
        $code = is_string($final->code ?? null) ? $final->code : null;
        $kept = ($final->kept ?? false) === true;
        $canRetry = match ($state) {
            self::CANCELLED, self::LOST => true,
            self::ERROR => $kept || $code === 'E_TARGET_INCOMPLETE',
            default => false,
        };
        $target = is_string($final->target ?? null) ? $final->target : $handle->target;

        return new self($state, $final, self::EXIT[$state] ?? 1, $canRetry, $state === self::ERROR && $code === 'E_REFUSED', $handle->run, $handle->dir, $target);
    }
}
