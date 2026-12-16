<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\User;

use Illuminate\Http\Request;

class UserDetailsResource extends UserResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'gender'              => $this->gender,
            'birth_date'          => $this->date($this->birth_date, true),
            'locale'              => $this->locale,
            'allow_notifications' => (bool) $this->allow_notifications,
            'email_verified_at'   => $this->date($this->email_verified_at),
            'last_login_at'       => $this->date($this->last_login_at),
            'addresses'           => $this->whenLoaded('addresses', fn () => $this->addresses->map->only(['id', 'title', 'address', 'is_default'])),
            'updated_at'          => $this->date($this->updated_at),
        ];
    }
}
