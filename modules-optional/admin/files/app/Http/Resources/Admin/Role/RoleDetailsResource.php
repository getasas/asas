<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Role;

use Illuminate\Http\Request;

class RoleDetailsResource extends RoleResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'users_count' => $this->whenLoaded('users', fn (): int => $this->users->count()),
            'updated_at'  => $this->date($this->updated_at),
        ];
    }
}
