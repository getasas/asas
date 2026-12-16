<?php

declare(strict_types=1);

namespace Modules\Exports\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Exports\Enums\ExportStatus;
use Modules\Exports\Models\Export;
use Modules\Exports\Services\ExportRunner;
use Throwable;

/**
 * One export. Tried once: a second try would write the same file again, so the admin asks again instead.
 * The timeout stays below the queue connection's retry_after, or a second worker would take a job still running.
 */
final class RunExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $exportId)
    {
        $this->timeout = (int) config('exports.timeout', 80);
        $this->onQueue((string) config('exports.queue', 'default'));
        $this->afterCommit();
    }

    public function handle(ExportRunner $runner): void
    {
        $runner->run($this->exportId);
    }

    /** The worker killed the job (a timeout): the row must not stay "processing". */
    public function failed(?Throwable $e): void
    {
        $export = Export::query()->whereKey($this->exportId)
            ->whereIn('status', [ExportStatus::Pending, ExportStatus::Processing])->first();

        if ($export !== null) {
            app(ExportRunner::class)->markFailed($export, 'failed');
        }
    }
}
