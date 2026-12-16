<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Tests;

use App\Models\User;
use App\Support\ProductionChecks;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\SocialLogin\Models\SocialAccount;
use Modules\SocialLogin\Testing\FakeProvider;
use Modules\SocialLogin\Testing\SocialLoginHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What is believed: signature, issuer, audience, expiry, subject, nonce and a verified email. */
final class SocialLoginTokenTest extends TestCase
{
    use RefreshDatabase, SocialLoginHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSocial(['rate-limit.auth_per_minute' => 0]);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badClaims(): array
    {
        return [
            'another app'    => [['aud' => 'someone-else.apps.googleusercontent.com']],
            'another issuer' => [['iss' => 'https://evil.example']],
            'expired'        => [['exp' => 1000]],
            'not valid yet'  => [['nbf' => 4000000000]],
            'no subject'     => [['sub' => '']],
        ];
    }

    #[DataProvider('badClaims')]
    public function test_a_token_with_bad_claims_is_refused(array $claims): void
    {
        $this->signIn('google', $claims)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_TOKEN_INVALID');

        $this->assertNothingCreated();
    }

    public function test_a_token_without_an_expiry_is_refused(): void
    {
        $nonce  = $this->nonce();
        $claims = $this->claims('google', ['nonce' => $nonce]);
        unset($claims['exp']);

        $this->send('google', $this->signer->sign($claims), $nonce)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_TOKEN_INVALID');
    }

    public function test_a_token_signed_by_someone_else_is_refused(): void
    {
        $nonce  = $this->nonce();
        $forged = FakeProvider::make('key-1')->sign($this->claims('google', ['nonce' => $nonce]));

        $this->send('google', $forged, $nonce)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_TOKEN_INVALID');
        $this->assertNothingCreated();
    }

    public function test_an_hmac_token_made_with_the_public_key_is_refused(): void
    {
        $nonce  = $this->nonce();
        $forged = JWT::encode($this->claims('google', ['nonce' => $nonce]), $this->signer->publicPem(), 'HS256', 'key-1');

        $this->send('google', $forged, $nonce)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_TOKEN_INVALID');
    }

    public function test_an_unsigned_token_is_refused(): void
    {
        $nonce = $this->nonce();
        $part  = fn (array $data) => JWT::urlsafeB64Encode((string) json_encode($data));
        $token = $part(['alg' => 'none', 'kid' => 'key-1']).'.'.$part($this->claims('google', ['nonce' => $nonce])).'.';

        $this->send('google', $token, $nonce)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_TOKEN_INVALID');
    }

    public function test_a_google_token_is_not_accepted_as_an_apple_one(): void
    {
        $nonce = $this->nonce();

        $this->send('apple', $this->signer->sign($this->claims('google', ['nonce' => $nonce])), $nonce)->assertStatus(422);
    }

    public function test_a_rotated_key_is_fetched_once_and_made_up_key_ids_do_not_fetch_again(): void
    {
        $this->signIn()->assertOk();
        $this->assertSame(1, $this->keyFetches);

        $this->signer    = FakeProvider::make('key-2');
        $this->published = [$this->signer->jwk()];
        $this->signIn()->assertOk();
        $this->assertSame(2, $this->keyFetches);

        $nonce = $this->nonce();
        $this->send('google', $this->signer->sign($this->claims('google', ['nonce' => $nonce]), kid: 'made-up'), $nonce)->assertStatus(422);
        $this->assertSame(2, $this->keyFetches);
    }

    public function test_a_replayed_nonce_is_refused(): void
    {
        $nonce = $this->nonce();
        $token = $this->signer->sign($this->claims('google', ['nonce' => $nonce]));

        $this->send('google', $token, $nonce)->assertOk();
        $this->send('google', $token, $nonce)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_NONCE_INVALID');
    }

    public function test_a_nonce_is_required_and_must_match_and_come_from_this_server(): void
    {
        $nonce = $this->nonce();

        // no nonce in the token
        $this->send('google', $this->signer->sign($this->claims('google')), $nonce)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_NONCE_INVALID');
        // a nonce in the token, none sent
        $this->send('google', $this->signer->sign($this->claims('google', ['nonce' => $nonce])), null)->assertStatus(422);
        // another one sent
        $this->send('google', $this->signer->sign($this->claims('google', ['nonce' => $nonce])), $this->nonce())->assertStatus(422);
        // one the server never issued
        $this->send('google', $this->signer->sign($this->claims('google', ['nonce' => 'made-by-the-app'])), 'made-by-the-app')->assertStatus(422);

        $this->assertNothingCreated();
    }

    public function test_an_expired_nonce_is_refused(): void
    {
        $nonce = $this->nonce();
        $this->travel(11)->minutes();

        $this->send('google', $this->signer->sign($this->claims('google', ['nonce' => $nonce])), $nonce)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_NONCE_INVALID');
    }

    public function test_a_refused_token_does_not_spend_the_nonce(): void
    {
        $nonce = $this->nonce();

        $this->send('google', $this->signer->sign($this->claims('google', ['nonce' => $nonce, 'aud' => 'other'])), $nonce)->assertStatus(422);
        $this->send('google', $this->signer->sign($this->claims('google', ['nonce' => $nonce])), $nonce)->assertOk();
    }

    public function test_apple_takes_the_hashed_nonce_and_always_needs_one(): void
    {
        $this->signIn('apple')->assertOk();

        config(['social-login.google_nonce' => 'optional']);
        $this->send('apple', $this->signer->sign($this->claims('apple', ['sub' => 'apple-subject-2'])), null)
            ->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_NONCE_INVALID');
    }

    public function test_an_optional_google_nonce_still_lets_a_token_work_only_once(): void
    {
        config(['social-login.google_nonce' => 'optional']);
        $token = $this->signer->sign($this->claims('google'));

        $this->send('google', $token, null)->assertOk();
        $this->send('google', $token, null)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_NONCE_INVALID');
    }

    public function test_an_unverified_or_missing_email_creates_nothing(): void
    {
        $this->signIn('google', ['email_verified' => false])->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_EMAIL_UNVERIFIED');
        $this->signIn('google', ['email' => null])->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_EMAIL_UNVERIFIED');

        $this->assertNothingCreated();
    }

    public function test_a_provider_without_client_ids_or_not_chosen_is_off(): void
    {
        config(['social-login.google.client_ids' => []]);
        $this->signIn('google')->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_PROVIDER_OFF');

        config(['social-login.google.client_ids' => [self::GOOGLE_CLIENT], 'social-login.providers' => 'apple']);
        $this->signIn('google')->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_PROVIDER_OFF');
        $this->signIn('apple')->assertOk();
    }

    public function test_the_public_endpoints_are_rate_limited(): void
    {
        config(['rate-limit.auth_per_minute' => 2]);

        $this->nonce();
        $this->nonce();
        $this->api('POST', '/client/auth/social/nonce')->assertStatus(429);
    }

    public function test_the_production_check_warns_about_a_missing_client_id_and_refuses_a_wrong_option(): void
    {
        config(['social-login.google.client_ids' => []]);
        $this->assertStringContainsString('GOOGLE_CLIENT_IDS', implode(' ', ProductionChecks::warnings()));
        $this->assertStringNotContainsString('CLIENT_IDS', implode(' ', ProductionChecks::problems()));

        config(['social-login.email_match' => 'always']);
        $this->assertStringContainsString('SOCIAL_LOGIN_EMAIL_MATCH', implode(' ', ProductionChecks::problems()));
    }

    private function send(string $provider, string $idToken, ?string $nonce)
    {
        return $this->api('POST', "/client/auth/social/{$provider}", null, array_filter(['id_token' => $idToken, 'nonce' => $nonce]));
    }

    private function assertNothingCreated(): void
    {
        $this->assertSame(0, SocialAccount::query()->count());
        $this->assertSame(0, User::query()->where('email', 'sara@gmail.com')->count());
    }
}
