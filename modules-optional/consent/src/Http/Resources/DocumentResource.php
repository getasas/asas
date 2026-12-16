<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;

/** The published text as an app shows it, in the request language. */
class DocumentResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'kind'         => $this->kind,
            'version'      => $this->number,
            'title'        => $this->text('title'),
            'content'      => $this->text('content'),
            'published_at' => $this->date($this->published_at),
        ];
    }
}
