<?php

declare(strict_types=1);

namespace Kit\Install;

use Kit\KitException;

/**
 * The NDJSON progress events of `kit new` (docs/KIT-EVENTS.md). With no events file it only keeps the step count, so
 * the installer calls it the same way in both cases. Raw process output goes to <events>.log (masked), or to the
 * $raw callback when there is no events file.
 */
final class Events
{
    public const VERSION = 1;

    public const HEARTBEAT_SECONDS = 5.0;

    public readonly string $run;

    /** @var resource|null */
    private $events = null;

    /** @var resource|null */
    private $log = null;

    private int $seq = 0;

    private int $total = 0;

    /** @var array<string,int> step id => index */
    private array $index = [];

    /** @var array<string,string> step id => label */
    private array $labels = [];

    private ?string $step = null;

    private float $stepStarted = 0.0;

    private float $lastWrite = 0.0;

    private bool $cancellable = true;

    private bool $finished = false;

    /** @var list<string> values never written to the log */
    private array $secrets = [];

    /**
     * @param  string|null  $file  the events file (appended to), or null for no events
     * @param  (callable(string): void)|null  $raw  gets raw process output lines when there is no events file
     */
    public function __construct(public readonly ?string $file = null, private $raw = null)
    {
        $this->run = gmdate('Ymd-His').'-'.bin2hex(random_bytes(3));
        if ($file !== null) {
            $dir = dirname($file);
            if (! is_dir($dir) && ! @mkdir($dir, 0777, true) && ! is_dir($dir)) {
                throw new KitException("Cannot create the folder of the events file: $dir");
            }
            $this->events = @fopen($file, 'ab') ?: throw new KitException("Cannot write the events file: $file");
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    public function logFile(): ?string
    {
        return $this->file === null ? null : $this->file.'.log';
    }

    public function cancelFile(): ?string
    {
        return $this->file === null ? null : $this->file.'.cancel';
    }

    /** @param list<array{id: string, label: string}> $steps */
    public function start(array $steps, array $fields): void
    {
        $this->total = count($steps);
        foreach ($steps as $i => $s) {
            $this->index[$s['id']] = $i + 1;
            $this->labels[$s['id']] = $s['label'];
        }
        if ($this->file !== null) {
            $this->log = @fopen((string) $this->logFile(), 'ab') ?: throw new KitException('Cannot write the log file: '.$this->logFile());
        }
        // "title" is the message of the start line of a run that creates no project (kit add); it is not a field.
        $title = $fields['title'] ?? 'Creating '.($fields['project'] ?? 'the project');
        unset($fields['title']);
        $this->emit('start', null, $title, ['pid' => getmypid(), ...$fields, 'log' => $this->logFile(), 'steps' => $steps]);
    }

    public function stepStart(string $id, string $label): void
    {
        $this->step = $id;
        $this->labels[$id] = $label;
        $this->stepStarted = microtime(true);
        $this->emit('step_start', $id, $label, [], $label);
    }

    public function stepDone(string $id, string $label, string $status = 'ok'): void
    {
        $seconds = round(microtime(true) - $this->stepStarted, 2);
        $this->emit('step_done', $id, $status === 'skipped' ? "Skipped: $label" : "Done: $label", ['status' => $status, 'seconds' => $seconds], $label);
        $this->step = null;
    }

    public function warn(string $message, ?string $code = null): void
    {
        $this->emit('warn', $this->step, $message, ['code' => $code ?? self::codeOf($message)]);
    }

    /** A final event. Only the first final event of a run is written; then the files are closed. */
    public function finish(string $type, string $message, array $fields = [], ?string $code = null): void
    {
        if ($this->finished) {
            return;
        }
        $this->finished = true;
        $this->emit($type, $this->step, $message, ['code' => $code, ...$fields]);
        $this->close();
    }

    private function close(): void
    {
        foreach ([$this->events, $this->log] as $h) {
            if (is_resource($h)) {
                fclose($h);
            }
        }
        $this->events = null;
        $this->log = null;
    }

    public function finished(): bool
    {
        return $this->finished;
    }

    /** From the git step on a cancel is ignored (no half-written git index). */
    public function stopCancels(): void
    {
        $this->cancellable = false;
    }

    /** True when a face asked for a cancel and the run can still be cancelled. */
    public function cancelRequested(): bool
    {
        if (! $this->cancellable || $this->file === null) {
            return false;
        }
        clearstatcache(true, (string) $this->cancelFile());

        return file_exists((string) $this->cancelFile());
    }

    /**
     * Called often during long work: writes a heartbeat when nothing was written for HEARTBEAT_SECONDS and throws
     * Cancelled when a cancel was asked for.
     */
    public function tick(): void
    {
        if ($this->cancelRequested()) {
            throw new Cancelled();
        }
        if ($this->events !== null && $this->step !== null && microtime(true) - $this->lastWrite >= self::HEARTBEAT_SECONDS) {
            $this->emit('heartbeat', $this->step, 'Still working', ['elapsed' => round(microtime(true) - $this->stepStarted, 1)]);
        }
    }

    /** A value that must never reach the log (generated keys). */
    public function secret(string $value): void
    {
        if (strlen($value) >= 8) {
            $this->secrets[] = $value;
        }
    }

    /** One raw line of process output: to the log file (masked) or the raw callback. */
    public function raw(string $text): void
    {
        if ($this->log !== null) {
            fwrite($this->log, self::mask(str_replace($this->secrets, '<secret>', $text)));
            fflush($this->log);
        } elseif ($this->raw !== null) {
            ($this->raw)($text);
        }
    }

    /** Masks key-like values in process output: base64 app keys and long bracketed tokens (jwt:secret prints its secret). */
    public static function mask(string $text): string
    {
        return (string) preg_replace(['/base64:[A-Za-z0-9+\/=]{16,}/', '/\[[A-Za-z0-9_\-]{24,}\]/'], ['base64:<secret>', '[<secret>]'], $text);
    }

    /** The leading code of a kit warning line ("W_SOMETHING  text"), or null. */
    public static function codeOf(string $line): ?string
    {
        return preg_match('/^([WE]_[A-Z0-9_]+)\s/', $line, $m) === 1 ? $m[1] : null;
    }

    private function emit(string $type, ?string $step, string $message, array $extra, ?string $label = null): void
    {
        $this->lastWrite = microtime(true);
        if ($this->events === null) {
            return;
        }
        $now = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', microtime(true))) ?: new \DateTimeImmutable();
        $line = [
            'v' => self::VERSION,
            'run' => $this->run,
            'seq' => ++$this->seq,
            'ts' => $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            'type' => $type,
            'step' => $step,
            'label' => $label ?? ($step === null ? null : ($this->labels[$step] ?? null)),
            'index' => $step === null ? null : ($this->index[$step] ?? null),
            'total' => $this->total,
            'message' => $message,
            'code' => null,
            ...$extra,
        ];
        fwrite($this->events, json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n");
        fflush($this->events);
    }

}
