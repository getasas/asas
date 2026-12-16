<?php

declare(strict_types=1);

namespace Kit\Support;

use Kit\Process\Runner;

/**
 * Today's date on this machine, as the PowerShell installer writes it (Get-Date): the creation date of {{DATE}}, kit.lock.json
 * createdAt and docs/current-status.md. PHP's own date() follows date.timezone (UTC when it is not set), so the OS is
 * asked once and the answer cached. A date given with --date wins.
 * When the OS gives no usable answer PHP's date is used and warning() says so (W_DATE).
 */
final class LocalDate
{
    public const FORMAT = 'YYYY-MM-DD';

    private ?string $today = null;

    private ?string $warning = null;

    /**
     * @param  string|null  $given  a date from --date (already checked with valid()), used as it is
     * @param  list<string>|null  $command  the command that prints today's date; null for the OS default (command())
     */
    public function __construct(
        private readonly ?string $given = null,
        private readonly Runner $runner = new Runner(),
        private readonly ?array $command = null,
    ) {
    }

    /** True for a real calendar date written as YYYY-MM-DD. */
    public static function valid(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * The date in the output of the OS command: its first non-empty line, when that line is a valid date.
     *
     * @param  list<string>  $lines
     */
    public static function parse(array $lines): ?string
    {
        foreach ($lines as $line) {
            $line = trim(str_replace("\xEF\xBB\xBF", '', $line));
            if ($line !== '') {
                return self::valid($line) ? $line : null;
            }
        }

        return null;
    }

    /**
     * The command that prints today's local date: Windows PowerShell's Get-Date (the oracle the PowerShell installer uses), `date +%F` elsewhere.
     *
     * @return list<string>
     */
    public function command(): array
    {
        if ($this->command !== null) {
            return $this->command;
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            return [$this->runner->find('powershell.exe') ?? 'powershell', '-NoProfile', '-NonInteractive', '-Command', 'Get-Date -Format yyyy-MM-dd'];
        }

        return [$this->runner->find('date') ?? 'date', '+%F'];
    }

    /** Today as YYYY-MM-DD: the --date value, else the OS answer (asked once), else PHP's date with a warning. */
    public function today(): string
    {
        if ($this->today !== null) {
            return $this->today;
        }
        if ($this->given !== null) {
            return $this->today = $this->given;
        }
        $answer = null;
        $why = 'it gave no date';
        try {
            [$code, $lines] = $this->runner->capture($this->command());
            $answer = $code === 0 ? self::parse($lines) : null;
            if ($code !== 0) {
                $why = "it exited with code $code";
            } elseif ($answer === null) {
                $why = 'its answer is not a '.self::FORMAT.' date';
            }
        } catch (\Throwable $e) {
            $why = $e->getMessage();
        }
        if ($answer !== null) {
            return $this->today = $answer;
        }
        $this->today = date('Y-m-d');
        $this->warning = 'The local date could not be read from the system ('.$why.'); used PHP\'s date '.$this->today.' (timezone '.date_default_timezone_get().'). Check the creation date in the project, or give --date.';

        return $this->today;
    }

    /** The fallback warning of today(), or null when the date came from --date or the OS. */
    public function warning(): ?string
    {
        return $this->warning;
    }
}
