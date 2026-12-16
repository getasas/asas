<?php

declare(strict_types=1);

namespace Modules\Bookings\Http\Controllers\Provider;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Bookings\Models\BookingDayOff;
use Modules\Bookings\Models\BookingHour;
use Modules\Bookings\Models\BookingProviderSetting;
use Modules\Bookings\Services\Availability;
use Modules\Bookings\Support\FieldNames;
use Modules\Providers\Models\Provider;

/**
 * The provider's working hours (`bookings.manage`: owner and manager). Hours are wall clock in the bookings timezone
 * per weekday (0 = Sunday ... 6 = Saturday); two intervals on one day leave a break between them.
 */
class ScheduleController
{
    public function __construct(private readonly Availability $availability) {}

    public function show(Provider $provider): JsonResponse
    {
        return json($this->payload($provider));
    }

    /**
     * Replaces the whole schedule. Body: hours: [{weekday, opens "09:00", closes "17:00"}], days_off: [{date, reason?}], capacity?
     * Changing it never moves a booking that already exists.
     */
    public function update(Request $request, Provider $provider): JsonResponse
    {
        $data = $request->validate([
            'hours'             => ['required', 'array', 'max:50'],
            'hours.*.weekday'   => ['required', 'integer', 'between:0,6'],
            'hours.*.opens'     => ['required', 'date_format:H:i'],
            'hours.*.closes'    => ['required', 'date_format:H:i'],
            'days_off'          => ['sometimes', 'array', 'max:400'],
            'days_off.*.date'   => ['required', 'date_format:Y-m-d'],
            'days_off.*.reason' => ['sometimes', 'nullable', 'string', 'max:255'],
            'capacity'          => ['sometimes', 'integer', 'between:1,100'],
        ], [], FieldNames::all());

        $this->assertNoOverlap($data['hours']);

        DB::transaction(function () use ($provider, $data): void {
            BookingHour::query()->where('provider_id', $provider->getKey())->delete();
            BookingDayOff::query()->where('provider_id', $provider->getKey())->delete();

            foreach ($data['hours'] as $h) {
                BookingHour::query()->forceCreate(['provider_id' => $provider->getKey(), 'weekday' => $h['weekday'], 'opens' => $h['opens'], 'closes' => $h['closes']]);
            }

            foreach (collect($data['days_off'] ?? [])->unique('date') as $d) {
                BookingDayOff::query()->forceCreate(['provider_id' => $provider->getKey(), 'date' => $d['date'], 'reason' => $d['reason'] ?? null]);
            }

            if (isset($data['capacity'])) {
                BookingProviderSetting::query()->updateOrCreate(['provider_id' => $provider->getKey()], ['capacity' => $data['capacity']]);
            }
        });

        return json($this->payload($provider), __('Schedule saved.'));
    }

    /** @param  list<array{weekday: int|string, opens: string, closes: string}>  $hours */
    private function assertNoOverlap(array $hours): void
    {
        $byDay = [];

        foreach ($hours as $i => $h) {
            if ($h['closes'] <= $h['opens']) {
                abort(422, __('Closing time must be after opening time.'));
            }

            $byDay[(int) $h['weekday']][] = [$h['opens'], $h['closes']];
        }

        foreach ($byDay as $intervals) {
            usort($intervals, fn (array $a, array $b) => strcmp($a[0], $b[0]));

            for ($i = 1; $i < count($intervals); $i++) {
                if ($intervals[$i][0] < $intervals[$i - 1][1]) {
                    abort(422, __('Working intervals of one day must not overlap.'));
                }
            }
        }
    }

    /** @return array<string, mixed> */
    private function payload(Provider $provider): array
    {
        return [
            'timezone' => Availability::timezone(),
            'capacity' => $this->availability->capacity((int) $provider->getKey()),
            'hours'    => BookingHour::query()->where('provider_id', $provider->getKey())->orderBy('weekday')->orderBy('opens')->get()
                ->map(fn (BookingHour $h) => ['weekday' => (int) $h->weekday, 'opens' => substr((string) $h->opens, 0, 5), 'closes' => substr((string) $h->closes, 0, 5)])->all(),
            'days_off' => BookingDayOff::query()->where('provider_id', $provider->getKey())->orderBy('date')->get()
                ->map(fn (BookingDayOff $d) => ['date' => $d->date->toDateString(), 'reason' => $d->reason])->all(),
        ];
    }
}
