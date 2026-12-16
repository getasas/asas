<?php

declare(strict_types=1);

namespace Modules\Exports\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Exports\Enums\ExportStatus;
use Modules\Exports\Events\ExportFinished;
use Modules\Exports\Exceptions\ExportFailed;
use Modules\Exports\Models\Export;
use Modules\Exports\Support\Access;
use Modules\Exports\Support\ExportLists;
use Modules\Exports\Support\SheetWriter;
use Throwable;

/** Builds the file of one export, row by row. Runs inside the queued job. */
final class ExportRunner
{
    public function run(int $exportId): void
    {
        // Claimed once: a job the queue hands out a second time finds it taken and does nothing.
        $claimed = Export::query()->whereKey($exportId)->where('status', ExportStatus::Pending)
            ->update(['status' => ExportStatus::Processing, 'updated_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        $export = Export::query()->findOrFail($exportId);
        $locale = app()->getLocale();
        app()->setLocale($export->locale);

        try {
            try {
                $this->build($export);
            } catch (ExportFailed $e) {
                $this->markFailed($export, $e->reason);
            } catch (Throwable $e) {
                report($e);
                $this->markFailed($export, 'failed');
            }

            // Whoever listens (a notification) cannot turn a finished export into a failed one.
            try {
                event(new ExportFinished($export));
            } catch (Throwable $e) {
                report($e);
            }
        } finally {
            app()->setLocale($locale);
        }
    }

    public function markFailed(Export $export, string $reason): void
    {
        $export->forceFill(['status' => ExportStatus::Failed, 'error' => $reason, 'finished_at' => now()])->save();
    }

    private function build(Export $export): void
    {
        $list = ExportLists::get($export->list) ?? throw new ExportFailed('list_unavailable');
        $user = $export->user()->first();

        if ($user === null || ! Access::mayExport($user, $list)) {
            throw new ExportFailed('forbidden');
        }

        $filters = (array) $export->filters;
        $max     = (int) config('exports.max_rows', 10000);

        if ($list->count($filters, $user) > $max) {
            throw new ExportFailed('too_many_rows');
        }

        // Under storage/app/private, which git ignores; the system temp folder is not usable on every host.
        $folder = storage_path('app/private/exports-tmp');
        File::ensureDirectoryExists($folder);

        $name      = Str::random(40).'.'.$export->format;
        $temporary = $folder.DIRECTORY_SEPARATOR.$name;
        $writer    = null;

        try {
            $writer = new SheetWriter($temporary, $export->format, $list->columns(), $export->locale === 'ar', $folder);
            $rows   = 0;

            foreach ($list->rows($filters, $user) as $row) {
                if (++$rows > $max) {
                    throw new ExportFailed('too_many_rows');
                }

                $writer->add($row);
            }

            $writer->close();

            $path   = 'exports/'.$name;
            $stream = fopen($temporary, 'rb');
            $stored = Storage::disk((string) config('exports.disk', 'local'))->put($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if (! $stored) {
                throw new ExportFailed('failed');
            }

            clearstatcache(true, $temporary);

            $export->forceFill([
                'status'      => ExportStatus::Ready,
                'rows_count'  => $rows,
                'file_path'   => $path,
                'file_size'   => filesize($temporary),
                'finished_at' => now(),
                'expires_at'  => now()->addDays((int) config('exports.keep_days', 7)),
            ])->save();
        } finally {
            $writer?->close();
            File::delete($temporary);
        }
    }
}
