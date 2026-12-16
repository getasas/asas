<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class FeatureFlagResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'key'             => $this->key,
            'is_enabled'      => (bool) $this->is_enabled,
            'targeting_rules' => $this->targeting_rules,
            'description'     => $this->description,
            'created_at'      => $this->date($this->created_at),
        ];
    }
}
