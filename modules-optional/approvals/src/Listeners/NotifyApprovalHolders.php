<?php

declare(strict_types=1);

namespace Modules\Approvals\Listeners;

use App\Notifications\GeneralNotification;
use App\Support\Auth\PermissionHolders;
use InvalidArgumentException;
use Modules\Approvals\Events\ApprovalSubmitted;

/**
 * Inbox notification to the staff who hold the permission to list approvals. It needs identity (the holders)
 * and the notifications module; without either it does nothing, and the pending list is still the inbox.
 * It never breaks a submit: any failure is logged.
 */
final class NotifyApprovalHolders
{
    public const PERMISSION = 'admin.approvals.index';

    public function handle(ApprovalSubmitted $event): void
    {
        if (! class_exists(PermissionHolders::class) || ! class_exists(GeneralNotification::class)) {
            return;
        }

        try {
            $holders = PermissionHolders::for(self::PERMISSION, (bool) config('approvals.notify_super_admins'));

            // A fresh project has no staff holding the permission yet: someone must still hear (council 2026-12-09-kit-trial-fixes).
            if ($holders->isEmpty() && ! config('approvals.notify_super_admins')) {
                $holders = PermissionHolders::for(self::PERMISSION, true);
            }
        } catch (InvalidArgumentException) {
            return; // permissions:sync has not run yet, or admin is not installed: nobody to tell
        }

        $request = $event->request;

        foreach ($holders as $holder) {
            try {
                $holder->notify(new GeneralNotification(__('A change is waiting for approval'), [
                    'scenario' => 'approval_submitted',
                    'channels' => ['database'],
                    'meta'     => ['notification_type' => 'approval', 'approval_id' => $request->getKey(), 'type' => $request->approvable_type, 'record_id' => $request->approvable_id],
                ]));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
