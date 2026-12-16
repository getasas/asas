<?php

declare(strict_types=1);

namespace Modules\GeoCity\Http\Resources;

use Illuminate\Http\Request;

class CityDetailsResource extends CityResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
