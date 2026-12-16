<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SupportTickets\Models\Ticket;
use Modules\SupportTickets\SupportTickets;

/**
 * A ticket as its user sees it. Priority, assignee and notes are staff business and are not here.
 *
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'reference'       => $this->reference(),
            'subject'         => $this->subject,
            'category'        => ['id' => $this->category_id, 'name' => $this->category?->name()],
            'status'          => $this->status->value,
            'status_label'    => $this->status->label(),
            'can_reply'       => $this->userCanReply(),
            'record'          => $this->recordData(),
            'created_at'      => $this->created_at?->toIso8601String(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'closed_at'       => $this->closed_at?->toIso8601String(),
        ];
    }

    /** @return array{type: string, id: int, label: ?string}|null */
    protected function recordData(): ?array
    {
        if ($this->record_type === null) {
            return null;
        }

        return [
            'type'  => $this->record_type,
            'id'    => (int) $this->record_id,
            'label' => SupportTickets::subject($this->record_type)?->label((int) $this->record_id),
        ];
    }
}
