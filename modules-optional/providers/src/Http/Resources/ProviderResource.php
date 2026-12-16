<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Providers\Models\Provider;

/** @mixin Provider */
class ProviderResource extends JsonResource
{
    private ?string $role = null;

    private bool $withWorkflow = false;

    /** The caller's role in this provider. */
    public function role(?string $role): static
    {
        $this->role = $role;

        return $this;
    }

    /** Adds what is waiting for approval and why the last request was rejected. */
    public function withWorkflow(): static
    {
        $this->withWorkflow = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = [
            'id'                      => $this->id,
            'status'                  => $this->status,
            'name_ar'                 => $this->name_ar,
            'name_en'                 => $this->name_en,
            'description_ar'          => $this->description_ar,
            'description_en'          => $this->description_en,
            'contact_phone'           => $this->contact_phone,
            'contact_email'           => $this->contact_email,
            'logo'                    => $this->logo,
            'commercial_registration' => $this->commercial_registration,
            'tax_number'              => $this->tax_number,
            'approved_at'             => $this->approved_at?->toIso8601String(),
            'my_role'                 => $this->role,
        ];

        if ($this->withWorkflow) {
            $pending  = $this->pendingApproval()->first();
            $rejected = $this->approvalRequests()->where('status', ApprovalRequest::REJECTED)->latest('id')->first();

            $data['pending_change'] = $pending  === null ? null : ['id' => $pending->id, 'fields' => array_keys($pending->proposed), 'submitted_at' => $pending->created_at?->toIso8601String()];
            $data['last_rejection'] = $rejected === null ? null : ['reason' => $rejected->reason, 'fields' => $rejected->rejected_fields ?? [], 'decided_at' => $rejected->decided_at?->toIso8601String()];
        }

        return $data;
    }
}
