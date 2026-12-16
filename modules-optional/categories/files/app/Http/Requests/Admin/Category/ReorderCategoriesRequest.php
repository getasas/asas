<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Category;

use App\Http\Requests\ApiMasterRequest;
use App\Models\Category;
use Closure;

/** The ids of sibling items (one list, one parent) in the order they should have. */
class ReorderCategoriesRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'ids'   => ['required', 'array', 'min:1', 'max:500', fn (string $attribute, mixed $value, Closure $fail) => $this->areSiblings((array) $value) || $fail(__('The items must belong to the same list and the same parent.'))],
            'ids.*' => ['integer', 'distinct', 'exists:categories,id'],
        ];
    }

    public function attributes(): array
    {
        return ['ids' => __('Items'), 'ids.*' => __('Item')];
    }

    /** @param  array<int, mixed>  $ids */
    private function areSiblings(array $ids): bool
    {
        if ($ids === [] || array_filter($ids, fn ($id) => ! is_int($id) && ! (is_string($id) && ctype_digit($id))) !== []) {
            return true; # the item rules say what is wrong
        }

        return Category::query()->whereKey($ids)->get(['kind', 'parent_id'])->unique(fn (Category $c): string => $c->kind.'|'.$c->parent_id)->count() <= 1;
    }
}
