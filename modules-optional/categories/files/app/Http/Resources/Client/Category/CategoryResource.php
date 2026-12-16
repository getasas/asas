<?php

declare(strict_types=1);

namespace App\Http\Resources\Client\Category;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

/** What the app sees of an item. */
class CategoryResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'kind'        => $this->kind,
            'name'        => $this->name,
            'description' => $this->description,
            'image'       => $this->image,
            'parent_id'   => $this->parent_id,
            'sort_order'  => $this->sort_order,
            'is_active'   => (bool) $this->is_active,
        ];
    }
}
