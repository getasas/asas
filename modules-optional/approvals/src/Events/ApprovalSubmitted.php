<?php

declare(strict_types=1);

namespace Modules\Approvals\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Approvals\Models\ApprovalRequest;

/** A change is waiting for approval (an admin inbox or a notification listens to this). Dispatched after commit. */
final class ApprovalSubmitted implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly ApprovalRequest $request) {}
}
