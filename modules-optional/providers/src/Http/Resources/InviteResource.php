<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Providers\Models\ProviderInvite;

/** @mixin ProviderInvite */
class InviteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'provider'   => $this->relationLoaded('provider') ? ['id' => $this->provider->id, 'name_ar' => $this->provider->name_ar, 'name_en' => $this->provider->name_en] : null,
            'role'       => $this->role,
            'phone'      => $this->phone,
            'email'      => $this->email,
            'expires_at' => $this->expires_at->toIso8601String(),
            'status'     => $this->accepted_at ? 'accepted' : ($this->revoked_at ? 'revoked' : ($this->expires_at->isPast() ? 'expired' : 'open')),
        ];
    }
}
