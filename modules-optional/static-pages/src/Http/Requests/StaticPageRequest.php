<?php

declare(strict_types=1);

namespace Modules\StaticPages\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use App\Rules\MediaExists;
use Illuminate\Validation\Rule;
use Modules\StaticPages\Enums\StaticPageType;
use Modules\StaticPages\Models\StaticPage;

class StaticPageRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = getModel($this->route('page'), StaticPage::class);
        $rule  = $model ? 'sometimes' : 'required';

        $rules = [
            'type'      => [$rule, 'string', Rule::in(StaticPageType::getValues())],
            'is_active' => ['sometimes', 'boolean'],
            'image'     => ['nullable', 'string', new MediaExists(type: 'image', model: $model)],
        ];

        foreach (config('translatable.locales') as $locale) {
            $rules["{$locale}.title"]   = [$rule, 'string', 'max:255'];
            $rules["{$locale}.content"] = [$rule, 'string'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [
            'type'      => __('Type'),
            'is_active' => __('Is Active'),
            'image'     => __('Image'),
        ];

        foreach (config('translatable.locales') as $locale) {
            $attributes["{$locale}.title"]   = __('Title (:locale)', ['locale' => $locale]);
            $attributes["{$locale}.content"] = __('Content (:locale)', ['locale' => $locale]);
        }

        return $attributes;
    }
}
