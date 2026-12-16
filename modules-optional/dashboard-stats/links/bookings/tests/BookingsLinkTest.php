<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\DashboardStats\Testing\StatsHelpers;
use Modules\Providers\Models\Provider;
use Tests\TestCase;

/** Bookings numbers for the platform and, filtered to one provider, for the provider. Counts only: staff may read them. */
final class BookingsLinkTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase, StatsHelpers {
        StatsHelpers::bootStats as private bootStatsOnly;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBookings();      // freezes the clock on 2026-12-14 06:00 UTC, the same as the stats helper
        $this->bootStatsOnly();
    }

    protected function tearDown(): void
    {
        $this->tearDownStats();
        $this->tearDownBookings();
        parent::tearDown();
    }

    private function booking(Provider $provider, BookingStatus $status, string $startsAtUtc, string $createdAtUtc = '2026-12-13 10:00:00'): void
    {
        $customer = $this->client();
        $booking  = new Booking;
        $booking->forceFill([
            'provider_id'    => $provider->id, 'customer_id' => $customer->id, 'status' => $status->value, 'payment_mode' => 'at-venue', 'starts_at' => $startsAtUtc,
            'ends_at'        => gmdate('Y-m-d H:i:s', strtotime($startsAtUtc.' UTC') + 3600), 'blocks_until' => gmdate('Y-m-d H:i:s', strtotime($startsAtUtc.' UTC') + 3600), 'duration_minutes' => 60,
            'subtotal_minor' => 10000, 'vat_minor' => 1500, 'total_minor' => 11500, 'currency' => 'SAR',
        ]);
        $booking->save();
        Booking::query()->whereKey($booking->getKey())->toBase()->update(['created_at' => $createdAtUtc]);
    }

    /** @return array<string, array<string, mixed>> */
    private function admin(string $query): array
    {
        return collect($this->statsApi('GET', "/admin/stats?{$query}", $this->statsSuperAdmin())->assertOk()->json('data.metrics'))->keyBy('key')->all();
    }

    public function test_the_admin_numbers_cover_every_provider(): void
    {
        $a = $this->activeProvider();
        $b = $this->activeProvider();

        $this->booking($a, BookingStatus::Accepted, '2026-12-14 08:00:00');                  // today, 11:00 in Riyadh
        $this->booking($a, BookingStatus::Requested, '2026-12-16 08:00:00');                 // upcoming
        $this->booking($b, BookingStatus::Cancelled, '2026-12-14 09:00:00');                 // today but dead
        $this->booking($b, BookingStatus::Completed, '2026-12-01 08:00:00', '2026-12-01 07:00:00'); // made before the period

        $m = $this->admin('from=2026-12-10&to=2026-12-14&series=1');

        $this->assertSame(3, $m['bookings.admin.created']['value']);
        $this->assertSame(1, $m['bookings.admin.today']['value']);
        $this->assertSame(2, $m['bookings.admin.upcoming']['value']);   // requested and accepted, from now on
        $this->assertSame(1, $m['bookings.admin.by_status']['value']['accepted']);
        $this->assertSame(1, $m['bookings.admin.by_status']['value']['cancelled']);
        $this->assertSame(0, $m['bookings.admin.by_status']['value']['completed']); // the completed one was made before the period
        $this->assertSame(array_sum(array_column($m['bookings.admin.created']['series'], 'value')), 3);
        $this->assertArrayNotHasKey('series', $m['bookings.admin.by_status']);
    }

    public function test_today_is_the_local_day_not_the_utc_day(): void
    {
        $a = $this->activeProvider();

        $this->booking($a, BookingStatus::Accepted, '2026-12-14 20:59:00'); // 23:59 on the 14th in Riyadh: today
        $this->booking($a, BookingStatus::Accepted, '2026-12-14 21:00:00'); // 00:00 on the 15th: tomorrow
        $this->booking($a, BookingStatus::Accepted, '2026-12-13 20:59:00'); // the 13th

        $this->assertSame(1, $this->admin('from=2026-12-14&to=2026-12-14')['bookings.admin.today']['value']);
    }

    public function test_the_provider_sees_only_its_own_bookings_and_staff_may_read_them(): void
    {
        $staff = $this->client();
        $mine  = $this->activeProvider(null, ['staff' => $staff]);
        $other = $this->activeProvider();

        $this->booking($mine, BookingStatus::Accepted, '2026-12-14 08:00:00');
        $this->booking($other, BookingStatus::Accepted, '2026-12-14 08:00:00');
        $this->booking($other, BookingStatus::Requested, '2026-12-16 08:00:00');

        $m = collect($this->statsApi('GET', "/provider/{$mine->id}/stats?from=2026-12-10&to=2026-12-14", $staff)->assertOk()->json('data.metrics'))->keyBy('key');

        $this->assertSame(1, $m['bookings.provider.created']['value']);
        $this->assertSame(1, $m['bookings.provider.today']['value']);
        $this->assertSame(1, $m['bookings.provider.upcoming']['value']);   // the accepted one later today; the other provider's are not counted
        $this->assertArrayNotHasKey('bookings.admin.created', $m->all());
    }
}
