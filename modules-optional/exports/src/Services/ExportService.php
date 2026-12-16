<?php

declare(strict_types=1);

namespace Modules\Exports\Services;

use App\Contracts\Audit\AuditServiceInterface;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Modules\Exports\Contracts\ExportList;
use Modules\Exports\Enums\ExportStatus;
use Modules\Exports\Exceptions\ExportException;
use Modules\Exports\Jobs\RunExport;
use Modules\Exports\Models\Export;
use Modules\Exports\Support\Access;
use Modules\Exports\Support\ExportLists;

/** Asking for an export, its download link and what happens to its file afterwards. */
final class ExportService
{
    /** A pending or running export this old never finished: no worker, or a killed one. */
    private const STUCK_AFTER_MINUTES = 60;

    /** @return list<ExportList> the lists this admin may export */
    public function listsFor(User $user): array
    {
        return array_values(array_filter(ExportLists::all(), fn (ExportList $list) => Access::mayExport($user, $list)));
    }

    /** @param  array<string, mixed>  $filters */
    public function start(User $user, string $key, string $format, array $filters): Export
    {
        $list = ExportLists::get($key) ?? throw ExportException::unknownList();

        if (! Access::mayExport($user, $list)) {
            throw ExportException::notAllowed();
        }

        // A filter the list does not know is refused: dropped silently, the file would hold more than was asked for.
        $unknown = array_diff(array_keys($filters), array_keys($list->rules()));

        if ($unknown !== []) {
            throw ExportException::unknownFilter((string) reset($unknown));
        }

        $filters = Validator::make($filters, $list->rules(), [], $list->attributes())->validate();

        // One at a time per admin, so one person cannot fill the queue.
        $export = Cache::lock("exports:start:{$user->getKey()}", 30)->get(function () use ($user, $list, $format, $filters) {
            $this->failStuck((int) $user->getKey());

            $running = Export::query()->where('user_id', $user->getKey())
                ->whereIn('status', [ExportStatus::Pending, ExportStatus::Processing])->exists();

            if ($running) {
                throw ExportException::busy();
            }

            $count = $list->count($filters, $user);
            $max   = (int) config('exports.max_rows', 10000);

            if ($count > $max) {
                throw ExportException::tooManyRows($count, $max);
            }

            $export = new Export;
            $export->forceFill([
                'user_id' => $user->getKey(),
                'list'    => $list->key(),
                'format'  => $format,
                'filters' => $filters,
                'locale'  => app()->getLocale(),
                'status'  => ExportStatus::Pending,
            ])->save();

            // Which filters were used, not their values: a search term can be a person's phone or email.
            app(AuditServiceInterface::class)->logAdminAction('export.requested', [
                'export_id' => $export->getKey(), 'list' => $list->key(), 'format' => $format,
                'rows'      => $count, 'filters' => array_keys($filters),
            ]);

            RunExport::dispatch((int) $export->getKey());

            return $export;
        });

        if (! $export instanceof Export) {
            throw ExportException::busy();
        }

        return $export->refresh();
    }

    /** @return array{url: string, expires_at: string} a link that downloads without a login, for a few minutes */
    public function link(Export $export): array
    {
        if ($export->status !== ExportStatus::Ready || $export->file_path === null) {
            throw ExportException::notReady();
        }

        $this->assertMayDownload($export);

        $until = now()->addMinutes(max(1, min(60, (int) config('exports.link_minutes', 15))));

        // Signed without the host, so a proxy or a second domain does not break the signature.
        return [
            'url'        => url(URL::temporarySignedRoute('exports.download', $until, ['export' => $export->getKey()], absolute: false)),
            'expires_at' => $until->toIso8601String(),
        ];
    }

    public function assertMayDownload(Export $export): void
    {
        $list = ExportLists::get($export->list);
        $user = $export->user()->first();

        if ($list === null || $user === null || ! Access::mayExport($user, $list)) {
            throw ExportException::notAllowed();
        }
    }

    public function failStuck(?int $userId = null): int
    {
        return Export::query()
            ->whereIn('status', [ExportStatus::Pending, ExportStatus::Processing])
            ->where('updated_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->when($userId, fn ($q, $id) => $q->where('user_id', $id))
            ->update(['status' => ExportStatus::Failed, 'error' => 'not_run', 'finished_at' => now(), 'updated_at' => now()]);
    }

    /** Deletes the files past their last day. The rows stay, as the record of who exported what. */
    public function expire(): int
    {
        $expired = 0;

        Export::query()->where('status', ExportStatus::Ready)->where('expires_at', '<=', now())
            ->eachById(function (Export $export) use (&$expired): void {
                $this->deleteFile($export);
                $export->forceFill(['status' => ExportStatus::Expired, 'file_path' => null])->save();
                $expired++;
            });

        return $expired;
    }

    /** Account deletion: the person's exports and their files go. */
    public function eraseFor(User $user): void
    {
        Export::query()->where('user_id', $user->getKey())->eachById(function (Export $export): void {
            $this->deleteFile($export);
            $export->delete();
        });
    }

    private function deleteFile(Export $export): void
    {
        if ($export->file_path !== null) {
            Storage::disk((string) config('exports.disk', 'local'))->delete($export->file_path);
        }
    }
}
