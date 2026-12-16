<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingDayOff;
use Modules\Bookings\Models\BookingHour;
use Modules\Bookings\Services\Availability;
use Modules\Bookings\Services\BookingFlow;
use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;
use RuntimeException;

/**
 * demo-data + bookings: three services, weekly hours (Friday afternoon only) and a day off for each demo provider,
 * then bookings through BookingFlow in every state a customer or provider sees: completed and no-show in the past
 * (made at that past time, so their dates and timestamps are real), accepted, requested, cancelled and rejected ahead.
 *
 * Unpaid: Demo makes bookings in at-venue mode when bookings.payment is online, so no payment, ledger, commission or
 * invoice row exists. With bookings.accept=auto a new booking is accepted at once, so there is no requested one, and the
 * one meant to be rejected is cancelled by the provider instead.
 */
final class BookingsDemo implements DemoLink
{
    /** provider key => category key, services [ar, en, minutes, price before VAT in minor units] */
    private const SERVICES = [
        'riyadh-barber' => ['grooming', [
            ['قص الشعر', 'Haircut', 30, 6000],
            ['تهذيب اللحية وتحديدها', 'Beard trim and shaping', 30, 4000],
            ['قص الشعر مع تنظيف البشرة', 'Haircut and facial', 60, 15000],
        ]],
        'jeddah-carwash' => ['car-care', [
            ['غسيل خارجي', 'Exterior wash', 30, 5000],
            ['غسيل كامل داخلي وخارجي', 'Full wash inside and out', 60, 12000],
            ['تلميع وتشميع', 'Polish and wax', 120, 35000],
        ]],
        'dammam-dental' => ['dental', [
            ['فحص الأسنان', 'Dental check-up', 30, 15000],
            ['تنظيف الأسنان', 'Teeth cleaning', 60, 30000],
            ['تبييض الأسنان', 'Teeth whitening', 90, 120000],
        ]],
    ];

    /** label => [customer, provider, service index, days from today, what happens] */
    private const BOOKINGS = [
        'completed-1' => ['customer1', 'riyadh-barber', 0, -2, 'complete'],
        'completed-2' => ['customer2', 'jeddah-carwash', 1, -3, 'complete'],
        'completed-3' => ['customer3', 'dammam-dental', 0, -5, 'complete'],
        'completed-4' => ['customer1', 'dammam-dental', 1, -6, 'complete'],
        'no-show-1'   => ['customer2', 'riyadh-barber', 0, -4, 'no-show'],
        'accepted-1'  => ['customer1', 'riyadh-barber', 2, 1, 'accept'],
        'accepted-2'  => ['customer3', 'jeddah-carwash', 0, 3, 'accept'],
        'requested-1' => ['customer2', 'dammam-dental', 2, 2, 'request'],
        'requested-2' => ['customer3', 'riyadh-barber', 1, 4, 'request'],
        'cancelled-1' => ['customer1', 'jeddah-carwash', 1, 5, 'cancel'],
        'rejected-1'  => ['customer2', 'riyadh-barber', 0, 6, 'reject'],
    ];

    public function __construct(private readonly BookingFlow $flow, private readonly Availability $availability) {}

    public function name(): string
    {
        return 'bookings';
    }

    public function run(DemoContext $demo): void
    {
        foreach (self::SERVICES as $key => [$category, $services]) {
            $provider = $demo->providers[$key] ?? null;

            if ($provider === null) {
                continue;
            }

            foreach ($services as $i => [$ar, $en, $minutes, $price]) {
                $service = new BookableService;
                $service->forceFill([
                    'provider_id' => $provider->getKey(), 'category_id' => $demo->categories[$category] ?? null,
                    'name_ar'     => $ar, 'name_en' => $en, 'duration_minutes' => $minutes, 'price_minor' => $price,
                    'is_active'   => true, 'sort_order' => $i + 1,
                ])->save();
                $demo->mark($service);
                $demo->services[$key][] = $service;
            }

            foreach (range(0, 6) as $weekday) {
                // Friday (5) opens in the afternoon only; every other day 09:00 to 21:00 (Riyadh time).
                [$opens, $closes] = $weekday === 5 ? ['16:00', '22:00'] : ['09:00', '21:00'];
                $demo->mark(BookingHour::query()->forceCreate(['provider_id' => $provider->getKey(), 'weekday' => $weekday, 'opens' => $opens, 'closes' => $closes]));
            }

            $demo->mark(BookingDayOff::query()->forceCreate([
                'provider_id' => $provider->getKey(), 'date' => $this->day(20)->toDateString(), 'reason' => 'إجازة / Day off',
            ]));
        }

        $made = [];

        foreach (self::BOOKINGS as $label => [$customer, $provider, $serviceIndex, $days, $action]) {
            if (! isset($demo->users[$customer], $demo->providers[$provider], $demo->services[$provider][$serviceIndex])) {
                continue;
            }

            $booking = $this->book($demo, $customer, $provider, $serviceIndex, $days, $action, $made);
            $demo->mark($booking);
            $demo->bookings[$label] = $booking;
            $made[]                 = $booking->status->value;
        }

        $counts = array_count_values($made);
        ksort($counts);
        $demo->note(count($made).' bookings, unpaid (at the venue): '.implode(', ', array_map(fn ($s, $n) => "{$n} {$s}", array_keys($counts), $counts))
            .'. Each provider has 3 services, hours every day (Friday 16:00 to 22:00) and a day off in 20 days.');
    }

    /** @param  list<string>  $made */
    private function book(DemoContext $demo, string $customer, string $providerKey, int $serviceIndex, int $days, string $action, array $made): Booking
    {
        $provider = $demo->providers[$providerKey];
        $service  = $demo->services[$providerKey][$serviceIndex];
        $date     = $this->day($days);
        $clock    = CarbonImmutable::getTestNow();

        // A past booking is made the day before it, at that time, so the flow's own rules (lead time, start, complete) hold.
        if ($days < 0) {
            $this->travel($date->subDay()->setTime(12, 0));
        }

        try {
            $starts = $this->availability->starts((int) $provider->getKey(), $date->toDateString(), (int) $service->duration_minutes);

            if ($starts === []) {
                throw new RuntimeException("No free time for the demo booking at {$providerKey} on {$date->toDateString()}.");
            }

            // Mornings, spread a little so the same provider's bookings do not sit on top of each other.
            $start   = $starts[min(count($starts) - 1, 2 + 2 * (count($made) % 4))];
            $booking = $this->flow->create($demo->users[$customer], $provider, [(int) $service->getKey()], $start, null);

            if ($action === 'request') {
                return $booking->refresh();
            }

            if ($action === 'cancel') {
                return $this->flow->cancel($booking, Booking::CANCELLED_BY_CUSTOMER, 'تغيرت خططي / My plans changed');
            }

            if ($action === 'reject') {
                return $booking->status === BookingStatus::Requested
                    ? $this->flow->reject($booking, 'لا يوجد حلاق متاح في هذا الوقت / No barber free at that time')
                    : $this->flow->cancel($booking, Booking::CANCELLED_BY_PROVIDER, 'لا يوجد حلاق متاح في هذا الوقت / No barber free at that time');
            }

            if ($booking->status === BookingStatus::Requested) {
                $booking = $this->flow->accept($booking);
            }

            if ($action === 'accept') {
                return $booking;
            }

            if ($action === 'no-show') {
                $this->travel(CarbonImmutable::instance($booking->starts_at)->addMinutes(30));

                return $this->flow->noShow($booking);
            }

            $this->travel(CarbonImmutable::instance($booking->starts_at)->addMinute());
            $booking = $this->flow->start($booking);
            $this->travel(CarbonImmutable::instance($booking->ends_at)->addMinutes(5));

            return $this->flow->complete($booking);
        } finally {
            $this->travel($clock === null ? null : CarbonImmutable::instance($clock));
        }
    }

    /** Today (Riyadh) plus $days, at midnight in the bookings timezone. */
    private function day(int $days): CarbonImmutable
    {
        return CarbonImmutable::now(Availability::timezone())->startOfDay()->addDays($days);
    }

    private function travel(?CarbonImmutable $at): void
    {
        Date::setTestNow($at);
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);
    }
}
