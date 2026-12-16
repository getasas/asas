<?php

declare(strict_types=1);

namespace Modules\Commission\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Statement periods in the project's timezone (config commission.timezone): a calendar month, or Monday to Sunday.
 * A period is [start, end] in days, both inclusive; `cutoff()` is the instant the next period starts (exclusive end).
 */
final class Periods
{
    public static function timezone(): string
    {
        return (string) config('commission.timezone', 'Asia/Riyadh');
    }

    public static function weekly(): bool
    {
        return config('commission.period', 'monthly') === 'weekly';
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} first and last day of the period that holds the instant */
    public static function containing(CarbonInterface $at): array
    {
        $local = CarbonImmutable::instance($at)->setTimezone(self::timezone());

        return self::weekly()
            ? [$local->startOfWeek()->startOfDay(), $local->startOfWeek()->addDays(6)->startOfDay()]
            : [$local->startOfMonth(), $local->endOfMonth()->startOfDay()];
    }

    /** The period before the one that holds `$now`: the last one that is complete. */
    public static function lastCompleted(CarbonInterface $now): array
    {
        [$start] = self::containing($now);

        return self::containing($start->subDay());
    }

    /** The period right after the one that ends on `$end`. */
    public static function after(CarbonInterface $end): array
    {
        return self::containing(CarbonImmutable::instance($end)->setTimezone(self::timezone())->addDay()->startOfDay());
    }

    /**
     * The first instant after the period (the next period's first moment), in the app timezone, which is how the
     * database stores times, so it can go straight into a query.
     */
    public static function cutoff(CarbonInterface $end): CarbonImmutable
    {
        return CarbonImmutable::instance($end)->setTimezone(self::timezone())->startOfDay()->addDay()->setTimezone((string) config('app.timezone', 'UTC'));
    }
}
