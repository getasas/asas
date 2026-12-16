<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Client;

use App\Exceptions\CategoryException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Client\Category\CategoryListRequest;
use App\Http\Resources\Client\Category\CategoryResource;
use App\Models\Category;
use App\Support\Categories\CategoryKinds;
use Illuminate\Http\JsonResponse;

/**
 * The items of one list, active ones in order. `ids` also brings those items when they are turned off, so a
 * record made earlier still shows its item.
 */
class CategoryController extends Controller
{
    public function index(CategoryListRequest $request): JsonResponse
    {
        $kind = (string) ($request->validated('kind') ?? CategoryKinds::DEFAULT);

        if (! CategoryKinds::has($kind)) {
            throw CategoryException::unknownKind();
        }

        $ids = array_map('intval', (array) $request->validated('ids', []));

        $items = Category::query()
            ->ofKind($kind)
            ->where(fn ($query) => $query->where('is_active', true)->when($ids !== [], fn ($q) => $q->orWhereIn('id', $ids)))
            ->when($request->validated('parent_id') !== null, fn ($q) => $q->where('parent_id', (int) $request->validated('parent_id')))
            ->with('translations')
            ->ordered()
            ->limit(500)
            ->get();

        return json(CategoryResource::collection($items), __('Data retrieved successfully'));
    }
}
