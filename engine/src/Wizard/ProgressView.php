<?php

declare(strict_types=1);

namespace Kit\Wizard;

use Kit\Install\Installer;
use KitUi\Runs;
use Kit\Program;
use Symfony\Component\Console\Terminal;

// The run folders (web/server/Runs.php) are shared with kit ui's page.
if (is_file(dirname(__DIR__, 3).'/web/server/Runs.php')) {
    require_once dirname(__DIR__, 3).'/web/server/Runs.php';
}

/**
 * Step 8's progress (engine/README.md, "kit wizard"): reads a run's events file (docs/KIT-EVENTS.md) and prints the
 * steps, warnings and the final screen; handles Ctrl+C during the install (once: cancel; twice: stop waiting), a process
 * that ended without a final event, and a long silence. It does not ask "Try again": the command does, from the result.
 * The command resets the Interrupt before watch(): a press counted earlier would cancel at once.
 */
final class ProgressView
{
    /** Seconds without any event while the process lives before one "no news" line. */
    public const SILENCE = 30;

    /** Seconds of a step between two "still working" lines when the output is not decorated. */
    public const STILL = 30;

    /** Lines of the log (and of stdout.txt, stderr.txt) shown after a failure. */
    public const TAIL_LINES = 20;

    private const TAIL_BYTES = 65536;

    private readonly float $pollSeconds;

    /** @var \Closure(int): void */
    private readonly \Closure $sleep;

    /** @var \Closure(): float */
    private readonly \Closure $clock;

    /** The step line written without its end ("[i/n] label"), or null when no line is open. */
    private ?string $open = null;

    /** Length of the open line as last written (with the heartbeat part), to clear it on a rewrite. */
    private int $openLength = 0;

    /** The "still working" lines already printed for the open step (non-decorated). */
    private int $stillPrinted = 0;

    private ?string $startLog = null;

    /**
     * @param  (callable(int): void)|null  $sleep  test hook for each wait, given microseconds (default usleep)
     * @param  (callable(): float)|null  $clock  test hook for the time in seconds (default microtime(true))
     */
    public function __construct(
        private readonly Io $io,
        private readonly Interrupt $interrupt,
        float $pollSeconds = 0.25,
        ?callable $sleep = null,
        ?callable $clock = null,
    ) {
        $this->pollSeconds = max(0.01, $pollSeconds);
        $this->sleep = $sleep !== null ? \Closure::fromCallable($sleep) : static function (int $microseconds): void {
            usleep($microseconds);
        };
        $this->clock = $clock !== null ? \Closure::fromCallable($clock) : static fn (): float => microtime(true);
    }

    /** Watches a run until its final event, a stop without one, or a second Ctrl+C. */
    public function watch(RunHandle $h): RunResult
    {
        $this->open = null;
        $this->openLength = 0;
        $this->stillPrinted = 0;
        $this->startLog = null;
        $offset = 0;
        $handled = 0;
        $lastNews = ($this->clock)();
        $silenceSaid = false;
        $cancelSent = $h->cancelAsked();
        if ($cancelSent) {
            $this->say('Cancelling: waiting for the current step to stop', 'warn');
        }

        while (true) {
            [$final, $offset, $news] = $this->drain($h, $offset);
            if ($final !== null) {
                return $this->finish($h, $final);
            }
            if ($news) {
                $lastNews = ($this->clock)();
                $silenceSaid = false;
            }

            // The first press asks the cancel; a press after a cancel was asked (here or before, e.g. step 0) stops waiting.
            $presses = $this->interrupt->count();
            if ($presses > $handled) {
                $handled = $presses;
                if ($cancelSent) {
                    return $this->detached($h);
                }
                $h->cancel();
                $cancelSent = true;
                $this->say('Cancelling: waiting for the current step to stop', 'warn');
                if ($presses >= 2) {
                    return $this->detached($h);
                }
            }

            if (! $h->alive()) {
                // The engine may have written its final event just before it ended.
                [$final, $offset] = $this->drain($h, $offset);

                return $final !== null ? $this->finish($h, $final) : $this->lost($h);
            }

            if (! $silenceSaid && ($this->clock)() - $lastNews >= self::SILENCE) {
                $this->say('No news from the install for '.self::SILENCE.' s; still waiting (Ctrl+C cancels)', 'warn');
                $silenceSaid = true;
            }

            ($this->sleep)((int) round($this->pollSeconds * 1000000));
        }
    }

    /**
     * Prints every whole event line from $offset; stops at the final event.
     *
     * @return array{0:?\stdClass, 1:int, 2:bool} the final event, the next offset, whether any line came
     */
    private function drain(RunHandle $h, int $offset): array
    {
        $news = false;
        while (true) {
            [$events, $next, $atEnd] = Runs::readLines($h->eventsFile, $offset);
            $news = $news || $next > $offset;
            foreach ($events as $event) {
                if (in_array($event->type ?? null, Runs::FINAL, true)) {
                    return [$event, $next, true];
                }
                $this->event($event);
            }
            if ($atEnd || $next === $offset) {
                return [null, $next, $news];
            }
            $offset = $next;
        }
    }

    private function event(\stdClass $e): void
    {
        switch ($e->type ?? null) {
            case 'start':
                $this->closeLine();
                $this->io->title('Creating '.self::text($e->project ?? '').' in '.self::text($e->target ?? ''));
                $this->startLog = is_string($e->log ?? null) ? $e->log : null;
                if ($this->startLog !== null) {
                    $this->io->line('Log: '.$this->startLog, 'dim');
                }
                $total = is_int($e->total ?? null) ? $e->total : (is_array($e->steps ?? null) ? count($e->steps) : 0);
                $this->io->line($total.' steps');
                break;
            case 'step_start':
                $this->closeLine();
                $this->openStep(self::stepText($e));
                break;
            case 'heartbeat':
                $this->heartbeat($e);
                break;
            case 'step_done':
                $base = self::stepText($e);
                if ($this->open === null || $this->open !== $base) {
                    $this->closeLine();
                    $this->io->raw($base);
                } elseif ($this->openLength > mb_strlen($base)) {
                    $this->rewrite($base);
                }
                $this->open = null;
                $this->openLength = 0;
                if (($e->status ?? null) === 'skipped') {
                    $this->io->line(' skipped', 'dim');
                } else {
                    $seconds = is_int($e->seconds ?? null) || is_float($e->seconds ?? null) ? (float) $e->seconds : 0.0;
                    $this->io->line(' ok '.number_format($seconds, 1, '.', '').' s', 'ok');
                }
                break;
            case 'warn':
                $this->say('warning '.self::text($e->code ?? '').'  '.self::text($e->message ?? ''), 'warn');
                break;
            default:
                // Types this wizard does not know are ignored (docs/KIT-EVENTS.md).
        }
    }

    private function heartbeat(\stdClass $e): void
    {
        $elapsed = is_int($e->elapsed ?? null) || is_float($e->elapsed ?? null) ? (float) $e->elapsed : 0.0;
        $base = self::stepText($e);
        if ($this->io->decorated()) {
            if ($this->open !== $base) {
                $this->closeLine();
                $this->open = $base;
            }
            $this->rewrite($base.' ... '.(int) round($elapsed).' s');

            return;
        }
        if ($this->open !== null && $this->open !== $base) {
            $this->closeLine();
        }
        $due = (int) floor($elapsed / self::STILL);
        if ($due > $this->stillPrinted) {
            $this->stillPrinted = $due;
            $this->say('  still working, '.($due * self::STILL).' s', 'dim');
        }
    }

    private function openStep(string $base): void
    {
        $this->io->raw($base);
        $this->open = $base;
        $this->openLength = mb_strlen($base);
        $this->stillPrinted = 0;
    }

    /** Rewrites the open line with \r (decorated output only), cut to the terminal width so it never wraps. */
    private function rewrite(string $text): void
    {
        $width = max(20, (new Terminal())->getWidth() - 1);
        $text = mb_strimwidth($text, 0, $width, '');
        $pad = max(0, $this->openLength - mb_strlen($text));
        $this->io->raw("\r".$text.($pad > 0 ? str_repeat(' ', $pad)."\r".$text : ''));
        $this->openLength = mb_strlen($text);
    }

    /** Ends the open step line, if any, so the next line starts clean. */
    private function closeLine(): void
    {
        if ($this->open !== null) {
            $this->io->line();
            $this->open = null;
            $this->openLength = 0;
        }
    }

    private function say(string $text, ?string $style = null): void
    {
        $this->closeLine();
        $this->io->line($text, $style);
    }

    // ---------------------------------------------------------------- final screens

    private function finish(RunHandle $h, \stdClass $final): RunResult
    {
        $this->closeLine();
        // Our own process writes its summary line and ends: wait a moment so exit.json is written and the lock freed.
        for ($i = 0; $i < 40 && $h->ownsProcess() && $h->alive(); $i++) {
            usleep(50000);
        }
        $state = (string) $final->type;
        if ($state === 'done') {
            $this->doneScreen($final);
        } elseif ($state === 'error') {
            $this->errorScreen($h, $final);
        } else {
            $this->cancelledScreen($h, $final);
        }

        return RunResult::of($state, $final, $h);
    }

    private function doneScreen(\stdClass $e): void
    {
        $target = self::text($e->target ?? '');
        $this->io->line();
        $this->io->line('Project ready: '.$target, 'ok');
        if (is_int($e->seconds ?? null) || is_float($e->seconds ?? null)) {
            $this->io->line('Done in '.number_format((float) $e->seconds, 1, '.', '').' s', 'dim');
        }
        $open = Runs::openCommands($target, self::os());
        $this->io->line('Open it:');
        $this->io->line('  '.$open['vscode']);
        $this->io->line('  '.$open['claude']);
        if (is_string($e->readme ?? null) && $e->readme !== '') {
            $this->io->line('Getting started: '.$e->readme);
        }
        $audit = ($e->audit ?? null) instanceof \stdClass ? Installer::auditLine((array) $e->audit) : null;
        if ($audit !== null) {
            $this->io->line($audit, ($e->audit->state ?? '') === 'clean' ? 'dim' : 'warn');
        }
        $steps = is_array($e->firstRun ?? null) ? array_values(array_filter($e->firstRun, 'is_string')) : [];
        if ($steps !== []) {
            $this->io->line('First steps:');
            foreach ($steps as $i => $step) {
                $this->io->line('  '.($i + 1).'. '.$step);
            }
        }
    }

    private function errorScreen(RunHandle $h, \stdClass $e): void
    {
        $code = self::text($e->code ?? '');
        $this->io->line();
        $errors = is_array($e->errors ?? null) ? array_values(array_filter($e->errors, 'is_string')) : null;
        if (($e->step ?? null) === null && $errors !== null) {
            // A refusal: nothing was created. The engine's own errors and warnings, as kit new --dry-run gives them.
            $this->io->line($code === 'E_TARGET_INCOMPLETE'
                ? 'The target is an unfinished install ('.$code.'):'
                : 'The engine refused the plan ('.$code.'):', 'error');
            foreach ($errors as $line) {
                $this->io->line('  '.$line, 'error');
            }
            foreach (is_array($e->warnings ?? null) ? array_filter($e->warnings, 'is_string') : [] as $line) {
                $this->io->line('  '.$line, 'warn');
            }
            if ($code === 'E_TARGET_INCOMPLETE' && $h->target !== null) {
                $this->io->line('The unfinished folder: '.$h->target);
            }
        } else {
            $step = self::stepText($e);
            $this->io->line('Failed'.($step !== '' ? ' at '.$step : '').':', 'error');
            $this->io->line('  '.$code.'  '.self::text($e->message ?? ''), 'error');
        }
        $this->keptLine($e);
        $log = is_string($e->log ?? null) ? $e->log : ($this->startLog ?? $h->logFile);
        if (is_file($log) && filesize($log) > 0) {
            $this->io->line('Log: '.$log);
            $this->tail('Last lines of the log:', $log);
        }
    }

    private function cancelledScreen(RunHandle $h, \stdClass $e): void
    {
        $this->io->line();
        $this->io->line('Cancelled.', 'warn');
        $this->keptLine($e);
        $log = $this->startLog ?? $h->logFile;
        if (is_file($log)) {
            $this->io->line('Log: '.$log, 'dim');
        }
    }

    private function keptLine(\stdClass $e): void
    {
        if (($e->kept ?? false) === true && is_string($e->target ?? null)) {
            $this->io->line('The unfinished project is kept: '.$e->target.' (marked .kit-incomplete)');
        }
    }

    private function lost(RunHandle $h): RunResult
    {
        $this->closeLine();
        $this->io->line();
        $code = $h->exitCode();
        $this->io->line('The install stopped without saying why'.($code !== null ? ' (exit code '.$code.')' : '').'.', 'error');
        $this->io->line('Run folder: '.$h->dir);
        $this->tail('stdout.txt:', $h->dir.DIRECTORY_SEPARATOR.'stdout.txt');
        $this->tail('stderr.txt:', $h->dir.DIRECTORY_SEPARATOR.'stderr.txt');
        $log = $this->startLog ?? $h->logFile;
        if (is_file($log) && filesize($log) > 0) {
            $this->io->line('Log: '.$log);
            $this->tail('Last lines of the log:', $log);
        }
        if ($h->target !== null) {
            if (is_file($h->target.DIRECTORY_SEPARATOR.'.kit-incomplete')) {
                $this->io->line('The unfinished project is kept: '.$h->target.' (marked .kit-incomplete)');
            } elseif (is_dir($h->target)) {
                $this->io->line('The folder: '.$h->target);
            }
        }

        return RunResult::of(RunResult::LOST, null, $h);
    }

    private function detached(RunHandle $h): RunResult
    {
        $this->closeLine();
        $this->io->line();
        $this->io->line('Stopped waiting. The install goes on by itself until it stops (a cancel was asked).', 'warn');
        $this->io->line('Run folder: '.$h->dir);
        $this->io->line('Log: '.($this->startLog ?? $h->logFile));
        if ($h->target !== null) {
            $this->io->line('Target: '.$h->target);
        }
        $this->io->line(Program::name().' ui or the next '.Program::name().' wizard shows how it ended.', 'dim');

        return RunResult::of(RunResult::DETACHED, null, $h);
    }

    /** The last TAIL_LINES lines of a file under a heading; nothing when the file is missing or empty. */
    private function tail(string $heading, string $file): void
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return;
        }
        $size = (int) fstat($handle)['size'];
        fseek($handle, max(0, $size - self::TAIL_BYTES));
        $text = (string) stream_get_contents($handle);
        fclose($handle);
        if ($size > self::TAIL_BYTES) {
            $cut = strpos($text, "\n");
            $text = $cut === false ? $text : substr($text, $cut + 1);
        }
        $lines = preg_split('/\r?\n/', rtrim($text, "\r\n")) ?: [];
        if ($lines === [] || $lines === ['']) {
            return;
        }
        $this->io->line($heading, 'dim');
        foreach (array_slice($lines, -self::TAIL_LINES) as $line) {
            $this->io->line('  '.$line, 'dim');
        }
    }

    /** "[i/n] label" of a step event; the label alone when the numbers are missing. */
    private static function stepText(\stdClass $e): string
    {
        $label = self::text($e->label ?? ($e->step ?? ''));
        if (is_int($e->index ?? null) && is_int($e->total ?? null)) {
            return '['.$e->index.'/'.$e->total.'] '.$label;
        }

        return $label;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function os(): string
    {
        return match (PHP_OS_FAMILY) {
            'Windows' => 'windows',
            'Darwin' => 'mac',
            default => 'linux',
        };
    }
}
