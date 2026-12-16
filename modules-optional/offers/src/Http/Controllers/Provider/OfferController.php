<?php

declare(strict_types=1);

namespace Modules\Offers\Http\Controllers\Provider;

use App\Support\ProjectCurrency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Offers\Models\Offer;
use Modules\Offers\Services\OfferService;
use Modules\Offers\Support\FieldNames;
use Modules\Offers\Support\Present;
use Modules\Providers\Models\Provider;

/** A provider's offers (`offers.manage`: owner and manager). Money is major units as a string, before VAT. */
class OfferController
{
    public function __construct(private readonly OfferService $offers) {}

    public function index(Request $request, Provider $provider): JsonResponse
    {
        $request->validate(['status' => ['sometimes', 'in:pending,active,rejected,disabled'], 'per_page' => ['sometimes', 'integer', 'min:1']], [], FieldNames::all());

        $page = Offer::query()->where('provider_id', $provider->getKey())->with('services')
            ->withCount(['redemptions as open_uses' => fn ($q) => $q->whereNull('released_at')])
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('id')
            ->paginate(max(1, min((int) config('offers.max_per_page', 50), (int) $request->query('per_page', (string) config('offers.per_page', 20)))));

        $currency = ProjectCurrency::code();

        return json([
            'items' => $page->getCollection()->map(fn (Offer $o) => Present::offer($o, $currency))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Provider $provider, int $offer): JsonResponse
    {
        return json(Present::offer($this->find($provider, $offer), ProjectCurrency::code()));
    }

    /** Body: name_ar, name_en?, description_*?, discount_type (percent|fixed), percent or amount, starts_at, ends_at, max_uses?, is_active?, service_ids[] */
    public function store(Request $request, Provider $provider): JsonResponse
    {
        $data  = $this->validated($request, true);
        $offer = $this->offers->create($provider, $data, $data['service_ids'], $request->user());

        return json(Present::offer($offer->load('services'), ProjectCurrency::code()), $offer->status === Offer::PENDING ? __('Offer sent for approval.') : __('Offer created.'), headerStatus: 201);
    }

    /** Changing the discount, period, limit or services of a live offer sends it back to approval (when approval is required). */
    public function update(Request $request, Provider $provider, int $offer): JsonResponse
    {
        $data  = $this->validated($request, false);
        $model = $this->offers->update($this->find($provider, $offer), $data, $data['service_ids'] ?? null, $request->user());

        return json(Present::offer($model->load('services'), ProjectCurrency::code()), __('Offer updated.'));
    }

    public function destroy(Provider $provider, int $offer): JsonResponse
    {
        $this->offers->delete($this->find($provider, $offer));

        return json(null, __('Offer deleted.'));
    }

    private function find(Provider $provider, int $id): Offer
    {
        return Offer::query()->where('provider_id', $provider->getKey())->with('services')
            ->withCount(['redemptions as open_uses' => fn ($q) => $q->whereNull('released_at')])->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name_ar'        => [$required, 'string', 'max:255'],
            'name_en'        => ['sometimes', 'nullable', 'string', 'max:255'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'discount_type'  => [$creating ? 'required' : 'sometimes', 'in:percent,fixed'],
            'percent'        => ['sometimes', 'string', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            'amount'         => ['sometimes', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'starts_at'      => [$required, 'date'],
            'ends_at'        => [$required, 'date'],
            'max_uses'       => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'is_active'      => ['sometimes', 'boolean'],
            'service_ids'    => [$required, 'array', 'min:1', 'max:100'],
            'service_ids.*'  => ['integer', 'distinct'],
        ], [], FieldNames::all());
    }
}
