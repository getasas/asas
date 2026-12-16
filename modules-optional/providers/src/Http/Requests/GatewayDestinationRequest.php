<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GatewayDestinationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // rbac.auto on the admin route
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['gateway_destination_id' => ['present', 'nullable', 'string', 'max:191']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'gateway_destination_id' => __('Gateway destination'),
        ];
    }
}
