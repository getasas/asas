<?php

declare(strict_types=1);

namespace Modules\Reviews\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\ReviewService;
use Modules\Reviews\Support\Present;
use Modules\Reviews\Support\ReviewSources;

/** The author's side: write, list mine, edit, delete. */
class ReviewController
{
    public function __construct(private readonly ReviewService $service) {}

    /** GET mine : the author's own reviews, with their status. */
    public function mine(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1']], [], ['per_page' => __('Items per page')]);

        $page = Review::query()->with('author', 'scores.criterion')->where('author_id', $request->user()->getKey())->orderByDesc('id')
            ->paginate(max(1, min((int) config('reviews.max_per_page', 50), (int) $request->query('per_page', (string) config('reviews.per_page', 20)))));

        return json([
            'items' => $page->getCollection()->map(fn (Review $r) => Present::review($r, 'author'))->all(),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * POST : source_type + source_id (for example booking + its id), or reviewable_type + reviewable_id for a type the
     * project allows without a source; stars (single mode) or scores {key: stars} (multi mode); comment.
     *
     * @postman-body {"source_type":"booking","source_id":1,"stars":5,"comment":"Great service"}
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source_type'     => ['sometimes', 'nullable', 'string', 'in:'.implode(',', ReviewSources::aliases() ?: ['-'])],
            'source_id'       => ['required_with:source_type', 'integer', 'min:1'],
            'reviewable_type' => ['required_without:source_type', 'string', 'max:40'],
            'reviewable_id'   => ['required_without:source_type', 'integer', 'min:1'],
            'stars'           => ['sometimes', 'integer'],
            'scores'          => ['sometimes', 'array'],
            'comment'         => ['sometimes', 'nullable', 'string', 'max:'.(int) config('reviews.comment_max', 2000)],
        ], [], [
            'source_type'     => __('Reviewed source type'),
            'source_id'       => __('Reviewed source'),
            'reviewable_type' => __('Reviewed type'),
            'reviewable_id'   => __('Reviewed item'),
            'stars'           => __('Stars'),
            'scores'          => __('Criterion ratings'),
            'comment'         => __('Comment'),
        ]);

        $review = $this->service->create($request->user(), $data);

        return json(Present::review($review->load('author', 'scores.criterion'), 'author'), __('Review saved.'), headerStatus: 201);
    }

    /** PUT {review} : stars or scores, comment; within the edit window. */
    public function update(Request $request, int $review): JsonResponse
    {
        $data = $request->validate([
            'stars'   => ['sometimes', 'integer'],
            'scores'  => ['sometimes', 'array'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:'.(int) config('reviews.comment_max', 2000)],
        ], [], [
            'stars'   => __('Stars'),
            'scores'  => __('Criterion ratings'),
            'comment' => __('Comment'),
        ]);

        $model = $this->service->update($this->own($request, $review), $data);

        return json(Present::review($model->load('author', 'scores.criterion'), 'author'), __('Review updated.'));
    }

    public function destroy(Request $request, int $review): JsonResponse
    {
        $this->service->delete($this->own($request, $review));

        return json(null, __('Review deleted.'));
    }

    private function own(Request $request, int $id): Review
    {
        return Review::query()->where('author_id', $request->user()->getKey())->findOrFail($id);
    }
}
