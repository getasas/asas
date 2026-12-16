<?php

declare(strict_types=1);

namespace Modules\Providers\Listeners;

use App\Notifications\GeneralNotification;
use Modules\Approvals\Events\ApprovalDecided;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Providers\Models\Provider;

/**
 * Tells the applicant the decision on a provider application (approved or rejected, with the reason). Only an
 * application is announced (the request proposes status active); a decision on a profile or bank change is not.
 * It needs the notifications module: without it nothing is sent (the applicant still sees the status in the app).
 * It never fails the decision: any error is reported and swallowed.
 */
final class NotifyProviderApplicant
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->request;

        if ($request->approvable_type !== 'provider' || ($request->proposed['status'] ?? null) !== Provider::ACTIVE || ! class_exists(GeneralNotification::class)) {
            return;
        }

        $approved = $request->status === ApprovalRequest::APPROVED;

        if (! $approved && $request->status !== ApprovalRequest::REJECTED) {
            return;
        }

        try {
            $applicant = $request->submittedBy;

            if ($applicant === null || ! method_exists($applicant, 'notify')) {
                return;
            }

            $applicant->notify(new GeneralNotification(
                match (true) {
                    $approved               => __('Your provider application was approved.'),
                    (bool) $request->reason => __('Your provider application was rejected. :reason', ['reason' => $request->reason]),
                    default                 => __('Your provider application was rejected.'),
                },
                [
                    'scenario' => $approved ? 'provider_application_approved' : 'provider_application_rejected',
                    'channels' => ['database'],
                    'meta'     => ['notification_type' => 'provider', 'provider_id' => $request->approvable_id],
                ],
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
