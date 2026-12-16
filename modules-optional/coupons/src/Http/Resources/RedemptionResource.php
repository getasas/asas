<?php

declare(strict_types=1);

namespace Modules\Coupons\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One use of a coupon. Amounts are before VAT, except platform_amount (what the platform paid, VAT included). */
class RedemptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $currency = $this->resource->currency;

        return [
            'id'              => $this->resource->getKey(),
            'user_id'         => $this->resource->user_id,
            'code'            => $this->resource->code,
            'target'          => $this->resource->target,
            'order_type'      => $this->resource->order_type,
            'order_id'        => $this->resource->order_id,
            'order_amount'    => CouponResource::money($this->resource->amount_minor, $currency),
            'discount'        => CouponResource::money($this->resource->discount_minor, $currency),
            'funder'          => $this->resource->funder,
            'platform_amount' => CouponResource::money($this->resource->platform_minor, $currency),
            'used_at'         => $this->resource->created_at?->toIso8601String(),
            'confirmed_at'    => $this->resource->confirmed_at?->toIso8601String(),
            'released_at'     => $this->resource->released_at?->toIso8601String(),
            'release_reason'  => $this->resource->release_reason,
        ];
    }
}
