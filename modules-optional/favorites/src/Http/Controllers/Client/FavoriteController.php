<?php

declare(strict_types=1);

namespace Modules\Favorites\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Favorites\Http\Requests\CheckFavoritesRequest;
use Modules\Favorites\Http\Requests\ListFavoritesRequest;
use Modules\Favorites\Services\FavoriteService;
use Modules\Favorites\Support\FavoriteTypes;

class FavoriteController extends Controller
{
    public function __construct(private readonly FavoriteService $favorites) {}

    public function index(ListFavoritesRequest $request): JsonResponse
    {
        $perPage = (int) $request->validated('per_page', config('favorites.per_page', 20));
        $page    = $this->favorites->page($request->user(), $request->validated('type'), max(1, min((int) config('favorites.max_per_page', 50), $perPage)));

        return json([
            'items' => $this->favorites->present($request->user(), collect($page->items())),
            'meta'  => [
                'page'      => $page->currentPage(),
                'per_page'  => $page->perPage(),
                'total'     => $page->total(),
                'last_page' => $page->lastPage(),
                'types'     => FavoriteTypes::aliases(),
            ],
        ]);
    }

    public function check(CheckFavoritesRequest $request): JsonResponse
    {
        $ids = array_map('intval', $request->validated('ids'));

        return json(['ids' => $this->favorites->savedAmong($request->user(), $request->validated('type'), $ids)]);
    }

    public function add(Request $request, string $type, int $id): JsonResponse
    {
        $this->favorites->add($request->user(), $type, $id);

        return json(['type' => $type, 'id' => $id, 'is_favorite' => true], __('Added to favorites.'));
    }

    public function remove(Request $request, string $type, int $id): JsonResponse
    {
        $this->favorites->remove($request->user(), $type, $id);

        return json(['type' => $type, 'id' => $id, 'is_favorite' => false], __('Removed from favorites.'));
    }
}
