<?php

declare(strict_types=1);

namespace Modules\Approvals\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Approvals\Approvals;
use Modules\Approvals\Http\Requests\RejectApprovalRequest;
use Modules\Approvals\Http\Resources\ApprovalRequestResource;
use Modules\Approvals\Models\ApprovalRequest;

/** The admin inbox: list the requests, see what would change, approve or reject with a reason. */
class ApprovalController
{
    public function __construct(private readonly Approvals $approvals) {}

    /** Filters: status (default pending), type (morph alias), submitted_by_id, per_page. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status'          => ['sometimes', 'in:pending,approved,rejected,all'],
            'type'            => ['sometimes', 'string', 'max:100'],
            'submitted_by_id' => ['sometimes', 'integer'],
            'per_page'        => ['sometimes', 'integer', 'min:1'],
        ], [], [
            'status'          => __('Status'),
            'type'            => __('Record type'),
            'submitted_by_id' => __('Submitted by'),
            'per_page'        => __('Items per page'),
        ]);

        $status  = (string) $request->query('status', ApprovalRequest::PENDING);
        $perPage = max(1, min((int) config('approvals.max_per_page', 100), (int) $request->query('per_page', (string) config('approvals.per_page', 20))));

        $page = ApprovalRequest::query()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('type'), fn ($q) => $q->where('approvable_type', $request->query('type')))
            ->when($request->filled('submitted_by_id'), fn ($q) => $q->where('submitted_by_id', (int) $request->query('submitted_by_id')))
            ->orderBy('id')   // oldest first: the inbox is worked from the top
            ->paginate($perPage);

        return json([
            'items' => $page->getCollection()->map(fn (ApprovalRequest $r) => (new ApprovalRequestResource($r))->resolve($request))->all(),
            'meta'  => [
                'page'      => $page->currentPage(),
                'per_page'  => $page->perPage(),
                'total'     => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /** The request with the proposed values against the live ones. */
    public function show(Request $request, ApprovalRequest $approval): JsonResponse
    {
        return json((new ApprovalRequestResource($approval))->detailed()->resolve($request));
    }

    public function approve(Request $request, ApprovalRequest $approval): JsonResponse
    {
        $decided = $this->approvals->approve($approval, $request->user());

        return json((new ApprovalRequestResource($decided))->detailed()->resolve($request), __('Request approved.'));
    }

    public function reject(RejectApprovalRequest $request, ApprovalRequest $approval): JsonResponse
    {
        $decided = $this->approvals->reject(
            $approval,
            (string) $request->validated('reason'),
            (array) $request->validated('rejected_fields', []),
            $request->user(),
        );

        return json((new ApprovalRequestResource($decided))->detailed()->resolve($request), __('Request rejected.'));
    }
}
