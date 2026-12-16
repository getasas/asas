<?php

declare(strict_types=1);

namespace Modules\Contact\Http\Resources;

use Illuminate\Http\Request;

class ContactMessageDetailsResource extends ContactMessageResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'message'    => $this->message,
            'reply'      => $this->reply,
            'replied_by' => $this->relationSummary('replier', ['id', 'full_name', 'email']),
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
