<?php

declare(strict_types=1);

namespace Kit\Wizard;

use KitUi\Runs;

// The run folders (web/server/Runs.php) are shared with kit ui's page.
if (is_file(dirname(__DIR__, 3).'/web/server/Runs.php')) {
    require_once dirname(__DIR__, 3).'/web/server/Runs.php';
}

/**
 * One run folder being watched: started by this wizard (it holds the process and the lock) or found live at the start
 * (attached: from kit ui or another wizard, known only by its files and pid.json). Every face may cancel a run: the
 * cancel file is the run's.
 */
final class RunHandle
{
    /** Seconds between two process checks of an attached run (tasklist on Windows is slow). */
    private const CHECK_EVERY = 1.0;

    public readonly string $dir;

    public readonly string $eventsFile;

    public readonly string $cancelFile;

    public readonly string $logFile;

    /** @var resource|null */
    private $process;

    private readonly bool $owned;

    private ?int $exitCode = null;

    private bool $ended = false;

    private float $checkedAt = 0.0;

    private bool $lastAlive = true;

    /**
     * @param  resource|null  $process  the process when this wizard started it; null when attached
     * @param  bool  $ownsLock  whether active.lock was taken for this run here (released when the process ends)
     */
    public function __construct(
        public readonly string $root,
        public readonly string $run,
        public readonly ?string $target,
        public readonly int $pid,
        $process = null,
        private readonly bool $ownsLock = false,
        public readonly ?string $project = null,
    ) {
        $this->dir = rtrim($root, '\\/').DIRECTORY_SEPARATOR.$run;
        $this->eventsFile = $this->dir.DIRECTORY_SEPARATOR.'events.ndjson';
        $this->cancelFile = $this->eventsFile.'.cancel';
        $this->logFile = $this->eventsFile.'.log';
        $this->process = is_resource($process) ? $process : null;
        $this->owned = $this->process !== null;
    }

    /** Whether this wizard started the process (false when attached to a run found live). */
    public function ownsProcess(): bool
    {
        return $this->owned;
    }

    /**
     * Whether the install process still runs. Our own process: proc_get_status; when it has ended, exit.json is
     * written (as kit ui does) and our lock released. Attached: exit.json ends it, else the pid in pid.json is checked
     * (at most once a second); a run with no pid.json yet (a kit ui request not launched) counts by its state.
     */
    public function alive(): bool
    {
        if ($this->ended) {
            return false;
        }
        if ($this->process !== null) {
            $status = proc_get_status($this->process);
            if ($status['running']) {
                return true;
            }
            $this->exitCode = (int) $status['exitcode'];
            if (! is_file($this->dir.DIRECTORY_SEPARATOR.'exit.json')) {
                Runs::writeExit($this->dir, $this->exitCode);
            }
            proc_close($this->process);
            $this->process = null;

            return $this->end();
        }
        clearstatcache(true, $this->dir.DIRECTORY_SEPARATOR.'exit.json');
        if (is_file($this->dir.DIRECTORY_SEPARATOR.'exit.json')) {
            $code = (Runs::readJson($this->dir.DIRECTORY_SEPARATOR.'exit.json') ?? [])['code'] ?? null;
            $this->exitCode = is_int($code) ? $code : null;

            return $this->end();
        }
        if (microtime(true) - $this->checkedAt < self::CHECK_EVERY) {
            return $this->lastAlive;
        }
        $this->checkedAt = microtime(true);
        $pid = (int) ((Runs::readJson($this->dir.DIRECTORY_SEPARATOR.'pid.json') ?? [])['pid'] ?? 0);
        if ($pid > 0) {
            $this->lastAlive = Runs::pidAlive($pid);
        } else {
            try {
                $this->lastAlive = in_array((new Runs($this->root))->inspect($this->run)['state'], Runs::LIVE, true);
            } catch (\Throwable) {
                $this->lastAlive = false;
            }
        }

        return $this->lastAlive ?: $this->end();
    }

    /** The exit code when the process has ended and it is known (our own process, or exit.json). */
    public function exitCode(): ?int
    {
        return $this->exitCode;
    }

    /** Asks for a cancel: writes the cancel file once. False when it could not be written. */
    public function cancel(): bool
    {
        if (is_file($this->cancelFile)) {
            return true;
        }

        return @file_put_contents($this->cancelFile, gmdate('Y-m-d\TH:i:s\Z')."\n") !== false;
    }

    public function cancelAsked(): bool
    {
        clearstatcache(true, $this->cancelFile);

        return is_file($this->cancelFile);
    }

    /** The run's state as kit ui works it out from the files (starting, running, cancelling, done, error, cancelled, lost). */
    public function state(): string
    {
        try {
            return (new Runs($this->root))->inspect($this->run)['state'];
        } catch (\Throwable) {
            return 'lost';
        }
    }

    private function end(): bool
    {
        $this->ended = true;
        $this->lastAlive = false;
        if ($this->ownsLock) {
            $lock = rtrim($this->root, '\\/').DIRECTORY_SEPARATOR.'active.lock';
            if (trim((string) @file_get_contents($lock)) === $this->run) {
                @unlink($lock);
            }
        }

        return false;
    }
}
