<?php

declare(strict_types=1);

namespace Modules\Providers\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Providers\Http\Requests\AcceptInviteRequest;
use Modules\Providers\Http\Resources\InviteResource;
use Modules\Providers\Services\MemberService;

/** The invitee's side: the invitations meant for the user's verified phone or email, and accepting one. */
class InviteController
{
    public function __construct(private readonly MemberService $members) {}

    public function index(Request $request): JsonResponse
    {
        $invites = $this->members->invitesFor($request->user())->orderBy('id')->get();

        return json($invites->map(fn ($invite) => (new InviteResource($invite))->resolve($request))->all());
    }

    /** From the link: the token is the secret, the verified identifier is the proof. */
    public function acceptToken(AcceptInviteRequest $request): JsonResponse
    {
        $member = $this->members->acceptByToken($request->user(), (string) $request->validated('token'));

        return json(['provider_id' => $member->provider_id, 'role' => $member->role], __('You joined the provider.'));
    }

    /** From the in-app list. */
    public function accept(Request $request, int $invite): JsonResponse
    {
        $member = $this->members->acceptById($request->user(), $invite);

        return json(['provider_id' => $member->provider_id, 'role' => $member->role], __('You joined the provider.'));
    }
}
