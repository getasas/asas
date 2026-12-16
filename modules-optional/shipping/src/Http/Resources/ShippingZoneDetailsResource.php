<?php

declare(strict_types=1);

namespace Modules\Shipping\Http\Resources;

use Illuminate\Http\Request;

class ShippingZoneDetailsResource extends ShippingZoneResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'cities'     => $this->whenLoaded('cities', fn () => $this->cities->map->only(['id', 'name', 'slug', 'is_active'])),
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
