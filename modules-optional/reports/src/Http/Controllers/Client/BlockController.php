<?php

declare(strict_types=1);

namespace Modules\Reports\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reports\Http\Resources\BlockResource;
use Modules\Reports\Services\BlockService;

class BlockController extends Controller
{
    public function __construct(private readonly BlockService $blocks) {}

    /** The people this user blocked, newest first. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1']], [], ['per_page' => __('Items per page')]);

        $page = $this->blocks->page($request->user(), max(1, min((int) config('reports.max_per_page', 50), (int) $request->query('per_page', (string) config('reports.per_page', 20)))));

        return json([
            'items' => BlockResource::collection($page->getCollection())->resolve($request),
            'meta'  => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(Request $request, int $user): JsonResponse
    {
        $this->blocks->block($request->user(), $user);

        // Nothing about the person comes back: the id is the caller's own.
        return json(['user_id' => $user, 'blocked' => true], __('User blocked.'));
    }

    public function destroy(Request $request, int $user): JsonResponse
    {
        $this->blocks->unblock($request->user(), $user);

        return json(['user_id' => $user, 'blocked' => false], __('User unblocked.'));
    }
}
