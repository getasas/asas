<?php

declare(strict_types=1);

namespace Modules\GeoDistrict\Http\Resources;

use Illuminate\Http\Request;

class DistrictDetailsResource extends DistrictResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
