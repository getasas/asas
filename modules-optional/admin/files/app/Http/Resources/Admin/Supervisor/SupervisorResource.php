<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Supervisor;

use App\Enums\UserType;
use App\Http\Resources\BaseResource;
use App\Support\EnumLabel;
use Illuminate\Http\Request;

class SupervisorResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'full_name'  => $this->full_name,
            'email'      => $this->email,
            'phone_code' => $this->phone_code,
            'phone'      => $this->phone,
            'image'      => $this->image,
            'user_type'  => EnumLabel::from($this->user_type, UserType::class),
            'is_active'  => (bool) $this->is_active,
            'role'       => $this->relationSummary('role', ['id', 'name', 'slug']),
            'created_at' => $this->date($this->created_at),
        ];
    }
}
