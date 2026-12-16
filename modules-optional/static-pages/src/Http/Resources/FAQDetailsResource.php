<?php

declare(strict_types=1);

namespace Modules\StaticPages\Http\Resources;

use Illuminate\Http\Request;

class FAQDetailsResource extends FAQResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
