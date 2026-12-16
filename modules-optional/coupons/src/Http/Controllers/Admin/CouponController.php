<?php

declare(strict_types=1);

namespace Modules\Coupons\Http\Controllers\Admin;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Coupons\Http\Requests\CouponRequest;
use Modules\Coupons\Http\Resources\CouponResource;
use Modules\Coupons\Http\Resources\RedemptionResource;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Services\CouponService;
use Modules\Coupons\Support\Code;
use Modules\Coupons\Support\FieldNames;

/** Platform staff (`rbac.auto`: the route name is the permission). */
class CouponController
{
    public function __construct(private readonly CouponService $coupons) {}

    /** Filters: code (contains), applies_to, is_active, per_page. Deleted coupons are not listed. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['code' => ['sometimes', 'string', 'max:40'], 'applies_to' => ['sometimes', 'string', 'max:40'], 'is_active' => ['sometimes', 'boolean'], 'per_page' => ['sometimes', 'integer', 'min:1']], [], FieldNames::all());

        $page = Coupon::query()
            ->when($request->query('code'), fn ($q, $v) => $q->where('code', 'like', '%'.addcslashes(Code::normalize((string) $v), '%_\\').'%'))
            ->when($request->query('applies_to'), fn ($q, $v) => $q->where('applies_to', $v))
            ->when($request->query('is_active') !== null, fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return $this->page($page, CouponResource::class);
    }

    public function show(int $coupon): JsonResponse
    {
        return $this->one(Coupon::query()->findOrFail($coupon));
    }

    public function store(CouponRequest $request): JsonResponse
    {
        return $this->one($this->coupons->create($request->validated()), __('Coupon created.'), 201);
    }

    public function update(CouponRequest $request, int $coupon): JsonResponse
    {
        return $this->one($this->coupons->update(Coupon::query()->findOrFail($coupon), $request->validated()), __('Coupon updated.'));
    }

    /** A soft delete: uses already made stay, and the code cannot be created again. */
    public function destroy(int $coupon): JsonResponse
    {
        Coupon::query()->findOrFail($coupon)->delete();

        return json(null, __('Coupon deleted.'));
    }

    /** Every use of one coupon, newest first, given-back ones included. */
    public function redemptions(Request $request, int $coupon): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1']], [], FieldNames::all());

        $page = Coupon::query()->withTrashed()->findOrFail($coupon)->redemptions()->orderByDesc('id')->paginate($this->perPage($request));

        return $this->page($page, RedemptionResource::class);
    }

    private function one(Coupon $coupon, string $message = '', int $status = 200): JsonResponse
    {
        return json((new CouponResource($coupon))->resolve(), $message, headerStatus: $status);
    }

    private function perPage(Request $request): int
    {
        return max(1, min((int) config('coupons.max_per_page', 50), (int) $request->query('per_page', (string) config('coupons.per_page', 20))));
    }

    /** @param  class-string<CouponResource|RedemptionResource>  $resource */
    private function page(LengthAwarePaginator $page, string $resource): JsonResponse
    {
        return json([
            'items' => collect($page->items())->map(fn ($model) => (new $resource($model))->resolve())->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}
