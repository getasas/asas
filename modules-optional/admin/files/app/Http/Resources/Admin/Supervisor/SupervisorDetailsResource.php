<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Supervisor;

use Illuminate\Http\Request;

class SupervisorDetailsResource extends SupervisorResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'permissions' => $this->whenLoaded('role', fn () => $this->role?->permissions?->map->only(['id', 'name', 'slug', 'action', 'resource'])),
            'updated_at'  => $this->date($this->updated_at),
        ];
    }
}
