<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Services;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Apple's two token endpoints (App Store Review Guideline 5.1.1(v)): an app with Sign in with Apple must revoke
 * the user's Apple tokens when the account is deleted. At sign-in the app's one-time authorization code is
 * traded for a refresh token; deletion and unlinking hand that token back. Both calls authenticate with a short
 * secret signed with the project's "Sign in with Apple" key.
 */
class AppleTokens
{
    public function isConfigured(): bool
    {
        return filled(config('social-login.apple.team_id'))
            && filled(config('social-login.apple.key_id'))
            && filled(config('social-login.apple.private_key'));
    }

    /**
     * The refresh token behind an authorization code, or null when Apple or the key refuses: the sign-in goes
     * on, and the log says this account cannot be revoked. A code works once, for five minutes, and only for the
     * client id (the token's audience) it was given to.
     */
    public function exchange(string $code, string $clientId): ?string
    {
        try {
            $response = Http::asForm()->timeout(10)->post((string) config('social-login.apple.token_url'), [
                'client_id'     => $clientId,
                'client_secret' => $this->clientSecret($clientId),
                'code'          => $code,
                'grant_type'    => 'authorization_code',
            ]);

            $token = $response->successful() ? $response->json('refresh_token') : null;
        } catch (Throwable $e) {
            Log::warning('social-login: Apple code exchange failed', ['reason' => $e->getMessage()]);

            return null;
        }

        if (! is_string($token) || $token === '') {
            Log::warning('social-login: Apple refused the authorization code', ['status' => $response->status()]);

            return null;
        }

        return $token;
    }

    /** @throws RuntimeException when Apple does not confirm */
    public function revoke(string $refreshToken, string $clientId): void
    {
        $response = Http::asForm()->timeout(10)->post((string) config('social-login.apple.revoke_url'), [
            'client_id'       => $clientId,
            'client_secret'   => $this->clientSecret($clientId),
            'token'           => $refreshToken,
            'token_type_hint' => 'refresh_token',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException("Apple refused the revocation ({$response->status()}).");
        }
    }

    private function clientSecret(string $clientId): string
    {
        return JWT::encode([
            'iss' => config('social-login.apple.team_id'),
            'iat' => time(),
            'exp' => time() + 300,
            'aud' => 'https://appleid.apple.com',
            'sub' => $clientId,
        ], $this->privateKey(), 'ES256', (string) config('social-login.apple.key_id'));
    }

    /** The .p8 contents, given inline (with `\n` for new lines, as .env needs) or as a file path. */
    private function privateKey(): string
    {
        $value = (string) config('social-login.apple.private_key');

        if (! str_contains($value, 'BEGIN') && is_file($value)) {
            return (string) file_get_contents($value);
        }

        return str_replace('\n', "\n", $value);
    }
}
