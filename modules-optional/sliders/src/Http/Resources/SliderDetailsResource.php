<?php

declare(strict_types=1);

namespace Modules\Sliders\Http\Resources;

use Illuminate\Http\Request;

class SliderDetailsResource extends SliderResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
