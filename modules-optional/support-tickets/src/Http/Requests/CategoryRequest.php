<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Http\Requests;

use App\Http\Requests\ApiMasterRequest;

class CategoryRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $need = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name_en'    => [$need, 'string', 'max:120'],
            'name_ar'    => [$need, 'string', 'max:120'],
            'is_active'  => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name_en'    => __('English name'),
            'name_ar'    => __('Arabic name'),
            'is_active'  => __('Active'),
            'sort_order' => __('Sort order'),
        ];
    }
}
