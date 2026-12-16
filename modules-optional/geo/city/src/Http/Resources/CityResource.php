<?php

declare(strict_types=1);

namespace Modules\GeoCity\Http\Resources;

use App\Http\Resources\BaseResource;
use App\Support\Modules\ModelRelations;
use Illuminate\Http\Request;
use Modules\GeoCity\Models\City;

class CityResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        $region = ModelRelations::has(City::class, 'region')
            ? ['region_id' => $this->region_id, 'region' => $this->relationSummary('region')]
            : [];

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
        ] + $region + [
            'created_at' => $this->date($this->created_at),
        ];
    }
}
