<?php

declare(strict_types=1);

namespace Modules\FeatureFlags\Http\Resources;

use Illuminate\Http\Request;

class FeatureFlagDetailsResource extends FeatureFlagResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
