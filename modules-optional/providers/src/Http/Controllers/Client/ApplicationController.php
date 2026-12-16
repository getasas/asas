<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Providers\Http\Requests\ProviderProfileRequest;
use Modules\Providers\Http\Resources\ProviderResource;
use Modules\Providers\Models\ProviderMember;
use Modules\Providers\Services\ProviderService;

/** A client becomes a provider (an application an admin approves) and lists the providers they belong to. */
class ApplicationController
{
    public function __construct(private readonly ProviderService $providers) {}

    public function store(ProviderProfileRequest $request): JsonResponse
    {
        $provider = $this->providers->apply($request->user(), $request->validated());

        return json(
            (new ProviderResource($provider))->role(ProviderMember::OWNER)->withWorkflow()->resolve($request),
            __('Your application was sent and waits for approval.'),
            'success',
            201,
        );
    }

    /** Every provider the user is a member of, with their role (a user may be a client and a member of several). */
    public function index(Request $request): JsonResponse
    {
        $memberships = ProviderMember::query()->with('provider')->where('user_id', $request->user()->getKey())->orderBy('id')->get();

        return json($memberships->map(fn (ProviderMember $m) => (new ProviderResource($m->provider))->role($m->role)->resolve($request))->all());
    }
}
