<?php

declare(strict_types=1);

namespace Modules\Approvals\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Modules\Approvals\Models\ApprovalRequest;

/**
 * Usual Approvable behaviour for an Eloquent model: approved values are force-filled and saved,
 * and the model gets its requests as relations. Override applyApproved() for anything more.
 */
trait RequiresApproval
{
    /** @param  array<string, mixed>  $values */
    public function applyApproved(array $values): void
    {
        $this->forceFill($values)->save();
    }

    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable');
    }

    public function pendingApproval(): MorphOne
    {
        return $this->morphOne(ApprovalRequest::class, 'approvable')->where('status', ApprovalRequest::PENDING);
    }
}
