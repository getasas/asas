<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Controllers\Provider;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Providers\Http\Requests\InviteMemberRequest;
use Modules\Providers\Http\Resources\InviteResource;
use Modules\Providers\Http\Resources\MemberResource;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\MemberService;

/** The team (option members=team): members, invitations, leaving. Routes exist only with the option on. */
class MemberController
{
    public function __construct(private readonly MemberService $members) {}

    public function index(Request $request, Provider $provider): JsonResponse
    {
        return json($provider->members()->with('user')->orderBy('id')->get()->map(fn ($m) => (new MemberResource($m))->resolve($request))->all());
    }

    /** Owner only. Always a lookup inside this provider: an id of another provider's member is a 404. */
    public function destroy(Provider $provider, int $member): JsonResponse
    {
        $this->members->removeMember($provider, $provider->members()->findOrFail($member));

        return json(null, __('Member removed.'));
    }

    public function leave(Request $request, Provider $provider): JsonResponse
    {
        $this->members->leave($provider, $request->user());

        return json(null, __('You left the provider.'));
    }

    public function invites(Request $request, Provider $provider): JsonResponse
    {
        return json($provider->invites()->latest('id')->get()->map(fn ($i) => (new InviteResource($i))->resolve($request))->all());
    }

    /** The plain token is in this response only (and in the ProviderInviteCreated event); it is never stored. */
    public function invite(InviteMemberRequest $request, Provider $provider): JsonResponse
    {
        [$invite, $token] = $this->members->invite($provider, $request->user(), $request->validated('role'), $request->validated('phone'), $request->validated('email'));

        return json(['invite' => (new InviteResource($invite))->resolve($request), 'token' => $token], __('Invitation created.'), 'success', 201);
    }

    public function revoke(Request $request, Provider $provider, int $invite): JsonResponse
    {
        $revoked = $this->members->revoke($provider->invites()->findOrFail($invite));

        return json((new InviteResource($revoked))->resolve($request), __('Invitation revoked.'));
    }
}
