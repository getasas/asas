<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Controllers\Provider;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Providers\Http\Requests\ProviderProfileRequest;
use Modules\Providers\Http\Resources\ProviderResource;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderService;

class ProfileController
{
    public function __construct(private readonly ProviderService $providers) {}

    public function show(Request $request, Provider $provider): JsonResponse
    {
        return json($this->present($request, $provider));
    }

    /** Free fields apply now; identity-like fields wait for an admin (`pending_change`). */
    public function update(ProviderProfileRequest $request, Provider $provider): JsonResponse
    {
        $result = $this->providers->updateProfile($provider, $request->user(), $request->validated());

        return json($this->present($request, $provider->refresh()), $result['pending'] === null ? __('Profile updated.') : __('Saved. Some changes wait for approval.'));
    }

    /** After a rejection: ask again for the same pending application. */
    public function resubmit(Request $request, Provider $provider): JsonResponse
    {
        $this->providers->resubmit($provider, $request->user());

        return json($this->present($request, $provider), __('Your application was sent again.'));
    }

    /** Owner only (ability provider.close). Final. */
    public function close(Request $request, Provider $provider): JsonResponse
    {
        $this->providers->close($provider);

        return json($this->present($request, $provider->refresh()), __('The provider was closed.'));
    }

    /** @return array<string, mixed> */
    private function present(Request $request, Provider $provider): array
    {
        return (new ProviderResource($provider))->role($request->attributes->get('provider_member')?->role)->withWorkflow()->resolve($request);
    }
}
