<?php

declare(strict_types=1);

namespace Modules\Exports\Listeners;

use App\Notifications\GeneralNotification;
use Illuminate\Contracts\Events\Dispatcher;
use Modules\Exports\Enums\ExportStatus;
use Modules\Exports\Events\ExportFinished;

/**
 * Link exports + notifications: the admin who asked gets an inbox notification when the export is ready or has
 * failed. It carries the export id, not a link: a link lives a few minutes and is made when the admin asks for it.
 */
class NotifyExportFinished
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(ExportFinished::class, function (ExportFinished $event): void {
            $export = $event->export;
            $ready  = $export->status === ExportStatus::Ready;

            $export->user?->notify(new GeneralNotification(
                $ready ? __('Your export is ready to download.') : __('Your export failed.'),
                [
                    'scenario' => $ready ? 'export_ready' : 'export_failed',
                    'channels' => ['database'],
                    'meta'     => ['notification_type' => 'export', 'export_id' => $export->getKey()],
                ],
            ));
        });
    }
}
