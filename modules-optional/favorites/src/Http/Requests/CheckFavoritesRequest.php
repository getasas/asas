<?php

declare(strict_types=1);

namespace Modules\Favorites\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;
use Modules\Favorites\Support\FavoriteTypes;

/** `ids` as `1,2,3` or `ids[]=1&ids[]=2`. */
class CheckFavoritesRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return [
            'type'  => ['required', 'string', Rule::in(FavoriteTypes::aliases())],
            'ids'   => ['required', 'array', 'max:'.(int) config('favorites.check_max', 100)],
            'ids.*' => ['integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'type'  => __('Item type'),
            'ids'   => __('Items'),
            'ids.*' => __('Items'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $ids = $this->input('ids');

        if (is_string($ids)) {
            $ids = array_values(array_filter(array_map('trim', explode(',', $ids)), fn (string $id) => $id !== ''));
        }

        if (is_array($ids)) {
            $this->merge(['ids' => array_values(array_unique($ids, SORT_REGULAR))]);
        }
    }
}
