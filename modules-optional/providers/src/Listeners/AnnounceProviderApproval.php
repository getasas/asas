<?php

declare(strict_types=1);

namespace Modules\Providers\Listeners;

use Modules\Approvals\Events\ApprovalDecided;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Providers\Events\ProviderStatusChanged;
use Modules\Providers\Models\Provider;

/** An approved application is a status change: other modules hear ProviderStatusChanged (pending to active). */
final class AnnounceProviderApproval
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->request;

        if ($request->approvable_type !== 'provider' || $request->status !== ApprovalRequest::APPROVED || ($request->proposed['status'] ?? null) !== Provider::ACTIVE) {
            return;
        }

        $provider = Provider::query()->find($request->approvable_id);

        if ($provider !== null) {
            event(new ProviderStatusChanged($provider, (string) ($request->original['status'] ?? Provider::PENDING), Provider::ACTIVE));
        }
    }
}
