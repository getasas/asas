<?php

declare(strict_types=1);

namespace Modules\Reviews\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reviews\Models\ReviewCriterion;
use Modules\Reviews\Support\Present;

/**
 * The criteria of multi mode. A criterion is deactivated (`is_active` false), never deleted: its old scores and the
 * averages keep their meaning. A new criterion starts counting from the next review (averages divide by each criterion's own count).
 */
class CriterionController
{
    public function index(): JsonResponse
    {
        return json(ReviewCriterion::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn ($c) => Present::criterion($c, true))->all());
    }

    /** Body: key (a-z, 0-9, dash, unique, fixed once made), name_ar, name_en?, sort_order?. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key'        => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/', 'unique:review_criteria,key'],
            'name_ar'    => ['required', 'string', 'max:255'],
            'name_en'    => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ], [], [
            'key'        => __('Criterion key'),
            'name_ar'    => __('Name in Arabic'),
            'name_en'    => __('Name in English'),
            'sort_order' => __('Sort order'),
        ]);

        $criterion = new ReviewCriterion;
        $criterion->forceFill($data + ['sort_order' => 0, 'is_active' => true])->save();

        return json(Present::criterion($criterion, true), __('Criterion saved.'), headerStatus: 201);
    }

    /** Body: name_ar, name_en, sort_order, is_active (any of them). The key never changes. */
    public function update(Request $request, int $criterion): JsonResponse
    {
        $data = $request->validate([
            'name_ar'    => ['sometimes', 'string', 'max:255'],
            'name_en'    => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active'  => ['sometimes', 'boolean'],
        ], [], [
            'name_ar'    => __('Name in Arabic'),
            'name_en'    => __('Name in English'),
            'sort_order' => __('Sort order'),
            'is_active'  => __('Active'),
        ]);

        $model = ReviewCriterion::query()->findOrFail($criterion);
        $model->forceFill($data)->save();

        return json(Present::criterion($model, true), __('Criterion saved.'));
    }
}
