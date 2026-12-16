<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Category;

use Illuminate\Http\Request;

class CategoryDetailsResource extends CategoryResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'children'   => CategoryResource::collection($this->whenLoaded('children')),
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
