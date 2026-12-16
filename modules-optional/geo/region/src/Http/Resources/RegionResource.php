<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class RegionResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'slug'       => $this->slug,
            'country_id' => $this->country_id,
            'lat'        => $this->lat,
            'lng'        => $this->lng,
            'sort_order' => $this->sort_order,
            'is_active'  => (bool) $this->is_active,
            'country'    => $this->relationSummary('country', ['id', 'name', 'short_name', 'phone_code']),
            'created_at' => $this->date($this->created_at),
        ];
    }
}
