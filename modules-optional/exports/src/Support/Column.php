<?php

declare(strict_types=1);

namespace Modules\Exports\Support;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;

/**
 * One column: a heading, a type and how to read the value from a row. The type decides the cell, so a list never
 * deals with file formats.
 *
 *   text      always a text cell: a phone keeps its `+` and leading zero, `=...` never becomes a formula
 *   number    a number cell
 *   money     a decimal string such as "120.50" (from Money::toMajorString()), written as a number cell
 *   dateTime  a date and time, shown in the exports timezone; a string without an offset is read as UTC
 */
final class Column
{
    public const TEXT = 'text';

    public const NUMBER = 'number';

    public const MONEY = 'money';

    public const DATE_TIME = 'datetime';

    private function __construct(
        public readonly string $heading,
        public readonly string $type,
        private readonly Closure $value,
        public readonly int $decimals = 2,
    ) {}

    public static function text(string $heading, Closure $value): self
    {
        return new self($heading, self::TEXT, $value);
    }

    public static function number(string $heading, Closure $value): self
    {
        return new self($heading, self::NUMBER, $value);
    }

    public static function money(string $heading, Closure $value, int $decimals = 2): self
    {
        return new self($heading, self::MONEY, $value, $decimals);
    }

    public static function dateTime(string $heading, Closure $value): self
    {
        return new self($heading, self::DATE_TIME, $value);
    }

    /** The value of this column for a row: null, a string, a number or a date in the exports timezone. */
    public function value(mixed $row): string|int|float|DateTimeInterface|null
    {
        $value = ($this->value)($row);

        if ($value === null || $value === '') {
            return null;
        }

        return match ($this->type) {
            self::NUMBER => is_numeric($value) ? $value + 0 : (string) $value,
            // A float only at the cell boundary: the source stays an integer of minor units.
            self::MONEY     => (float) $value,
            self::DATE_TIME => CarbonImmutable::parse($value, 'UTC')->setTimezone((string) config('exports.timezone', 'Asia/Riyadh')),
            default         => (string) $value,
        };
    }
}
