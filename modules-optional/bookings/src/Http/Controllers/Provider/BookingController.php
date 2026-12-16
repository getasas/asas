<?php

declare(strict_types=1);

namespace Modules\Bookings\Http\Controllers\Provider;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\Availability;
use Modules\Bookings\Services\BookingFlow;
use Modules\Bookings\Support\FieldNames;
use Modules\Bookings\Support\Present;
use Modules\Providers\Models\Provider;

/**
 * The provider's bookings. Staff do this work (`work.bookings`; accepting is `work.new`, so block-on-debt applies).
 * A booking of another provider is a 404.
 */
class BookingController
{
    public function __construct(private readonly BookingFlow $flow) {}

    /** GET ?status=&date=YYYY-MM-DD (the start's local date)&scope=upcoming|past&per_page= */
    public function index(Request $request, Provider $provider): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:'.implode(',', array_column(BookingStatus::cases(), 'value'))], 'date' => ['sometimes', 'date_format:Y-m-d'], 'scope' => ['sometimes', 'in:upcoming,past'], 'per_page' => ['sometimes', 'integer', 'min:1']], [], FieldNames::all());

        $page = Booking::query()->with('customer', 'items')->where('provider_id', $provider->getKey())
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('date'), function ($q, $date) {
                $day = CarbonImmutable::parse($date, Availability::timezone())->startOfDay()->utc();

                return $q->where('starts_at', '>=', $day)->where('starts_at', '<', $day->addDay());
            })
            ->when($request->query('scope') === 'upcoming', fn ($q) => $q->where('ends_at', '>=', now())->orderBy('starts_at'))
            ->when($request->query('scope') === 'past', fn ($q) => $q->where('ends_at', '<', now())->orderByDesc('starts_at'))
            ->when($request->query('scope') === null, fn ($q) => $q->orderByDesc('starts_at'))
            ->paginate(max(1, min((int) config('bookings.max_per_page', 100), (int) $request->query('per_page', (string) config('bookings.per_page', 20)))));

        return json([
            'items' => $page->getCollection()->map(fn (Booking $b) => Present::booking($b, true))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Provider $provider, int $booking): JsonResponse
    {
        return json(Present::booking($this->own($provider, $booking)->load('customer', 'items'), true));
    }

    public function accept(Provider $provider, int $booking): JsonResponse
    {
        return $this->done($this->flow->accept($this->own($provider, $booking)), __('Booking accepted.'));
    }

    /** Body: reason (required). A rejected online booking is voided or refunded. */
    public function reject(Request $request, Provider $provider, int $booking): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], FieldNames::all());

        return $this->done($this->flow->reject($this->own($provider, $booking), $data['reason']), __('Booking rejected.'));
    }

    /** Body: reason (required). The provider may cancel an accepted booking at any time; the customer gets a full refund. */
    public function cancel(Request $request, Provider $provider, int $booking): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], FieldNames::all());

        return $this->done($this->flow->cancel($this->own($provider, $booking), Booking::CANCELLED_BY_PROVIDER, $data['reason']), __('Booking cancelled.'));
    }

    public function start(Provider $provider, int $booking): JsonResponse
    {
        return $this->done($this->flow->start($this->own($provider, $booking)), __('Booking started.'));
    }

    public function complete(Provider $provider, int $booking): JsonResponse
    {
        return $this->done($this->flow->complete($this->own($provider, $booking)), __('Booking completed.'));
    }

    /** Only after the start time. */
    public function noShow(Provider $provider, int $booking): JsonResponse
    {
        return $this->done($this->flow->noShow($this->own($provider, $booking)), __('Booking marked as no-show.'));
    }

    private function done(Booking $booking, string $message): JsonResponse
    {
        return json(Present::booking($booking->load('customer', 'items'), true), $message);
    }

    private function own(Provider $provider, int $id): Booking
    {
        return Booking::query()->where('provider_id', $provider->getKey())->findOrFail($id);
    }
}
