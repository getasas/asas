<?php

namespace App\Jobs;

use App\DTO\Notifications\NotificationContext;
use App\Services\Utilities\Notifications\NotifyOrchestrator;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NotifyParticipantsJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public readonly string $scenarioKey,
        public readonly NotificationContext $context
    ) {
        $this->afterCommit();
        $this->onQueue(config('notify.queue', 'notifications'));
    }

    /**
     * Execute the job.
     */
    public function handle(NotifyOrchestrator $orchestrator): void
    {
        log_activity('info', [
            'message' => "Notifying participants for scenario: {$this->scenarioKey}",
            'context' => $this->context->toArray(),
        ]);
        $orchestrator->notify($this->scenarioKey, $this->context);
    }
}
