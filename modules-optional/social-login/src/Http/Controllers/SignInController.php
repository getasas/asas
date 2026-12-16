<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\SocialLogin\Enums\Provider;
use Modules\SocialLogin\Http\Requests\SignInRequest;
use Modules\SocialLogin\Models\SocialNonce;
use Modules\SocialLogin\Services\NonceStore;
use Modules\SocialLogin\Services\SocialSignIn;

/** Public: a nonce, then the provider's token. */
class SignInController extends Controller
{
    public function nonce(NonceStore $nonces): JsonResponse
    {
        return json($nonces->issue(SocialNonce::SIGN_IN));
    }

    public function store(SignInRequest $request, Provider $provider, SocialSignIn $signIn): JsonResponse
    {
        return $signIn->signIn($provider, $request->validated());
    }
}
