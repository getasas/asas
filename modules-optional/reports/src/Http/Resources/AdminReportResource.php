<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reports\Contracts\HidesContent;
use Modules\Reports\Models\Report;
use Modules\Reports\Support\Reasons;
use Modules\Reports\Support\ReportTargets;

/**
 * A report in the admin queue. The list holds what is stored; the detail adds the reported content as it is now.
 *
 * @mixin Report
 */
class AdminReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $target = ReportTargets::get($this->target_type);

        return [
            'id'            => $this->id,
            'status'        => $this->status,
            'reason'        => $this->reason,
            'reason_label'  => Reasons::label($this->reason),
            'note'          => $this->note,
            'reporter'      => $this->person($this->reporter),
            'reported_user' => $this->person($this->reportedUser),
            'target'        => [
                'type'       => $this->target_type,
                'id'         => $this->target_id,
                'label'      => $this->target_label,
                'registered' => $target !== null,
                'can_hide'   => $target instanceof HidesContent,
                'hidden'     => $this->content_hidden_at !== null,
                'snapshot'   => $this->snapshot,
            ],
            'decision' => $this->isOpen() ? null : [
                'by'   => $this->person($this->decider),
                'at'   => $this->decided_at?->toIso8601String(),
                'note' => $this->decision_note,
            ],
            'auto_hidden'       => $this->auto_hidden,
            'content_hidden_at' => $this->content_hidden_at?->toIso8601String(),
            'created_at'        => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return array{id: int, name: ?string}|null */
    private function person(?User $user): ?array
    {
        return $user === null ? null : ['id' => (int) $user->getKey(), 'name' => $user->full_name];
    }
}
