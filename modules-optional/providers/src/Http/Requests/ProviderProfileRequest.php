<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Requests;

use App\Rules\MediaExists;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Providers\Models\Provider;

/**
 * The provider profile: used to apply (all of name_ar required) and to edit (only the sent fields change).
 * Which of these fields wait for approval is config providers.approval_fields.
 */
class ProviderProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // provider.can / auth on the route decide who may call it
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $provider = $this->route('provider');
        $required = $provider instanceof Provider ? 'sometimes' : 'required';

        return [
            'name_ar'                 => [$required, 'string', 'max:255'],
            'name_en'                 => ['sometimes', 'nullable', 'string', 'max:255'],
            'description_ar'          => ['sometimes', 'nullable', 'string', 'max:5000'],
            'description_en'          => ['sometimes', 'nullable', 'string', 'max:5000'],
            'contact_phone'           => ['sometimes', 'nullable', 'string', 'max:30'],
            'contact_email'           => ['sometimes', 'nullable', 'email', 'max:255'],
            'commercial_registration' => ['sometimes', 'nullable', 'string', 'max:50'],
            'tax_number'              => ['sometimes', 'nullable', 'string', 'max:50'],
            'logo'                    => ['sometimes', 'nullable', 'string', new MediaExists(type: 'image', model: $provider instanceof Provider ? $provider : null)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name_ar'                 => __('Name in Arabic'),
            'name_en'                 => __('Name in English'),
            'description_ar'          => __('Description in Arabic'),
            'description_en'          => __('Description in English'),
            'contact_phone'           => __('Contact phone'),
            'contact_email'           => __('Contact email'),
            'commercial_registration' => __('Commercial registration number'),
            'tax_number'              => __('Tax number'),
            'logo'                    => __('Logo'),
        ];
    }
}
