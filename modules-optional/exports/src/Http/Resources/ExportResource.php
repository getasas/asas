<?php

declare(strict_types=1);

namespace Modules\Exports\Http\Resources;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;
use Modules\Exports\Models\Export;
use Modules\Exports\Support\ExportLists;

/** @property Export $resource */
class ExportResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->resource->getKey(),
            'list'        => $this->resource->list,
            'title'       => ExportLists::get($this->resource->list)?->title() ?? $this->resource->list,
            'format'      => $this->resource->format,
            'status'      => $this->resource->status->value,
            'rows'        => $this->resource->rows_count,
            'file_size'   => $this->resource->file_size,
            'error'       => $this->resource->errorMessage(),
            'created_at'  => $this->date($this->resource->created_at),
            'finished_at' => $this->date($this->resource->finished_at),
            'expires_at'  => $this->date($this->resource->expires_at),
        ];
    }
}
