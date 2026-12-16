<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Testing;

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * For social-login tests in a TestCase with RefreshDatabase. Call bootSocial() in setUp(). Tokens are really
 * signed and really verified: only the providers' endpoints are faked.
 */
trait SocialLoginHelpers
{
    protected const GOOGLE_CLIENT = 'test-ios.apps.googleusercontent.com';

    protected const APPLE_CLIENT = 'com.example.app';

    protected FakeProvider $signer;

    /** @var list<array<string, string>> the keys both providers publish */
    protected array $published = [];

    protected int $keyFetches = 0;

    /** @var list<array<string, mixed>> what reached Apple's token and revoke endpoints */
    protected array $appleCalls = [];

    protected function bootSocial(array $config = []): void
    {
        $this->requiresIdentity();

        Cache::flush();
        Notification::fake();

        # The template pins the options in phpunit.xml; client ids and keys are never pinned.
        config([
            'identity.login_field'           => 'both',
            'identity.registration'          => 'open',
            'social-login.providers'         => 'both',
            'social-login.email_match'       => 'refuse',
            'social-login.google_nonce'      => 'required',
            'social-login.google.client_ids' => [self::GOOGLE_CLIENT, 'test-web.apps.googleusercontent.com'],
            'social-login.apple.client_ids'  => [self::APPLE_CLIENT],
            'social-login.apple.team_id'     => null,
            'social-login.apple.key_id'      => null,
            'social-login.apple.private_key' => null,
            ...$config,
        ]);

        $this->signer    = FakeProvider::make('key-1');
        $this->published = [$this->signer->jwk()];

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/auth/token') || str_contains($request->url(), '/auth/revoke')) {
                $this->appleCalls[] = ['url' => $request->url()] + $request->data();

                return Http::response(['refresh_token' => 'apple-refresh-1']);
            }

            $this->keyFetches++;

            return Http::response(['keys' => $this->published]);
        });
    }

    /** @param  array<string, mixed>  $over  claims to replace; null removes one */
    protected function claims(string $provider, array $over = []): array
    {
        $claims = $over + [
            'iss'            => $provider === 'apple' ? 'https://appleid.apple.com' : 'https://accounts.google.com',
            'aud'            => $provider === 'apple' ? self::APPLE_CLIENT : self::GOOGLE_CLIENT,
            'sub'            => $provider.'-subject-1',
            'email'          => 'sara@gmail.com',
            'email_verified' => $provider === 'apple' ? 'true' : true,
            'name'           => $provider === 'apple' ? null : 'Sara Ali',
            'iat'            => time(),
            'exp'            => time() + 600,
        ];

        return array_filter($claims, fn ($v) => $v !== null);
    }

    protected function nonce(?User $as = null): string
    {
        $path = $as ? '/client/profile/social/nonce' : '/client/auth/social/nonce';

        return $this->api('POST', $path, $as)->assertOk()->json('data.nonce');
    }

    /**
     * A sign-in as an app does it: a nonce, a token that carries it, both sent.
     *
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $body
     */
    protected function signIn(string $provider = 'google', array $claims = [], array $body = []): TestResponse
    {
        $nonce = $this->nonce();

        # Apple's SDK is given the SHA-256 of the nonce, Google's the value.
        $claims += ['nonce' => $provider === 'apple' ? hash('sha256', $nonce) : $nonce];

        return $this->api('POST', "/client/auth/social/{$provider}", null, $body + [
            'id_token' => $this->signer->sign($this->claims($provider, $claims)),
            'nonce'    => $nonce,
        ]);
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $body
     */
    protected function link(User $user, string $provider = 'google', array $claims = [], array $body = []): TestResponse
    {
        $nonce = $this->nonce($user);
        $claims += ['nonce' => $provider === 'apple' ? hash('sha256', $nonce) : $nonce];

        return $this->api('POST', "/client/profile/social/{$provider}", $user, $body + [
            'id_token' => $this->signer->sign($this->claims($provider, $claims)),
            'nonce'    => $nonce,
            'password' => 'secret-pass-1',
        ]);
    }

    protected function api(string $method, string $path, ?User $as = null, array $data = []): TestResponse
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as->fresh())) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data);
    }

    /** @param  array<string, mixed>  $over */
    protected function user(array $over = []): User
    {
        $user = new User;
        $user->forceFill($over + [
            'full_name' => 'Sara', 'email' => 'sara@gmail.com', 'email_verified_at' => now(),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ])->save();

        return $user;
    }
}
