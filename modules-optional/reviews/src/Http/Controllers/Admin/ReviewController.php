<?php

declare(strict_types=1);

namespace Modules\Reviews\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\ReviewService;
use Modules\Reviews\Support\Present;

/** Platform staff (`rbac.auto`: the route name is the permission). */
class ReviewController
{
    public function __construct(private readonly ReviewService $service) {}

    /** Filters: status, reviewable_type, reviewable_id, author_id, per_page. Pending first is `status=pending`. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status'          => ['sometimes', 'in:published,pending,hidden'],
            'reviewable_type' => ['sometimes', 'string', 'max:40'],
            'reviewable_id'   => ['sometimes', 'integer'],
            'author_id'       => ['sometimes', 'integer'],
            'per_page'        => ['sometimes', 'integer', 'min:1'],
        ], [], [
            'status'          => __('Status'),
            'reviewable_type' => __('Reviewed type'),
            'reviewable_id'   => __('Reviewed item'),
            'author_id'       => __('Review author'),
            'per_page'        => __('Items per page'),
        ]);

        $page = Review::query()->with('author', 'scores.criterion')
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('reviewable_type'), fn ($q, $v) => $q->where('reviewable_type', $v))
            ->when($request->query('reviewable_id'), fn ($q, $v) => $q->where('reviewable_id', $v))
            ->when($request->query('author_id'), fn ($q, $v) => $q->where('author_id', $v))
            ->orderByDesc('id')
            ->paginate(max(1, min((int) config('reviews.max_per_page', 50), (int) $request->query('per_page', (string) config('reviews.per_page', 20)))));

        return json([
            'items' => $page->getCollection()->map(fn (Review $r) => Present::review($r, 'admin'))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(int $review): JsonResponse
    {
        return json(Present::review(Review::withTrashed()->with('author', 'scores.criterion')->findOrFail($review), 'admin'));
    }

    /** Body: reason (optional). A hidden review leaves the lists and the averages; its reply goes with it. */
    public function hide(Request $request, int $review): JsonResponse
    {
        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:500']], [], ['reason' => __('Reason')]);

        return json($this->present($this->service->hide($this->find($review), $data['reason'] ?? null)), __('Review hidden.'));
    }

    public function unhide(int $review): JsonResponse
    {
        return json($this->present($this->service->unhide($this->find($review))), __('Review shown.'));
    }

    public function approve(int $review): JsonResponse
    {
        return json($this->present($this->service->approve($this->find($review))), __('Review approved.'));
    }

    /** @return array<string, mixed> */
    private function present(Review $review): array
    {
        return Present::review($review->load('author', 'scores.criterion'), 'admin');
    }

    private function find(int $id): Review
    {
        return Review::query()->findOrFail($id);
    }
}
