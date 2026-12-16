<?php

declare(strict_types=1);

namespace Modules\Reviews\Http\Controllers\Provider;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Providers\Models\Provider;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\Aggregator;
use Modules\Reviews\Services\ReviewService;
use Modules\Reviews\Support\Present;

/** The reviewed provider's side (under /provider/{provider}, ability `reviews.reply`): its published reviews and one reply each. */
class ReviewController
{
    public function __construct(private readonly ReviewService $service, private readonly Aggregator $aggregator) {}

    public function index(Request $request, Provider $provider): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1']], [], ['per_page' => __('Items per page')]);

        $page = Review::query()->with('author', 'scores.criterion')->where('reviewable_type', 'provider')->where('reviewable_id', $provider->getKey())->where('status', Review::PUBLISHED)
            ->orderByDesc('id')->paginate(max(1, min((int) config('reviews.max_per_page', 50), (int) $request->query('per_page', (string) config('reviews.per_page', 20)))));

        return json([
            'summary' => $this->aggregator->summary('provider', (int) $provider->getKey()),
            'items'   => $page->getCollection()->map(fn (Review $r) => Present::review($r))->all(),
            'meta'    => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** POST {review}/reply {text} : once; it cannot be edited. */
    public function reply(Request $request, Provider $provider, int $review): JsonResponse
    {
        $data  = $request->validate(['text' => ['required', 'string', 'min:1', 'max:'.(int) config('reviews.reply_max', 1000)]], [], ['text' => __('Reply')]);
        $model = Review::query()->where('reviewable_type', 'provider')->where('reviewable_id', $provider->getKey())->findOrFail($review);

        return json(Present::review($this->service->reply($model, $data['text'])->load('author', 'scores.criterion')), __('Reply saved.'));
    }
}
