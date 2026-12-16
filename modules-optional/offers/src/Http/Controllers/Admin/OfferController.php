<?php

declare(strict_types=1);

namespace Modules\Offers\Http\Controllers\Admin;

use App\Support\ProjectCurrency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Offers\Models\Offer;
use Modules\Offers\Services\OfferService;
use Modules\Offers\Support\FieldNames;
use Modules\Offers\Support\Present;

/** Platform staff (`rbac.auto`: the route name is the permission). */
class OfferController
{
    public function __construct(private readonly OfferService $offers) {}

    /** Filters: status, provider_id, per_page. Deleted offers are not listed. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:pending,active,rejected,disabled'], 'provider_id' => ['sometimes', 'integer'], 'per_page' => ['sometimes', 'integer', 'min:1']], [], FieldNames::all());

        $page = Offer::query()->with('services', 'provider')
            ->withCount(['redemptions as open_uses' => fn ($q) => $q->whereNull('released_at')])
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('provider_id'), fn ($q, $v) => $q->where('provider_id', $v))
            ->orderByDesc('id')
            ->paginate(max(1, min((int) config('offers.max_per_page', 50), (int) $request->query('per_page', (string) config('offers.per_page', 20)))));

        $currency = ProjectCurrency::code();

        return json([
            'items' => $page->getCollection()->map(fn (Offer $o) => $this->present($o, $currency))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $offer): JsonResponse
    {
        return json($this->present($this->find($offer), ProjectCurrency::code()));
    }

    public function approve(Request $request, int $offer): JsonResponse
    {
        return json($this->present($this->offers->approve($this->find($offer), $request->user()), ProjectCurrency::code()), __('Offer approved.'));
    }

    /** Body: reason (required). */
    public function reject(Request $request, int $offer): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], FieldNames::all());

        return json($this->present($this->offers->reject($this->find($offer), $data['reason'], $request->user()), ProjectCurrency::code()), __('Offer rejected.'));
    }

    public function disable(Request $request, int $offer): JsonResponse
    {
        return json($this->present($this->offers->disable($this->find($offer), $request->user()), ProjectCurrency::code()), __('Offer disabled.'));
    }

    public function enable(int $offer): JsonResponse
    {
        return json($this->present($this->offers->enable($this->find($offer)), ProjectCurrency::code()), __('Offer enabled.'));
    }

    private function find(int $id): Offer
    {
        return Offer::query()->with('services', 'provider')->withCount(['redemptions as open_uses' => fn ($q) => $q->whereNull('released_at')])->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function present(Offer $offer, string $currency): array
    {
        $offer->loadMissing('services', 'provider');

        return Present::offer($offer, $currency) + ['provider' => $offer->provider ? ['id' => $offer->provider->id, 'name_ar' => $offer->provider->name_ar, 'name_en' => $offer->provider->name_en] : null];
    }
}
