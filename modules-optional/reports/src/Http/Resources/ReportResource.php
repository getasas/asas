<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reports\Models\Report;
use Modules\Reports\Support\Reasons;

/**
 * A report as its reporter sees it: what they sent and whether it is still waiting. The decision and its note are staff business.
 *
 * @mixin Report
 */
class ReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'type'         => $this->target_type,
            'item_id'      => $this->target_id,
            'reason'       => $this->reason,
            'reason_label' => Reasons::label($this->reason),
            'status'       => $this->isOpen() ? Report::OPEN : 'decided',
            'created_at'   => $this->created_at?->toIso8601String(),
        ];
    }
}
