<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Resources;

use Illuminate\Http\Request;

/** A ticket in the staff inbox. */
class AdminTicketResource extends TicketResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'priority'       => $this->priority->value,
            'priority_label' => $this->priority->label(),
            'user'           => $this->user     === null ? null : ['id' => $this->user->getKey(), 'name' => $this->user->full_name, 'email' => $this->user->email, 'phone' => $this->user->phone],
            'assignee'       => $this->assignee === null ? null : ['id' => $this->assignee->getKey(), 'name' => $this->assignee->full_name],
            'closed_by'      => $this->closed_by,
        ]);
    }
}
