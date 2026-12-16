<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Category;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class CategoryResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'kind'         => $this->kind,
            'name'         => $this->name,
            'description'  => $this->description,
            'image'        => $this->image,
            'parent_id'    => $this->parent_id,
            'is_active'    => (bool) $this->is_active,
            'sort_order'   => $this->sort_order,
            'parent'       => $this->relationSummary('parent'),
            'has_children' => $this->whenLoaded('children', fn (): bool => $this->children->isNotEmpty()),
            'created_at'   => $this->date($this->created_at),
        ];
    }
}
