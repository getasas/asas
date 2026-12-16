<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

class AcceptanceResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'user'         => ['id' => (int) $this->user_id, 'name' => $this->user?->full_name],
            'document_id'  => (int) $this->document_id,
            'kind'         => $this->kind,
            'version'      => $this->number,
            'content_hash' => $this->content_hash,
            'locale'       => $this->locale,
            'source'       => $this->source,
            'ip'           => $this->ip,
            'user_agent'   => $this->user_agent,
            'accepted_at'  => $this->date($this->accepted_at),
        ];
    }
}
