<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SupportTickets\Models\TicketMessage;

/**
 * A message as the user sees it: their own, or "Support" (which person answered is not shown).
 *
 * @mixin TicketMessage
 */
class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'from'        => $this->is_staff ? 'support' : 'me',
            'author'      => $this->is_staff ? __('Support') : $this->author?->full_name,
            'body'        => $this->body,
            'attachments' => $this->files(),
            'created_at'  => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    protected function files(): array
    {
        return $this->media->where('collection', 'attachments')->map(fn ($m) => [
            'hash' => $m->hash, 'url' => $m->url(), 'name' => $m->original_name, 'mime_type' => $m->mime_type, 'size' => (int) $m->size,
        ])->values()->all();
    }
}
