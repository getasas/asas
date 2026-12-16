<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Resources;

use Illuminate\Http\Request;

/** A message as staff see it: who wrote it, by name. */
class AdminMessageResource extends MessageResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'from'        => $this->is_staff ? 'staff' : 'user',
            'author'      => $this->author === null ? null : ['id' => $this->author->getKey(), 'name' => $this->author->full_name],
            'body'        => $this->body,
            'attachments' => $this->files(),
            'created_at'  => $this->created_at?->toIso8601String(),
        ];
    }
}
