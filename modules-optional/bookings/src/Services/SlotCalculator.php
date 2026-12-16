<?php

declare(strict_types=1);

namespace Modules\Bookings\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Pure slot arithmetic, no database: which start times of one day can take a booking of a given length.
 *
 *  - a start is offered every `slot_step` minutes from the opening time of each interval;
 *  - the service time must fit inside one interval (the buffer after it may run past the closing time);
 *  - the slot is taken until `start + duration + buffer`; a start is free while the most bookings that overlap its
 *    window at the same moment is below the capacity (so back-to-back bookings never block each other);
 *  - earliest start is now + `lead_hours`, latest day is today + `max_days_ahead`. A restore (a late payment) passes
 *    `$window = false`: both were met when the booking was made, only "not in the past" is checked.
 *
 * Wall clock is the bookings timezone; the result is UTC. An interval whose closing time is not after its opening
 * time runs past midnight (18:00 to 02:00).
 */
final class SlotCalculator
{
    /**
     * @param  list<array{opens: string, closes: string}>  $intervals  'H:i' (or 'H:i:s') wall-clock times of that weekday
     * @param  list<array{0: CarbonInterface, 1: CarbonInterface}>  $busy  [starts_at, blocks_until] of the live bookings
     * @return list<CarbonImmutable> UTC start times, ascending
     */
    public function starts(string $date, array $intervals, int $durationMinutes, array $busy, int $capacity, CarbonInterface $now, bool $window = true): array
    {
        $tz       = (string) config('bookings.timezone', 'Asia/Riyadh');
        $step     = max(5, (int) config('bookings.slot_step', 30));
        $buffer   = max(0, (int) config('bookings.buffer_minutes', 0));
        $earliest = CarbonImmutable::instance($now)->addHours($window ? max(0, (int) config('bookings.lead_hours', 1)) : 0);
        $latest   = CarbonImmutable::instance($now)->setTimezone($tz)->addDays($window ? (int) config('bookings.max_days_ahead', 60) : 36500)->endOfDay();
        $day      = CarbonImmutable::parse($date, $tz)->startOfDay();

        if ($durationMinutes < 1 || $capacity < 1 || $day->gt($latest)) {
            return [];
        }

        $starts = [];

        foreach ($intervals as $interval) {
            $opens  = $day->setTimeFromTimeString(substr($interval['opens'], 0, 5));
            $closes = $day->setTimeFromTimeString(substr($interval['closes'], 0, 5));

            if ($closes->lte($opens)) {
                $closes = $closes->addDay();
            }

            for ($start = $opens; $start->addMinutes($durationMinutes)->lte($closes); $start = $start->addMinutes($step)) {
                $utc = $start->utc();

                if ($utc->lt($earliest) || $utc->gt($latest)) {
                    continue;
                }

                if ($this->concurrent($busy, $utc, $utc->addMinutes($durationMinutes + $buffer)) < $capacity) {
                    $starts[$utc->getTimestamp()] = $utc;
                }
            }
        }

        ksort($starts);

        return array_values($starts);
    }

    /**
     * The most bookings that run at the same moment inside [from, to).
     *
     * @param  list<array{0: CarbonInterface, 1: CarbonInterface}>  $busy
     */
    public function concurrent(array $busy, CarbonInterface $from, CarbonInterface $to): int
    {
        $events = [];

        foreach ($busy as [$start, $end]) {
            if ($start->lt($to) && $end->gt($from)) {
                $events[] = [max($start->getTimestamp(), $from->getTimestamp()), 1];
                $events[] = [min($end->getTimestamp(), $to->getTimestamp()), -1];
            }
        }

        // At the same second an ending frees its place before a starting takes one.
        usort($events, fn (array $a, array $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $now = $max = 0;

        foreach ($events as [, $delta]) {
            $now += $delta;
            $max = max($max, $now);
        }

        return $max;
    }
}
