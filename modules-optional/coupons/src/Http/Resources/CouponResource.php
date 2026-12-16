<?php

declare(strict_types=1);

namespace Modules\Coupons\Http\Resources;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A coupon as the admin sees it: money as {minor, amount}, before VAT. */
class CouponResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->resource->getKey(),
            'code'              => $this->resource->code,
            'description'       => $this->resource->description,
            'kind'              => $this->resource->kind,
            'percent'           => $this->resource->percentString(),
            'amount'            => self::money($this->resource->amount_minor),
            'max_discount'      => self::money($this->resource->max_discount_minor),
            'min_amount'        => self::money($this->resource->min_amount_minor),
            'applies_to'        => $this->resource->applies_to,
            'starts_at'         => $this->resource->starts_at?->toIso8601String(),
            'ends_at'           => $this->resource->ends_at?->toIso8601String(),
            'max_uses'          => $this->resource->max_uses,
            'max_uses_per_user' => $this->resource->max_uses_per_user,
            'used'              => $this->resource->used,
            'is_active'         => $this->resource->is_active,
        ];
    }

    /** @return array{minor: int, amount: string}|null */
    public static function money(?int $minor, ?string $currency = null): ?array
    {
        return $minor === null ? null : ['minor' => $minor, 'amount' => Money::ofMinor($minor, $currency ?? ProjectCurrency::code())->toMajorString()];
    }
}
