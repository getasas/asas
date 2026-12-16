<?php

declare(strict_types=1);

namespace Kit\Wizard;

/**
 * Counts Ctrl+C presses instead of letting them kill the wizard. On Windows: sapi_windows_set_ctrl_handler (Ctrl+C and
 * Ctrl+Break); elsewhere pcntl SIGINT when the extension is loaded (without it Ctrl+C stops the wizard at once, and a
 * running install goes on: it was started in its own session). Tests call press().
 */
final class Interrupt
{
    private int $presses = 0;

    private bool $installed = false;

    /** Starts catching Ctrl+C. Returns false when this PHP cannot catch it. */
    public function install(): bool
    {
        if ($this->installed) {
            return true;
        }
        if (PHP_OS_FAMILY === 'Windows' && function_exists('sapi_windows_set_ctrl_handler')) {
            $this->installed = @sapi_windows_set_ctrl_handler(function (int $event): void {
                $this->press();
            }, true);
        } elseif (function_exists('pcntl_signal') && function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            $this->installed = pcntl_signal(SIGINT, fn () => $this->press());
        }

        return $this->installed;
    }

    /** Gives Ctrl+C back to the system. */
    public function uninstall(): void
    {
        if (! $this->installed) {
            return;
        }
        if (PHP_OS_FAMILY === 'Windows' && function_exists('sapi_windows_set_ctrl_handler')) {
            @sapi_windows_set_ctrl_handler(null, false);
        } elseif (function_exists('pcntl_signal')) {
            pcntl_signal(SIGINT, SIG_DFL);
        }
        $this->installed = false;
    }

    public function press(): void
    {
        $this->presses++;
    }

    /** Presses since the last reset(). */
    public function count(): int
    {
        return $this->presses;
    }

    public function pressed(): bool
    {
        return $this->presses > 0;
    }

    public function reset(): void
    {
        $this->presses = 0;
    }
}
