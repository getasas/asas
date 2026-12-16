<?php

declare(strict_types=1);

namespace Modules\Sliders\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class SliderResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'link' => $this->link,
            'image' => $this->image,
            'sort_order' => $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'placement' => $this->placement,
            'audience' => $this->audience,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'target' => $this->target_type === null ? null : ['type' => $this->target_type, 'id' => $this->target_id],
            'provider_id' => $this->provider_id,
            'status' => $this->status,
            'reject_reason' => $this->reject_reason,
            'created_at' => $this->date($this->created_at),
        ];
    }
}
