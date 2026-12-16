<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Controllers\Admin;

use App\Contracts\Audit\AuditServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reports\Contracts\PresentsReportedContent;
use Modules\Reports\Exceptions\ReportException;
use Modules\Reports\Http\Requests\DecideReportRequest;
use Modules\Reports\Http\Requests\ListReportsRequest;
use Modules\Reports\Http\Resources\AdminReportResource;
use Modules\Reports\Models\Report;
use Modules\Reports\Services\ReportService;

/** Platform staff (`rbac.auto`: the route name is the permission). */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /** Newest first. Filters: status, reason, target_type, target_id, reporter_id, reported_user_id, per_page. */
    public function index(ListReportsRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $page = Report::query()->with('reporter', 'reportedUser', 'decider')
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['reason'] ?? null, fn ($q, $v) => $q->where('reason', $v))
            ->when($filters['target_type'] ?? null, fn ($q, $v) => $q->where('target_type', $v))
            ->when($filters['target_id'] ?? null, fn ($q, $v) => $q->where('target_id', $v))
            ->when($filters['reporter_id'] ?? null, fn ($q, $v) => $q->where('reporter_id', $v))
            ->when($filters['reported_user_id'] ?? null, fn ($q, $v) => $q->where('reported_user_id', $v))
            ->orderByDesc('id')
            ->paginate(max(1, min((int) config('reports.max_per_page', 50), (int) ($filters['per_page'] ?? config('reports.per_page', 20)))));

        return json([
            'items' => AdminReportResource::collection($page->getCollection())->resolve($request),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** The report with the reported content as it is now (`current`: null when the type is no longer registered or the item is gone). */
    public function show(Request $request, int $report): JsonResponse
    {
        $model = $this->find($report);

        $target  = $this->reports->targetType($model);
        $current = $this->reports->targetOf($model);

        return json(array_merge((new AdminReportResource($model))->resolve($request), [
            'available'            => $current !== null,
            'current'              => $current !== null && $target instanceof PresentsReportedContent ? $target->content($current) : null,
            'open_on_this_item'    => Report::query()->where('target_type', $model->target_type)->where('target_id', $model->target_id)->where('status', Report::OPEN)->count(),
            'reports_on_this_item' => Report::query()->where('target_type', $model->target_type)->where('target_id', $model->target_id)->count(),
        ]));
    }

    /** Body: decision (dismissed|actioned), note, hide_content. Every open report on the same item is decided with it. */
    public function decide(DecideReportRequest $request, int $report): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $data  = $request->validated();

        $decided = $this->reports->decide($this->find($report), $admin, $data['decision'], $data['note'] ?? null, array_key_exists('hide_content', $data) ? (bool) $data['hide_content'] : null);

        app(AuditServiceInterface::class)->logAdminAction('report.decided', ['report_id' => $decided->getKey(), 'target_type' => $decided->target_type, 'target_id' => $decided->target_id, 'decision' => $decided->status, 'hidden' => $decided->content_hidden_at !== null]);

        return json((new AdminReportResource($decided->load('reporter', 'reportedUser', 'decider')))->resolve($request), __('Report decided.'));
    }

    /** Brings back content hidden through a report. */
    public function restoreContent(Request $request, int $report): JsonResponse
    {
        $restored = $this->reports->restoreContent($this->find($report));

        app(AuditServiceInterface::class)->logAdminAction('report.content.restored', ['report_id' => $restored->getKey(), 'target_type' => $restored->target_type, 'target_id' => $restored->target_id]);

        return json((new AdminReportResource($restored->load('reporter', 'reportedUser', 'decider')))->resolve($request), __('Content shown again.'));
    }

    private function find(int $id): Report
    {
        return Report::query()->with('reporter', 'reportedUser', 'decider')->find($id) ?? throw ReportException::reportNotFound();
    }
}
