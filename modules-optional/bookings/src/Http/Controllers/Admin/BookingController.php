<?php

declare(strict_types=1);

namespace Modules\Bookings\Http\Controllers\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\Availability;
use Modules\Bookings\Services\BookingFlow;
use Modules\Bookings\Support\FieldNames;
use Modules\Bookings\Support\Present;

/** Platform staff (`rbac.auto`: the route name is the permission). */
class BookingController
{
    public function __construct(private readonly BookingFlow $flow) {}

    /** Filters: status, provider_id, customer_id, from and to (local dates, on the start), per_page. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status'      => ['sometimes', 'in:'.implode(',', array_column(BookingStatus::cases(), 'value'))],
            'provider_id' => ['sometimes', 'integer'],
            'customer_id' => ['sometimes', 'integer'],
            'from'        => ['sometimes', 'date_format:Y-m-d'],
            'to'          => ['sometimes', 'date_format:Y-m-d'],
            'per_page'    => ['sometimes', 'integer', 'min:1'],
        ], [], FieldNames::all());

        $tz   = Availability::timezone();
        $page = Booking::query()->with('provider', 'customer', 'items')
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('provider_id'), fn ($q, $v) => $q->where('provider_id', $v))
            ->when($request->query('customer_id'), fn ($q, $v) => $q->where('customer_id', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->where('starts_at', '>=', CarbonImmutable::parse($v, $tz)->startOfDay()->utc()))
            ->when($request->query('to'), fn ($q, $v) => $q->where('starts_at', '<', CarbonImmutable::parse($v, $tz)->addDay()->startOfDay()->utc()))
            ->orderByDesc('starts_at')->orderByDesc('id')
            ->paginate(max(1, min((int) config('bookings.max_per_page', 100), (int) $request->query('per_page', (string) config('bookings.per_page', 20)))));

        return json([
            'items' => $page->getCollection()->map(fn (Booking $b) => Present::booking($b, true))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $booking): JsonResponse
    {
        return json(Present::booking(Booking::query()->with('provider', 'customer', 'items')->findOrFail($booking), true));
    }

    /** Body: reason (required). Works on a booking that is not started yet; the customer is refunded in full. */
    public function cancel(Request $request, int $booking): JsonResponse
    {
        $data  = $request->validate(['reason' => ['required', 'string', 'max:500']], [], FieldNames::all());
        $model = $this->flow->cancel(Booking::query()->findOrFail($booking), Booking::CANCELLED_BY_ADMIN, $data['reason']);

        return json(Present::booking($model->load('provider', 'customer', 'items'), true), __('Booking cancelled.'));
    }
}
