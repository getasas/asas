<?php

declare(strict_types=1);

namespace Modules\Sliders\ProviderBanners;

use Illuminate\Http\Request;
use Modules\Sliders\Http\Resources\SliderResource;

/** The provider's view: the live banner, and `pending_change` while a change waits for approval. */
class ProviderBannerResource extends SliderResource
{
    public function toArray(Request $request): array
    {
        $waiting = $this->resource->pendingApproval()->first();
        $change = null;

        if ($waiting !== null) {
            foreach ($waiting->proposed as $field => $value) {
                if ($field !== 'status') {
                    $change[$field] = $this->resource->presentApprovalValue($field, $value);
                }
            }
        }

        return parent::toArray($request) + [
            'waiting' => $waiting !== null,
            'pending_change' => $change,
        ];
    }
}
