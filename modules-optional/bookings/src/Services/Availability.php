<?php

declare(strict_types=1);

namespace Modules\Bookings\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingDayOff;
use Modules\Bookings\Models\BookingHour;
use Modules\Bookings\Models\BookingProviderSetting;

/**
 * Slots of a provider on a date, computed from its hours, days off and live bookings. Nothing about a slot is stored.
 * Creating a booking asks `isFree` inside the transaction that holds the provider row lock; that is what keeps two
 * customers from taking the last place.
 */
class Availability
{
    public function __construct(private readonly SlotCalculator $calculator) {}

    public static function timezone(): string
    {
        return (string) config('bookings.timezone', 'Asia/Riyadh');
    }

    public function capacity(int $providerId): int
    {
        $own = BookingProviderSetting::query()->whereKey($providerId)->value('capacity');

        return max(1, (int) ($own ?? config('bookings.default_capacity', 1)));
    }

    /** @return list<CarbonImmutable> free UTC start times for a booking of this length on that local date */
    public function starts(int $providerId, string $date, int $durationMinutes, bool $window = true): array
    {
        $day = CarbonImmutable::parse($date, self::timezone())->startOfDay();

        if (BookingDayOff::query()->where('provider_id', $providerId)->whereDate('date', $day->toDateString())->exists()) {
            return [];
        }

        $intervals = BookingHour::query()->where('provider_id', $providerId)->where('weekday', $day->dayOfWeek)
            ->orderBy('opens')->get(['opens', 'closes'])->map(fn (BookingHour $h) => ['opens' => (string) $h->opens, 'closes' => (string) $h->closes])->all();

        if ($intervals === []) {
            return [];
        }

        $from = $day->utc()->subDay();
        $to   = $day->utc()->addDays(2);
        $busy = Booking::query()->where('provider_id', $providerId)->whereIn('status', BookingStatus::liveValues())
            ->where('starts_at', '<', $to)->where('blocks_until', '>', $from)
            ->get(['starts_at', 'blocks_until'])->map(fn (Booking $b) => [$b->starts_at, $b->blocks_until])->all();

        return $this->calculator->starts($day->toDateString(), $intervals, $durationMinutes, $busy, $this->capacity($providerId), now(), $window);
    }

    /** `$window = false` (a restore) skips lead_hours and max_days_ahead; the start must still be in the future. */
    public function isFree(int $providerId, CarbonInterface $startsAt, int $durationMinutes, bool $window = true): bool
    {
        $local = CarbonImmutable::instance($startsAt)->setTimezone(self::timezone());

        // The previous day too: an interval that runs past midnight (18:00 to 02:00) belongs to the day it opens.
        foreach ([$local->toDateString(), $local->subDay()->toDateString()] as $date) {
            foreach ($this->starts($providerId, $date, $durationMinutes, $window) as $start) {
                if ($start->getTimestamp() === $startsAt->getTimestamp()) {
                    return true;
                }
            }
        }

        return false;
    }
}
