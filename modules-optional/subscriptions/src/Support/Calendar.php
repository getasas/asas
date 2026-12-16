<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Support;

use Carbon\CarbonInterface;

/** Period arithmetic. Months and years never overflow (31 January plus a month is 28 February). */
final class Calendar
{
    public static function add(CarbonInterface $from, string $period, ?int $days = null): CarbonInterface
    {
        return match ($period) {
            'monthly' => $from->copy()->addMonthNoOverflow(),
            'yearly'  => $from->copy()->addYearNoOverflow(),
            default   => $from->copy()->addDays(max(1, (int) $days)),
        };
    }

    /** @return list<int> the numbers of a comma separated option, largest first, no zeros */
    public static function days(mixed $list): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', array_map('trim', explode(',', (string) $list))), fn (int $d) => $d > 0)));
        rsort($days);

        return $days;
    }
}
