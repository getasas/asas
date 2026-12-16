<?php

declare(strict_types=1);

namespace Modules\StaticPages\Http\Resources;

use App\Http\Resources\BaseResource;
use App\Support\EnumLabel;
use Illuminate\Http\Request;
use Modules\StaticPages\Enums\FAQType;

class FAQResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'type'       => EnumLabel::from($this->type, FAQType::class),
            'question'   => $this->question,
            'answer'     => $this->answer,
            'is_active'  => (bool) $this->is_active,
            'created_at' => $this->date($this->created_at),
        ];
    }
}
