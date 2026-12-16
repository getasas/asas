<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

/** Both languages, and draft or published. */
class AdminDocumentResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'kind'                => $this->kind,
            'version'             => $this->number,
            'status'              => $this->isPublished() ? 'published' : 'draft',
            'requires_acceptance' => $this->requires_acceptance,
            'title'               => $this->title,
            'content'             => $this->content,
            'content_hash'        => $this->content_hash,
            'published_at'        => $this->date($this->published_at),
            'published_by'        => $this->published_by,
            'created_at'          => $this->date($this->created_at),
        ];
    }
}
