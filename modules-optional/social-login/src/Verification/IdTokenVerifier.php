<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Verification;

use Firebase\JWT\JWT;
use Modules\SocialLogin\Enums\Provider;
use Modules\Verification\Support\ContactNormalizer;
use Throwable;

/**
 * The only place a provider's ID token is believed: RS256 signature against the provider's published keys,
 * then issuer, audience, expiry and subject. The nonce is read here and checked by NonceStore.
 */
class IdTokenVerifier
{
    /** Google and Apple sign with RS256. Nothing else is accepted, so a token cannot pick a weaker check. */
    private const ALGORITHM = 'RS256';

    public function __construct(private readonly SigningKeys $keys) {}

    /** @throws InvalidSocialToken */
    public function verify(Provider $provider, string $idToken): SocialIdentity
    {
        $clientIds = $provider->clientIds();

        if ($clientIds === []) {
            throw new InvalidSocialToken('No client id is configured.');
        }

        $claims = $this->decode($provider, $idToken);

        if (! in_array($claims['iss'] ?? null, (array) config("social-login.{$provider->value}.issuers"), true)) {
            throw new InvalidSocialToken('Unexpected issuer.');
        }

        $audience = array_values(array_intersect(array_filter((array) ($claims['aud'] ?? []), 'is_string'), $clientIds));

        if ($audience === []) {
            throw new InvalidSocialToken('The token was issued for another app.');
        }

        # JWT::decode() checks `exp` only when it is there.
        if (! isset($claims['exp']) || ! is_numeric($claims['exp'])) {
            throw new InvalidSocialToken('The token has no expiry.');
        }

        $subject = $claims['sub'] ?? null;

        if (! is_string($subject) || $subject === '' || strlen($subject) > 255) {
            throw new InvalidSocialToken('The token names no subject.');
        }

        $email = is_string($claims['email'] ?? null) ? ContactNormalizer::email($claims['email']) : '';

        return new SocialIdentity(
            provider: $provider,
            subject: $subject,
            email: $email === '' ? null : $email,
            # Apple sends the string "true", Google a boolean.
            emailVerified: filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            hostedDomain: is_string($claims['hd'] ?? null) && $claims['hd']   !== '' ? $claims['hd'] : null,
            name: is_string($claims['name'] ?? null)       && trim($claims['name']) !== '' ? mb_substr(trim($claims['name']), 0, 100) : null,
            audience: $audience[0],
            nonce: is_string($claims['nonce'] ?? null) && $claims['nonce'] !== '' ? $claims['nonce'] : null,
            expiresAt: (int) $claims['exp'],
        );
    }

    /** @return array<string, mixed> */
    private function decode(Provider $provider, string $idToken): array
    {
        $parts = explode('.', $idToken);

        if (count($parts) !== 3) {
            throw new InvalidSocialToken('Malformed token.');
        }

        $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true);

        if (! is_array($header) || ($header['alg'] ?? null) !== self::ALGORITHM) {
            throw new InvalidSocialToken('Unsupported signing algorithm.');
        }

        $kid = $header['kid'] ?? null;

        if (! is_string($kid) || $kid === '') {
            throw new InvalidSocialToken('The token names no signing key.');
        }

        $keys = $this->keys->for($provider, $kid);

        # A static of the library: put back, so the leeway does not leak into other JWT checks.
        $leeway      = JWT::$leeway;
        JWT::$leeway = (int) config('social-login.leeway', 60);

        try {
            return (array) json_decode((string) json_encode(JWT::decode($idToken, $keys)), true);
        } catch (Throwable $e) {
            throw new InvalidSocialToken($e->getMessage(), previous: $e);
        } finally {
            JWT::$leeway = $leeway;
        }
    }
}
