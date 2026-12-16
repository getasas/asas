<?php

declare(strict_types=1);

namespace App\Http\Requests\Client\Category;

use App\Http\Requests\ApiMasterRequest;

class CategoryListRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'kind'      => ['sometimes', 'string', 'max:40'],
            'parent_id' => ['sometimes', 'integer', 'min:1'],
            'ids'       => ['sometimes', 'array', 'max:100'],
            'ids.*'     => ['integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['kind' => __('List'), 'parent_id' => __('Parent Category'), 'ids' => __('Items'), 'ids.*' => __('Item')];
    }
}
