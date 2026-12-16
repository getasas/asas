<?php

declare(strict_types=1);

namespace Modules\Contact\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class ContactMessageResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'email'      => $this->email,
            'phone'      => $this->phone,
            'subject'    => $this->subject,
            'is_read'    => (bool) $this->is_read,
            'replied_at' => $this->date($this->replied_at),
            'created_at' => $this->date($this->created_at),
        ];
    }
}
