<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SupportTickets\Models\TicketNote;

/** @mixin TicketNote */
class NoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'author'     => $this->author === null ? null : ['id' => $this->author->getKey(), 'name' => $this->author->full_name],
            'body'       => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
