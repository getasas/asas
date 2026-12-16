<?php

declare(strict_types=1);

namespace Modules\StaticPages\Http\Resources;

use Illuminate\Http\Request;

class StaticPageDetailsResource extends StaticPageResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'content'    => $this->content,
            'updated_at' => $this->date($this->updated_at),
        ];
    }
}
