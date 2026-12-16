<?php

declare(strict_types=1);

namespace Modules\Offers\Http\Controllers\Client;

use App\Support\ProjectCurrency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Bookings\Models\BookableService;
use Modules\Offers\Models\Offer;
use Modules\Offers\Support\FieldNames;
use Modules\Offers\Support\Present;

/** Public, no login: the offers a customer can use now, with each service's price and its price with the offer. */
class OfferController
{
    /** Query: provider_id and/or service_id (one is required), per_page. Only live offers with uses left. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'provider_id' => ['required_without:service_id', 'integer'],
            'service_id'  => ['required_without:provider_id', 'integer'],
            'per_page'    => ['sometimes', 'integer', 'min:1'],
        ], [], FieldNames::all());

        $page = Offer::query()->live(now())->with('services')
            ->withCount(['redemptions as open_uses' => fn ($q) => $q->whereNull('released_at')])
            ->whereRaw('(max_uses is null or max_uses > (select count(*) from offer_redemptions r where r.offer_id = offers.id and r.released_at is null))')
            ->when($request->query('provider_id'), fn ($q, $v) => $q->where('provider_id', $v))
            ->when($request->query('service_id'), fn ($q, $v) => $q->whereHas('services', fn ($s) => $s->where('service_id', $v)))
            ->orderBy('ends_at')->orderBy('id')
            ->paginate(max(1, min((int) config('offers.max_per_page', 50), (int) $request->query('per_page', (string) config('offers.per_page', 20)))));

        $ids      = $page->getCollection()->flatMap(fn (Offer $o) => $o->services->pluck('service_id'))->unique()->all();
        $services = BookableService::query()->where('is_active', true)->whereIn('id', $ids)->get()->keyBy('id')->all();
        $currency = ProjectCurrency::code();

        return json([
            'items' => $page->getCollection()->map(fn (Offer $o) => Present::offer($o, $currency, $services, withUses: false))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}
