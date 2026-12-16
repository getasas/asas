<?php

declare(strict_types=1);

namespace Modules\StaticPages\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Modules\StaticPages\Models\FAQ;

class FAQRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('faq'), FAQ::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'is_active' => ['sometimes', 'boolean'],
            'type'      => ['sometimes', 'integer'],
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules["{$locale}.question"] = [$rule, 'string', 'max:500'];
            $rules["{$locale}.answer"]   = [$rule, 'string', 'max:5000'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [
            'is_active' => __('Is Active'),
            'type'      => __('Type'),
        ];

        foreach (config('translatable.locales') as $locale) {
            $attributes["{$locale}.question"] = __('Question (:locale)', ['locale' => $locale]);
            $attributes["{$locale}.answer"]   = __('Answer (:locale)', ['locale' => $locale]);
        }

        return $attributes;
    }
}
