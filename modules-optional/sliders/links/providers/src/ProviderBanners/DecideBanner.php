<?php

declare(strict_types=1);

namespace Modules\Sliders\ProviderBanners;

use Modules\Approvals\Events\ApprovalDecided;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Sliders\Models\Slider;

/** A rejected request leaves the banner as it was; here it takes the reason, and a new one the status "rejected". */
final class DecideBanner
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->request;

        if ($request->approvable_type !== 'slider' || $request->status !== ApprovalRequest::REJECTED) {
            return;
        }

        $banner = ProviderBanner::query()->find($request->approvable_id);

        if ($banner === null) {
            return;
        }

        $banner->media()->where('collection', 'pending_image')->get()->each->forceDelete();

        $banner->forceFill([
            'status' => $banner->status === Slider::PENDING ? Slider::REJECTED : $banner->status,
            'reject_reason' => $request->reason,
        ])->save();
    }
}
