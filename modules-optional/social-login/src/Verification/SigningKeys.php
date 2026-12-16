<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Verification;

use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\SocialLogin\Enums\Provider;
use Throwable;

/**
 * A provider's published signing keys (JWKS), cached.
 *
 * A key id the cache does not hold means the provider rotated: the keys are fetched again, at most once a
 * minute, so tokens with made-up key ids do not become a stream of requests to the provider. While the
 * provider is down the keys it last served still verify.
 */
class SigningKeys
{
    /** @return array<string, Key> key id => key */
    public function for(Provider $provider, string $kid): array
    {
        $keys = $this->parse($this->keySet($provider));

        if (! isset($keys[$kid]) && Cache::add("social-login:jwks:{$provider->value}:refetched", true, 60)) {
            $keys = $this->parse($this->keySet($provider, fresh: true));
        }

        return $keys;
    }

    /** @return array<string, mixed> */
    private function keySet(Provider $provider, bool $fresh = false): array
    {
        $cacheKey = "social-login:jwks:{$provider->value}";
        $jwks     = $fresh ? null : Cache::get($cacheKey);

        if (is_array($jwks)) {
            return $jwks;
        }

        try {
            $jwks = $this->fetch((string) config("social-login.{$provider->value}.jwks_url"));
        } catch (InvalidSocialToken $e) {
            return Cache::get("{$cacheKey}:last-good") ?? throw $e;
        }

        Cache::put($cacheKey, $jwks, (int) config('social-login.jwks_cache_seconds', 3600));
        Cache::forever("{$cacheKey}:last-good", $jwks);

        return $jwks;
    }

    /** @return array<string, mixed> */
    private function fetch(string $url): array
    {
        try {
            $response = Http::timeout(5)->acceptJson()->get($url);
        } catch (Throwable $e) {
            throw new InvalidSocialToken("The signing keys could not be fetched from {$url}.", previous: $e);
        }

        if (! $response->successful() || ! is_array($response->json('keys'))) {
            throw new InvalidSocialToken("The signing keys could not be fetched from {$url}.");
        }

        return $response->json();
    }

    /**
     * @param  array<string, mixed>  $jwks
     * @return array<string, Key>
     */
    private function parse(array $jwks): array
    {
        try {
            return JWK::parseKeySet($jwks, 'RS256');
        } catch (Throwable $e) {
            throw new InvalidSocialToken('The signing keys are unreadable: '.$e->getMessage(), previous: $e);
        }
    }
}
