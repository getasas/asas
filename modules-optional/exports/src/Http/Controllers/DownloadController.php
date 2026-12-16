<?php

declare(strict_types=1);

namespace Modules\Exports\Http\Controllers;

use App\Contracts\Audit\AuditServiceInterface;
use Illuminate\Support\Facades\Storage;
use Modules\Exports\Enums\ExportStatus;
use Modules\Exports\Exceptions\ExportException;
use Modules\Exports\Models\Export;
use Modules\Exports\Services\ExportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The file behind a signed link. A browser download sends no token, so the signature is the pass, and the admin who
 * asked for the export must still be allowed to have it.
 */
class DownloadController
{
    public function __construct(private readonly ExportService $exports) {}

    public function __invoke(int $export): StreamedResponse
    {
        $model = Export::query()->find($export);
        $disk  = Storage::disk((string) config('exports.disk', 'local'));

        if ($model === null || $model->status !== ExportStatus::Ready || $model->file_path === null
                            || $model->expires_at?->isPast() || ! $disk->exists($model->file_path)) {
            throw ExportException::notFound();
        }

        $this->exports->assertMayDownload($model);

        app(AuditServiceInterface::class)->logAdminAction('export.downloaded', [
            'export_id' => $model->getKey(), 'list' => $model->list, 'user_id' => $model->user_id,
        ]);

        return $disk->download($model->file_path, $model->downloadName(), [
            'Content-Type'           => $model->format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control'          => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
