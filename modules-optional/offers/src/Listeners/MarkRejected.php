<?php

declare(strict_types=1);

namespace Modules\Offers\Listeners;

use Modules\Approvals\Events\ApprovalDecided;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Offers\Models\Offer;

/** A rejected request leaves the offer unchanged in approvals; here the offer takes the status "rejected" and the reason, so the provider sees why. */
final class MarkRejected
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->request;

        if ($request->approvable_type !== 'offer' || $request->status !== ApprovalRequest::REJECTED) {
            return;
        }

        Offer::query()->whereKey($request->approvable_id)->where('status', Offer::PENDING)
            ->update(['status' => Offer::REJECTED, 'reject_reason' => $request->reason]);
    }
}
