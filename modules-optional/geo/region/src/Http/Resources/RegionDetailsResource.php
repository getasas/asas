<?php

declare(strict_types=1);

namespace Modules\GeoRegion\Http\Resources;

use Illuminate\Http\Request;

class RegionDetailsResource extends RegionResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
