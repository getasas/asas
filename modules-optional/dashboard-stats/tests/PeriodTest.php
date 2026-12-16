<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Tests;

use InvalidArgumentException;
use Modules\DashboardStats\Period;
use Tests\TestCase;

/** The period maths: half-open UTC interval from project-timezone days, buckets in PHP, zero-filled. */
final class PeriodTest extends TestCase
{
    public function test_the_interval_is_half_open_and_converted_to_utc(): void
    {
        $period = Period::make('2026-12-10', '2026-12-11', Period::DAY, 'Asia/Riyadh');

        $this->assertSame('2026-12-09 21:00:00', $period->fromUtc()->format('Y-m-d H:i:s')); // 00:00 Riyadh
        $this->assertSame('2026-12-11 21:00:00', $period->toUtc()->format('Y-m-d H:i:s'));   // exclusive: 00:00 on the 12th
        $this->assertSame(2, $period->days());
    }

    public function test_an_event_just_before_and_just_after_local_midnight_lands_in_two_days(): void
    {
        $period = Period::make('2026-12-10', '2026-12-11', Period::DAY, 'Asia/Riyadh');

        $this->assertSame('2026-12-10', $period->key('2026-12-10 20:59:59')); // 23:59:59 Riyadh
        $this->assertSame('2026-12-11', $period->key('2026-12-10 21:00:00')); // 00:00:00 Riyadh
    }

    public function test_a_series_is_zero_filled_and_ignores_rows_outside_it(): void
    {
        $period = Period::make('2026-12-10', '2026-12-13', Period::DAY, 'Asia/Riyadh');

        $series = $period->series([['2026-12-10 08:00:00', 2], ['2026-12-10 20:00:00', 3], ['2026-12-12 10:00:00', 7], ['2026-11-01 10:00:00', 99]]);

        $this->assertSame([
            ['at' => '2026-12-10', 'value' => 5], ['at' => '2026-12-11', 'value' => 0], ['at' => '2026-12-12', 'value' => 7], ['at' => '2026-12-13', 'value' => 0],
        ], $series);
    }

    public function test_months_group_in_the_project_timezone(): void
    {
        $period = Period::make('2026-11-20', '2027-01-05', Period::MONTH, 'Asia/Riyadh');

        $this->assertSame(['2026-11', '2026-12', '2027-01'], $period->keys());
        $this->assertSame('2026-12', $period->key('2026-11-30 21:00:00')); // 00:00 on 1 December in Riyadh
        $this->assertSame('2026-11', $period->key('2026-11-30 20:59:59'));
    }

    public function test_a_period_cannot_start_after_it_ends_or_use_an_unknown_group(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Period::make('2026-12-11', '2026-12-10', Period::DAY, 'Asia/Riyadh');
    }

    public function test_an_unknown_group_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Period::make('2026-12-10', '2026-12-11', 'week', 'Asia/Riyadh');
    }
}
