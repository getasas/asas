<?php

declare(strict_types=1);

namespace Modules\Favorites\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\Favorites\Support\FavoriteTypes;

class ListFavoritesRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'type'     => ['sometimes', 'string', Rule::in(FavoriteTypes::aliases())],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'type'     => __('Item type'),
            'per_page' => __('Items per page'),
        ];
    }
}
