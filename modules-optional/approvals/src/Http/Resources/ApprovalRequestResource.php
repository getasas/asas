<?php

declare(strict_types=1);

namespace Modules\Approvals\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Approvals\Approvals;
use Modules\Approvals\Contracts\PresentsApproval;
use Modules\Approvals\Models\ApprovalRequest;

/** @mixin ApprovalRequest */
class ApprovalRequestResource extends JsonResource
{
    private bool $detailed = false;

    /** Adds the field-by-field comparison (proposed against the live value now). */
    public function detailed(): static
    {
        $this->detailed = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = [
            'id'           => $this->id,
            'status'       => $this->status,
            'type'         => $this->approvable_type,
            'record_id'    => $this->approvable_id,
            'submitted_by' => $this->submitted_by_id === null ? null : ['type' => $this->submitted_by_type, 'id' => $this->submitted_by_id],
            'submitted_at' => $this->created_at?->toIso8601String(),
            'decided_by'   => $this->decided_by_id === null ? null : ['type' => $this->decided_by_type, 'id' => $this->decided_by_id],
            'decided_at'   => $this->decided_at?->toIso8601String(),
            'reason'       => $this->reason,
            'fields'       => array_keys($this->proposed),
        ];

        if (! $this->detailed) {
            return $data;
        }

        $record = $this->approvable;
        $stale  = $this->isPending() ? app(Approvals::class)->staleFields($this->resource, $record) : [];

        $data['rejected_fields'] = $this->rejected_fields ?? [];
        $show                    = fn (string $field, mixed $value): mixed => $record instanceof PresentsApproval ? $record->presentApprovalValue($field, $value) : $value;
        $data['changes']         = collect($this->proposed)->map(fn ($proposed, string $field) => [
            'field'    => $field,
            'proposed' => $show($field, $proposed),
            'original' => $show($field, $this->original[$field] ?? null),  // the live value when it was submitted
            'live'     => $show($field, $record?->getRawOriginal($field)), // the live value now
            'stale'    => in_array($field, $stale, true),                  // changed since: approving is refused
        ])->values()->all();

        return $data;
    }
}
