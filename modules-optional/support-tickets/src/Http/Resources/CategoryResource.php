<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SupportTickets\Models\TicketCategory;

/** @mixin TicketCategory */
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'name'          => $this->name(),
            'name_en'       => $this->name_en,
            'name_ar'       => $this->name_ar,
            'is_active'     => $this->is_active,
            'sort_order'    => $this->sort_order,
            'tickets_count' => $this->whenCounted('tickets'),
        ];
    }
}
