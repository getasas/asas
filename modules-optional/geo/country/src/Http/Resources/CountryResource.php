<?php

declare(strict_types=1);

namespace Modules\Geo\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class CountryResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'name'                  => $this->name,
            'slug'                  => $this->slug,
            'currency'              => $this->currency,
            'nationality'           => $this->nationality,
            'phone_code'            => $this->phone_code,
            'phone_starting_number' => $this->phone_starting_number,
            'phone_length'          => $this->phone_length,
            'short_name'            => $this->short_name,
            'continent'             => $this->continent,
            'flag'                  => $this->flag,
            'is_active'             => (bool) $this->is_active,
            'created_at'            => $this->date($this->created_at),
        ];
    }
}
