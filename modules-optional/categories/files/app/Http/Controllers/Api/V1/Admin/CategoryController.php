<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Core\Controller\BaseCRUDController;
use App\Http\Requests\Admin\Category\CategoryRequest;
use App\Http\Requests\Admin\Category\ReorderCategoriesRequest;
use App\Http\Resources\Admin\Category\CategoryDetailsResource;
use App\Http\Resources\Admin\Category\CategoryResource;
use App\Models\Category;
use App\Services\Admin\CategoryService;
use Illuminate\Http\JsonResponse;

/**
 * Admin category management — config-driven, plus the lists (kinds) and the order of siblings.
 */
class CategoryController extends BaseCRUDController
{
    public function __construct(CategoryService $service)
    {
        parent::__construct([
            'service'       => $service,
            'model'         => Category::class,
            'with'          => ['translations', 'children.translations', 'parent.translations'],
            'load'          => ['translations', 'children.translations', 'parent'],
            'storeRequest'  => CategoryRequest::class,
            'updateRequest' => CategoryRequest::class,
            'indexResource' => CategoryResource::class,
            'showResource'  => CategoryDetailsResource::class,
        ]);
    }

    /** The lists of the project and how many items each holds. */
    public function kinds(): JsonResponse
    {
        return json(['kinds' => $this->service->kinds()], __('Data retrieved successfully'));
    }

    public function reorder(ReorderCategoriesRequest $request): JsonResponse
    {
        $this->service->reorder(array_map('intval', $request->validated('ids')));

        return json(null, __('Data saved successfully'));
    }
}
