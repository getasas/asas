<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Category;

use App\Http\Requests\ApiMasterRequest;
use App\Models\Category;
use App\Rules\MediaExists;
use App\Support\Categories\CategoryKinds;
use Closure;
use Illuminate\Validation\Rule;

class CategoryRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('category'), Category::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'kind'       => $model
                ? ['sometimes', 'string', fn (string $attribute, mixed $value, Closure $fail) => $value === $model->kind || $fail(__('The list of an item cannot be changed.'))]
                : ['sometimes', 'string', Rule::in(CategoryKinds::all())],
            'parent_id'  => ['nullable', 'exists:categories,id', fn (string $attribute, mixed $value, Closure $fail) => $this->parentFits($model, $value) || $fail(__('The parent must be another item of the same list.'))],
            'is_active'  => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'image'      => ['nullable', 'string', new MediaExists(type: 'image', model: $model)],
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules["{$locale}.name"] = [$rule, 'string', 'max:255'];
            $rules["{$locale}.slug"] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [
            'kind'       => __('List'),
            'parent_id'  => __('Parent Category'),
            'is_active'  => __('Is Active'),
            'sort_order' => __('Sort Order'),
            'image'      => __('Image'),
        ];

        foreach (config('translatable.locales') as $locale) {
            $attributes["{$locale}.name"] = __('Name (:locale)', ['locale' => $locale]);
            $attributes["{$locale}.slug"] = __('Slug (:locale)', ['locale' => $locale]);
        }

        return $attributes;
    }

    /** The parent is in the item's list (a new item without a kind takes its parent's) and is not the item itself. */
    private function parentFits(?Category $model, mixed $parentId): bool
    {
        if ($parentId === null || ! is_numeric($parentId)) {
            return true;
        }

        $parent = Category::query()->find($parentId);

        if ($parent === null) {
            return true; # the `exists` rule says so
        }

        $kind = $model?->kind ?? $this->input('kind');

        return $parent->getKey() !== $model?->getKey() && ($kind === null || $parent->kind === $kind);
    }
}
