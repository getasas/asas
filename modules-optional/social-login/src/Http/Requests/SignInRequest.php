<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Modules\SocialLogin\Enums\Provider;
use Modules\SocialLogin\Services\AppleTokens;

class SignInRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        return $this->tokenRules() + [
            # Apple gives the name to the app on the first sign-in only.
            'name'         => ['nullable', 'string', 'max:100'],
            'device_id'    => ['nullable', 'string', 'max:255'],
            'device_token' => ['nullable', 'string', 'max:500'],
            'device_type'  => ['nullable', 'in:ios,android,web'],
        ];
    }

    /** @return array<string, list<mixed>> */
    protected function tokenRules(): array
    {
        $provider = $this->route('provider');
        $apple    = ($provider instanceof Provider ? $provider : Provider::tryFrom((string) $provider)) === Provider::Apple;

        return [
            'id_token' => ['required', 'string', 'max:8192'],
            'nonce'    => ['nullable', 'string', 'max:128'],
            # Needed to revoke at account deletion, so it cannot be left out once the Apple key is set.
            'authorization_code' => [$apple && app(AppleTokens::class)->isConfigured() ? 'required' : 'nullable', 'string', 'max:1024'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id_token'           => __('Sign-in token'),
            'nonce'              => __('Nonce'),
            'authorization_code' => __('Authorization code'),
            'name'               => __('Full Name'),
            'device_token'       => __('Device Token'),
            'device_type'        => __('Device Type'),
        ];
    }
}
