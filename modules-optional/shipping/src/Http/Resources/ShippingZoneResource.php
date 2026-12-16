<?php

declare(strict_types=1);

namespace Modules\Shipping\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class ShippingZoneResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'name'                  => $this->name,
            'slug'                  => $this->slug,
            'country_id'            => $this->country_id,
            'shipping_cost'         => $this->shipping_cost,
            'delivery_eta_min_days' => $this->delivery_eta_min_days,
            'delivery_eta_max_days' => $this->delivery_eta_max_days,
            'is_active'             => (bool) $this->is_active,
            'country'               => $this->relationSummary('country'),
            'created_at'            => $this->date($this->created_at),
        ];
    }
}
