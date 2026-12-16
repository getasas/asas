<?php

declare(strict_types=1);

namespace Modules\DashboardStats;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * A reporting period: whole days in the project timezone, as the half-open interval [from 00:00, to + 1 day 00:00),
 * converted to UTC for queries. Day and month buckets are built in PHP in the same timezone (sqlite and MySQL
 * differ on date functions), so a series is zero-filled and its keys match the period.
 */
final class Period
{
    public const DAY = 'day';

    public const MONTH = 'month';

    public function __construct(
        public readonly CarbonImmutable $from,   // first day, 00:00 in the timezone
        public readonly CarbonImmutable $to,     // last day, 00:00 in the timezone (inclusive day)
        public readonly string $group,
        public readonly string $timezone,
    ) {
        if (! in_array($group, [self::DAY, self::MONTH], true)) {
            throw new InvalidArgumentException("Unknown group [{$group}].");
        }

        if ($from->greaterThan($to)) {
            throw new InvalidArgumentException('The period starts after it ends.');
        }
    }

    public static function make(string $from, string $to, string $group, ?string $timezone = null): self
    {
        $timezone ??= (string) config('dashboard-stats.timezone', 'UTC');

        return new self(CarbonImmutable::parse($from, $timezone)->startOfDay(), CarbonImmutable::parse($to, $timezone)->startOfDay(), $group, $timezone);
    }

    public function fromUtc(): CarbonImmutable
    {
        return $this->from->utc();
    }

    /** Exclusive end: midnight after the last day. */
    public function toUtc(): CarbonImmutable
    {
        return $this->to->addDay()->startOfDay()->utc();
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /** The bucket a UTC time falls in: `Y-m-d` or `Y-m`, in the project timezone. */
    public function key(CarbonInterface|string $at): string
    {
        $time = $at instanceof CarbonInterface ? CarbonImmutable::instance($at) : CarbonImmutable::parse($at, 'UTC');

        return $time->setTimezone($this->timezone)->format($this->group === self::MONTH ? 'Y-m' : 'Y-m-d');
    }

    /** @return list<string> every bucket key from the first to the last, in order */
    public function keys(): array
    {
        $keys = [];

        if ($this->group === self::MONTH) {
            for ($cursor = $this->from->startOfMonth(); $cursor->lessThanOrEqualTo($this->to); $cursor = $cursor->addMonthNoOverflow()) {
                $keys[] = $cursor->format('Y-m');
            }

            return $keys;
        }

        for ($cursor = $this->from; $cursor->lessThanOrEqualTo($this->to); $cursor = $cursor->addDay()) {
            $keys[] = $cursor->format('Y-m-d');
        }

        return $keys;
    }

    /**
     * Rows of [UTC time, amount] summed per bucket, zero-filled.
     *
     * @param  iterable<array{0: CarbonInterface|string, 1: int}>  $rows
     * @return list<array{at: string, value: int}>
     */
    public function series(iterable $rows): array
    {
        $sums = array_fill_keys($this->keys(), 0);

        foreach ($rows as [$at, $amount]) {
            $key = $this->key($at);

            if (array_key_exists($key, $sums)) {
                $sums[$key] += (int) $amount;
            }
        }

        $out = [];

        foreach ($sums as $key => $value) {
            $out[] = ['at' => (string) $key, 'value' => $value];
        }

        return $out;
    }

    /** Local midnight today in the project timezone. */
    public static function today(?string $timezone = null): CarbonImmutable
    {
        return CarbonImmutable::now($timezone ?? (string) config('dashboard-stats.timezone', 'UTC'))->startOfDay();
    }
}
