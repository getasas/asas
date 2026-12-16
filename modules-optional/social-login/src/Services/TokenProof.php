<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Services;

use Illuminate\Support\Facades\Log;
use Modules\SocialLogin\Enums\Provider;
use Modules\SocialLogin\Exceptions\SocialLoginException;
use Modules\SocialLogin\Verification\IdTokenVerifier;
use Modules\SocialLogin\Verification\InvalidSocialToken;
use Modules\SocialLogin\Verification\SocialIdentity;

/** A token the app sent, turned into an identity: verified, and used only now. */
class TokenProof
{
    public function __construct(
        private readonly IdTokenVerifier $verifier,
        private readonly NonceStore $nonces,
    ) {}

    /** @throws SocialLoginException */
    public function check(Provider $provider, string $idToken, ?string $nonce, string $purpose, ?int $userId = null): SocialIdentity
    {
        $provider->assertOn();

        try {
            $identity = $this->verifier->verify($provider, $idToken);
        } catch (InvalidSocialToken $e) {
            # The reason, never the token.
            Log::warning('social-login: token refused', ['provider' => $provider->value, 'reason' => $e->getMessage()]);

            throw SocialLoginException::invalidToken();
        }

        $this->nonces->spend($identity, $idToken, $nonce, $purpose, $userId);

        return $identity;
    }
}
