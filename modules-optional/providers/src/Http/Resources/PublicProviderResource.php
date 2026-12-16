<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Providers\Models\Provider;

/**
 * What anyone may see of an active provider: its name, description and logo. Never members, contact details,
 * registration or tax numbers, bank details, money, debts or approval notes; a new field is added here by name.
 *
 * @mixin Provider
 */
class PublicProviderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'name_ar'        => $this->name_ar,
            'name_en'        => $this->name_en,
            'description_ar' => $this->description_ar,
            'description_en' => $this->description_en,
            'logo'           => $this->logo,
        ];
    }
}
