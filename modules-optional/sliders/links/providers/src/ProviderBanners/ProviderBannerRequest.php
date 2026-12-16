<?php

declare(strict_types=1);

namespace Modules\Sliders\ProviderBanners;

use App\Http\Requests\ApiMasterRequest;
use App\Rules\MediaExists;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Sliders\Support\BannerRules;
use Modules\Sliders\Targets\BannerTargets;

/** What a provider may send. No web link: a provider's banner opens only its own records in the app. */
class ProviderBannerRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $banner = $this->banner();
        $required = $banner ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'image' => [$required, 'string', new MediaExists(type: 'image', model: $banner)],
            'link' => ['prohibited'],
            'target_type' => ['nullable', 'string', Rule::in(BannerTargets::aliases())],
            'target_id' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:now'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => BannerRules::check($v, $this->banner(), (int) $this->attributes->get('provider')->getKey()));
    }

    public function attributes(): array
    {
        return [
            'title' => __('Title'),
            'subtitle' => __('Subtitle'),
            'image' => __('Image'),
            'link' => __('Link'),
            'target_type' => __('Target type'),
            'target_id' => __('Target record'),
            'starts_at' => __('Start date'),
            'ends_at' => __('End date'),
        ];
    }

    /** This provider's banner from the URL; another provider's is not found. */
    public function banner(): ?ProviderBanner
    {
        $id = $this->route('banner');

        return $id === null ? null : ProviderBanner::query()->where('provider_id', $this->attributes->get('provider')->getKey())->findOrFail($id);
    }
}
