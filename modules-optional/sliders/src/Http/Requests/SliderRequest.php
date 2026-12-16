<?php

declare(strict_types=1);

namespace Modules\Sliders\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use App\Rules\MediaExists;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sliders\Models\Slider;
use Modules\Sliders\Support\BannerRules;
use Modules\Sliders\Support\Viewer;
use Modules\Sliders\Targets\BannerTargets;

class SliderRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $model = $this->banner();
        $rule = $model ? 'sometimes' : 'required';

        // Without identity nobody signs in, so a banner for signed-in clients would never show.
        $audiences = Viewer::canSignIn() ? [Slider::ALL, Slider::GUESTS, Slider::CLIENTS] : [Slider::ALL, Slider::GUESTS];

        return [
            'title' => [$rule, 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'link' => ['nullable', 'url:http,https', 'max:500'],
            'sort_order' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
            'image' => ['nullable', 'string', new MediaExists(type: 'image', model: $model)],
            'placement' => ['sometimes', 'string', Rule::in((array) config('sliders.placements'))],
            'audience' => ['sometimes', 'string', Rule::in($audiences)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'target_type' => ['nullable', 'string', Rule::in(BannerTargets::aliases())],
            'target_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => BannerRules::check($v, $this->banner()));
    }

    public function attributes(): array
    {
        return [
            'title' => __('Title'),
            'subtitle' => __('Subtitle'),
            'link' => __('Link'),
            'sort_order' => __('Sort Order'),
            'is_active' => __('Is Active'),
            'image' => __('Image'),
            'placement' => __('Placement'),
            'audience' => __('Audience'),
            'starts_at' => __('Start date'),
            'ends_at' => __('End date'),
            'target_type' => __('Target type'),
            'target_id' => __('Target record'),
        ];
    }

    private function banner(): ?Slider
    {
        return getModel($this->route('slider'), Slider::class);
    }
}
