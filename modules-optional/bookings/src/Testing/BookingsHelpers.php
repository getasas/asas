<?php

declare(strict_types=1);

namespace Modules\Bookings\Testing;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Models\BookingHour;
use Modules\Providers\Models\Provider;
use Modules\Providers\Testing\ProvidersHelpers;

/**
 * For bookings tests in a TestCase with RefreshDatabase. Call bootBookings() in setUp(). The clock is frozen on
 * Monday 2026-12-14 06:00 UTC (09:00 in Riyadh), so "tomorrow" is Tuesday 2026-12-15.
 */
trait BookingsHelpers
{
    use ProvidersHelpers;

    protected function bootBookings(): void
    {
        CarbonImmutable::setTestNow('2026-12-14 06:00:00');
        Carbon::setTestNow('2026-12-14 06:00:00');
        $this->bootProviders();
        config([
            'bookings.payment'    => 'at-venue', 'bookings.accept' => 'manual', 'bookings.slot_step' => 30, 'bookings.buffer_minutes' => 0,
            'bookings.lead_hours' => 1, 'bookings.cancel_free_hours' => 24, 'bookings.timezone' => 'Asia/Riyadh', 'project.vat_rate' => '15',
        ]);
    }

    protected function tearDownBookings(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
    }

    /** An active provider that works every day 09:00 to 17:00 with one 60-minute service of 100.00 SAR before VAT. @return array{0: Provider, 1: User, 2: BookableService} */
    protected function bookableProvider(array $others = [], int $price = 10000, int $minutes = 60): array
    {
        $owner    = $this->client();
        $provider = $this->activeProvider($owner, $others);

        foreach (range(0, 6) as $weekday) {
            BookingHour::query()->forceCreate(['provider_id' => $provider->id, 'weekday' => $weekday, 'opens' => '09:00', 'closes' => '17:00']);
        }

        return [$provider, $owner, $this->service($provider, $price, $minutes)];
    }

    protected function service(Provider $provider, int $price = 10000, int $minutes = 60, string $name = 'قص شعر'): BookableService
    {
        $service = new BookableService;
        $service->forceFill(['provider_id' => $provider->id, 'name_ar' => $name, 'name_en' => 'Haircut', 'duration_minutes' => $minutes, 'price_minor' => $price, 'is_active' => true])->save();

        return $service;
    }

    /** ISO time in Riyadh on the given date, e.g. at('2026-12-15', '10:00'). */
    protected function at(string $date, string $time): string
    {
        return "{$date}T{$time}:00+03:00";
    }

    /** POST /client/bookings as the customer. */
    protected function book(User $customer, Provider $provider, array $serviceIds, string $startsAt, array $extra = [])
    {
        return $this->api('POST', '/client/bookings', $customer, ['provider_id' => $provider->id, 'service_ids' => $serviceIds, 'starts_at' => $startsAt] + $extra);
    }
}
