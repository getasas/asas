<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\SocialLogin\Enums\Provider;
use Modules\SocialLogin\Http\Requests\LinkRequest;
use Modules\SocialLogin\Models\SocialAccount;
use Modules\SocialLogin\Models\SocialNonce;
use Modules\SocialLogin\Services\NonceStore;
use Modules\SocialLogin\Services\SocialLinks;

/** The signed-in user's own provider accounts. */
class AccountController extends Controller
{
    public function __construct(private readonly SocialLinks $links) {}

    public function index(Request $request): JsonResponse
    {
        return json($this->list($request->user()));
    }

    /** A nonce for linking: it works for this user only, and not for signing in. */
    public function nonce(Request $request, NonceStore $nonces): JsonResponse
    {
        return json($nonces->issue(SocialNonce::LINK, $request->user()->id));
    }

    public function store(LinkRequest $request, Provider $provider): JsonResponse
    {
        $this->links->link($request->user(), $provider, $request->validated());

        return json($this->list($request->user()), __(':provider was linked to your account.', ['provider' => $provider->label()]));
    }

    public function destroy(Request $request, Provider $provider): JsonResponse
    {
        $this->links->unlink($request->user(), $provider);

        return json($this->list($request->user()), __(':provider was unlinked from your account.', ['provider' => $provider->label()]));
    }

    /** @return array{items: list<array<string, mixed>>, available: list<string>} */
    private function list(User $user): array
    {
        $user = $user->fresh();

        return [
            'items' => $this->links->of($user)->map(fn (SocialAccount $a) => [
                'provider'     => $a->provider->value,
                'email'        => $a->email,
                'linked_at'    => $a->created_at?->toIso8601String(),
                'last_used_at' => $a->last_used_at?->toIso8601String(),
                'can_unlink'   => $this->links->hasAnotherWayIn($user, $a),
            ])->values()->all(),
            'available' => Provider::on(),
        ];
    }
}
