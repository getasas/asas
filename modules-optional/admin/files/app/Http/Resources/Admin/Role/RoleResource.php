<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Role;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class RoleResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'parent_id'   => $this->parent_id,
            'level'       => $this->level,
            'is_active'   => (bool) $this->is_active,
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->map->only(['id', 'name', 'slug', 'action', 'resource'])),
            'created_at'  => $this->date($this->created_at),
        ];
    }
}
