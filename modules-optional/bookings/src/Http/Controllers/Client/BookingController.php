<?php

declare(strict_types=1);

namespace Modules\Bookings\Http\Controllers\Client;

use App\Support\ProjectCurrency;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Services\Availability;
use Modules\Bookings\Services\BookingFlow;
use Modules\Bookings\Services\BookingPayments;
use Modules\Bookings\Support\FieldNames;
use Modules\Bookings\Support\Present;
use Modules\Providers\Models\Provider;

/** The customer's side: browse services and slots, book, list, show, cancel. */
class BookingController
{
    public function __construct(private readonly BookingFlow $flow, private readonly Availability $availability) {}

    /** GET services?provider_id= : the active services of an active provider, with the price before VAT. */
    public function services(Request $request): JsonResponse
    {
        $data     = $request->validate(['provider_id' => ['required', 'integer']], [], FieldNames::all());
        $provider = $this->activeProvider((int) $data['provider_id']);
        $currency = ProjectCurrency::code();

        return json(BookableService::query()->where('provider_id', $provider->getKey())->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (BookableService $s) => Present::service($s, $currency))->all());
    }

    /** GET slots?provider_id=&date=YYYY-MM-DD&service_ids[]= : the free start times (bookings timezone) for that length. */
    public function slots(Request $request): JsonResponse
    {
        $data     = $request->validate(['provider_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d'], 'service_ids' => ['required', 'array', 'min:1'], 'service_ids.*' => ['integer']], [], FieldNames::all());
        $provider = $this->activeProvider((int) $data['provider_id']);
        $ids      = array_values(array_unique(array_map('intval', $data['service_ids'])));
        $minutes  = (int) BookableService::query()->where('provider_id', $provider->getKey())->where('is_active', true)->whereIn('id', $ids)->sum('duration_minutes');
        $count    = BookableService::query()->where('provider_id', $provider->getKey())->where('is_active', true)->whereIn('id', $ids)->count();

        if ($count !== count($ids)) {
            return json(__('Pick one or more active services of this provider.'), status: 'error', headerStatus: 422);
        }

        return json([
            'provider_id'      => $provider->getKey(),
            'date'             => $data['date'],
            'timezone'         => Availability::timezone(),
            'duration_minutes' => $minutes,
            'slots'            => array_map(fn (CarbonImmutable $t) => Present::time($t), $this->availability->starts((int) $provider->getKey(), $data['date'], $minutes)),
        ]);
    }

    /** POST : book one or more services of one provider at a start time from the slots list. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider_id'   => ['required', 'integer'],
            'service_ids'   => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer'],
            'starts_at'     => ['required', 'date'],
            'notes'         => ['sometimes', 'nullable', 'string', 'max:1000'],
            'coupon_code'   => ['sometimes', 'nullable', 'string', 'max:40'],
        ], [], FieldNames::all());

        $provider = $this->activeProvider((int) $data['provider_id']);
        $startsAt = CarbonImmutable::parse($data['starts_at'], Availability::timezone());
        $booking  = $this->flow->create($request->user(), $provider, $data['service_ids'], $startsAt, $data['notes'] ?? null, $data['coupon_code'] ?? null);
        $data     = $this->show($booking);

        // The gateway did not answer: the booking holds its slot while payments looks the charge up. Do not pay again.
        return json($data, ($data['payment']['in_doubt'] ?? false) ? self::inDoubt() : __('Booking created.'), headerStatus: 201);
    }

    /** GET ?scope=upcoming|past&status=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['scope' => ['sometimes', 'in:upcoming,past'], 'status' => ['sometimes', 'in:'.implode(',', array_column(BookingStatus::cases(), 'value'))], 'per_page' => ['sometimes', 'integer', 'min:1']], [], FieldNames::all());

        $query = Booking::query()->with('provider', 'items')->where('customer_id', $request->user()->getKey())
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('scope') === 'upcoming', fn ($q) => $q->whereIn('status', BookingStatus::liveValues())->where('ends_at', '>=', now())->orderBy('starts_at'))
            ->when($request->query('scope') === 'past', fn ($q) => $q->where(fn ($w) => $w->whereNotIn('status', BookingStatus::liveValues())->orWhere('ends_at', '<', now()))->orderByDesc('starts_at'))
            ->when($request->query('scope') === null, fn ($q) => $q->orderByDesc('starts_at'));

        $page = $query->paginate(max(1, min((int) config('bookings.max_per_page', 100), (int) $request->query('per_page', (string) config('bookings.per_page', 20)))));

        return json([
            'items' => $page->getCollection()->map(fn (Booking $b) => Present::booking($b))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** GET {booking} : an online booking that waits for its payment is brought up to date with the payment first. */
    public function showOne(Request $request, int $booking): JsonResponse
    {
        $model = $this->own($request, $booking);

        if ($model->status === BookingStatus::AwaitingPayment && BookingPayments::available()) {
            $model = app(BookingPayments::class)->sync($model);
        }

        $data = $this->show($model);

        return json($data, ($data['payment']['in_doubt'] ?? false) ? self::inDoubt() : '');
    }

    private static function inDoubt(): string
    {
        return __('We are confirming your payment with the bank. Check this booking again in a minute; do not pay again.');
    }

    /** POST {booking}/cancel {reason?} : free before the provider accepts, and up to cancel_free_hours before the start after. */
    public function cancel(Request $request, int $booking): JsonResponse
    {
        $data  = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:500']], [], FieldNames::all());
        $model = $this->flow->cancel($this->own($request, $booking), Booking::CANCELLED_BY_CUSTOMER, $data['reason'] ?? null);

        return json($this->show($model), __('Booking cancelled.'));
    }

    /** @return array<string, mixed> */
    private function show(Booking $booking): array
    {
        $booking->load('provider', 'items');
        $data = Present::booking($booking);

        if ($booking->isOnline() && BookingPayments::available()) {
            $payment         = app(BookingPayments::class)->find($booking);
            $data['payment'] = $payment === null ? null : ['id' => $payment->getKey(), 'status' => $payment->status->value, 'redirect_url' => $payment->redirect_url, 'in_doubt' => $payment->isInDoubt()];
        }

        return $data;
    }

    private function own(Request $request, int $id): Booking
    {
        return Booking::query()->where('customer_id', $request->user()->getKey())->findOrFail($id);
    }

    private function activeProvider(int $id): Provider
    {
        return Provider::query()->where('status', Provider::ACTIVE)->findOrFail($id);
    }
}
