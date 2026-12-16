<?php

namespace Modules\Verification\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Verification\Events\VerificationCompleted;

class VerificationCompletedListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the event.
     *
     * @param  VerificationCompleted  $event
     * @return void
     */
    public function handle(VerificationCompleted $event): void
    {
        # Todo: Handle the verification completed event
        log_activity('info', [
            'message' => 'Verification completed',
            'type'    => $event->verification->type,
            'target'  => $event->verification->target,
        ]);
    }
}
