<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class DistrictResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'slug'       => $this->slug,
            'city_id'    => $this->city_id,
            'lat'        => $this->lat,
            'lng'        => $this->lng,
            'sort_order' => $this->sort_order,
            'is_active'  => (bool) $this->is_active,
            'city'       => $this->relationSummary('city'),
            'created_at' => $this->date($this->created_at),
        ];
    }
}
