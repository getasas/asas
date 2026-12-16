<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Providers\Models\ProviderMember;

/** @mixin ProviderMember */
class MemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'user_id'   => $this->user_id,
            'role'      => $this->role,
            'full_name' => $this->relationLoaded('user') ? $this->user?->full_name : null,
            'joined_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
