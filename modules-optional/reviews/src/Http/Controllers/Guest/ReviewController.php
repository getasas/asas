<?php

declare(strict_types=1);

namespace Modules\Reviews\Http\Controllers\Guest;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewCriterion;
use Modules\Reviews\Services\Aggregator;
use Modules\Reviews\Support\Present;

/** Public: the published reviews of one reviewed model with its stored averages, and the criteria a form shows. */
class ReviewController
{
    public function __construct(private readonly Aggregator $aggregator) {}

    /** GET ?reviewable_type=provider&reviewable_id=1&per_page= : newest first. The averages come from the stored rows. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reviewable_type' => ['required', 'string', 'max:40'],
            'reviewable_id'   => ['required', 'integer', 'min:1'],
            'per_page'        => ['sometimes', 'integer', 'min:1'],
        ], [], [
            'reviewable_type' => __('Reviewed type'),
            'reviewable_id'   => __('Reviewed item'),
            'per_page'        => __('Items per page'),
        ]);

        $page = Review::query()->with('author', 'scores.criterion')
            ->where('reviewable_type', $data['reviewable_type'])->where('reviewable_id', $data['reviewable_id'])->where('status', Review::PUBLISHED)
            ->orderByDesc('id')
            ->paginate(max(1, min((int) config('reviews.max_per_page', 50), (int) ($data['per_page'] ?? config('reviews.per_page', 20)))));

        return json([
            'summary' => $this->aggregator->summary($data['reviewable_type'], (int) $data['reviewable_id']),
            'items'   => $page->getCollection()->map(fn (Review $r) => Present::review($r))->all(),
            'meta'    => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** GET criteria : what the review form asks (empty in single mode: one `stars` field). */
    public function criteria(): JsonResponse
    {
        $mode = config('reviews.criteria') === 'multi' ? 'multi' : 'single';

        return json([
            'mode'     => $mode,
            'criteria' => $mode === 'single' ? [] : ReviewCriterion::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->map(fn ($c) => Present::criterion($c))->all(),
        ]);
    }
}
