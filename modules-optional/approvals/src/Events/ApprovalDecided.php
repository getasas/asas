<?php

declare(strict_types=1);

namespace Modules\Approvals\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Approvals\Models\ApprovalRequest;

/** A request was approved or rejected ($request->status says which). Dispatched after commit. */
final class ApprovalDecided implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly ApprovalRequest $request) {}
}
