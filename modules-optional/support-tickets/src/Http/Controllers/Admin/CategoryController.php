<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Modules\SupportTickets\Exceptions\TicketException;
use Modules\SupportTickets\Http\Requests\CategoryRequest;
use Modules\SupportTickets\Http\Resources\CategoryResource;
use Modules\SupportTickets\Models\TicketCategory;

/** The categories a user chooses from. A category with tickets is turned off, not deleted. */
class CategoryController
{
    public function index(): JsonResponse
    {
        return json(CategoryResource::collection(TicketCategory::query()->withCount('tickets')->orderBy('sort_order')->orderBy('id')->get()));
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        $category = TicketCategory::query()->create($request->validated() + ['is_active' => true, 'sort_order' => 0]);

        return json(CategoryResource::make($category), __('Category added.'), headerStatus: 201);
    }

    public function update(CategoryRequest $request, int $category): JsonResponse
    {
        $model = $this->find($category);
        $model->update($request->validated());

        return json(CategoryResource::make($model->refresh()), __('Category updated.'));
    }

    public function destroy(int $category): JsonResponse
    {
        $model = $this->find($category);

        if ($model->tickets()->exists()) {
            throw TicketException::categoryInUse();
        }

        $model->delete();

        return json(null, __('Category deleted.'));
    }

    private function find(int $id): TicketCategory
    {
        return TicketCategory::query()->findOrFail($id);
    }
}
