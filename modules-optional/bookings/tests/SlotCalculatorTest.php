<?php

declare(strict_types=1);

namespace Modules\Bookings\Tests;

use Carbon\CarbonImmutable;
use Modules\Bookings\Services\SlotCalculator;
use Tests\TestCase;

/** The slot arithmetic alone: no database. The clock is Monday 2026-12-14 09:00 in Riyadh (06:00 UTC). */
final class SlotCalculatorTest extends TestCase
{
    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        config(['bookings.timezone' => 'Asia/Riyadh', 'bookings.slot_step' => 30, 'bookings.buffer_minutes' => 0, 'bookings.lead_hours' => 1, 'bookings.max_days_ahead' => 60]);
        $this->now = CarbonImmutable::parse('2026-12-14 06:00:00', 'UTC');
    }

    /** @return list<string> local HH:MM of the offered starts */
    private function local(array $starts): array
    {
        return array_map(fn (CarbonImmutable $t) => $t->setTimezone('Asia/Riyadh')->format('H:i'), $starts);
    }

    private function utc(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'Asia/Riyadh')->utc();
    }

    public function test_a_day_gives_a_start_every_step_and_the_service_must_fit_before_closing(): void
    {
        $starts = $this->local((new SlotCalculator)->starts('2026-12-15', [['opens' => '09:00', 'closes' => '11:00']], 60, [], 1, $this->now));

        $this->assertSame(['09:00', '09:30', '10:00'], $starts); // 10:30 + 60 would end after 11:00
    }

    public function test_a_break_is_two_intervals(): void
    {
        $starts = $this->local((new SlotCalculator)->starts('2026-12-15', [['opens' => '09:00', 'closes' => '10:00'], ['opens' => '11:00', 'closes' => '12:00']], 30, [], 1, $this->now));

        $this->assertSame(['09:00', '09:30', '11:00', '11:30'], $starts);
    }

    public function test_back_to_back_bookings_do_not_block_each_other_with_no_buffer(): void
    {
        $busy   = [[$this->utc('2026-12-15 10:00'), $this->utc('2026-12-15 11:00')]];
        $starts = $this->local((new SlotCalculator)->starts('2026-12-15', [['opens' => '09:00', 'closes' => '12:00']], 60, $busy, 1, $this->now));

        $this->assertSame(['09:00', '11:00'], $starts); // 09:00-10:00 ends where 10:00 begins; 11:00 starts where it ends
    }

    public function test_the_buffer_keeps_time_free_after_a_booking(): void
    {
        config(['bookings.buffer_minutes' => 30]);
        $busy   = [[$this->utc('2026-12-15 10:00'), $this->utc('2026-12-15 11:30')]]; // booked 10:00-11:00 plus 30 buffer
        $starts = $this->local((new SlotCalculator)->starts('2026-12-15', [['opens' => '09:00', 'closes' => '13:00']], 60, $busy, 1, $this->now));

        // 09:00 would run to 10:00 plus its own 30 minute buffer into the booking; 11:30 is the first clean start
        $this->assertSame(['11:30', '12:00'], $starts);
    }

    public function test_capacity_two_takes_a_second_booking_but_not_a_third(): void
    {
        $one = [[$this->utc('2026-12-15 10:00'), $this->utc('2026-12-15 11:00')]];
        $two = [...$one, [$this->utc('2026-12-15 10:00'), $this->utc('2026-12-15 11:00')]];
        $in  = [['opens' => '10:00', 'closes' => '11:00']];

        $this->assertSame(['10:00'], $this->local((new SlotCalculator)->starts('2026-12-15', $in, 60, $one, 2, $this->now)));
        $this->assertSame([], $this->local((new SlotCalculator)->starts('2026-12-15', $in, 60, $two, 2, $this->now)));
    }

    public function test_capacity_counts_bookings_at_the_same_moment_not_overlapping_the_window(): void
    {
        // two bookings one after the other inside a long window never run together, so capacity 1... is full only at their times
        $busy = [[$this->utc('2026-12-15 10:00'), $this->utc('2026-12-15 11:00')], [$this->utc('2026-12-15 11:00'), $this->utc('2026-12-15 12:00')]];

        $this->assertSame(2, (new SlotCalculator)->concurrent([...$busy, [$this->utc('2026-12-15 10:30'), $this->utc('2026-12-15 11:30')]], $this->utc('2026-12-15 10:00'), $this->utc('2026-12-15 12:00')));
        $this->assertSame(1, (new SlotCalculator)->concurrent($busy, $this->utc('2026-12-15 10:00'), $this->utc('2026-12-15 12:00')));
    }

    public function test_lead_time_hides_starts_that_are_too_soon_and_max_days_ahead_hides_far_days(): void
    {
        $today = $this->local((new SlotCalculator)->starts('2026-12-14', [['opens' => '09:00', 'closes' => '12:00']], 30, [], 1, $this->now));
        $this->assertSame(['10:00', '10:30', '11:00', '11:30'], $today); // now is 09:00, lead 1 hour

        config(['bookings.max_days_ahead' => 2]);
        $this->assertSame([], (new SlotCalculator)->starts('2026-12-17', [['opens' => '09:00', 'closes' => '12:00']], 30, [], 1, $this->now));
        $this->assertNotSame([], (new SlotCalculator)->starts('2026-12-16', [['opens' => '09:00', 'closes' => '12:00']], 30, [], 1, $this->now));
    }

    public function test_an_interval_past_midnight_belongs_to_the_day_it_opens(): void
    {
        $starts = (new SlotCalculator)->starts('2026-12-15', [['opens' => '23:00', 'closes' => '01:00']], 60, [], 1, $this->now);

        $this->assertSame(['23:00', '23:30', '00:00'], $this->local($starts));
        $this->assertSame('2026-12-16', end($starts)->setTimezone('Asia/Riyadh')->toDateString());
    }

    public function test_the_step_option_changes_the_grid(): void
    {
        config(['bookings.slot_step' => 60]);

        $this->assertSame(['09:00', '10:00'], $this->local((new SlotCalculator)->starts('2026-12-15', [['opens' => '09:00', 'closes' => '11:00']], 60, [], 1, $this->now)));
    }
}
