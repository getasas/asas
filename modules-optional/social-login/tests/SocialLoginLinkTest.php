<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\SocialLogin\Models\SocialAccount;
use Modules\SocialLogin\Notifications\SocialAccountLinkedNotification;
use Modules\SocialLogin\Testing\FakeProvider;
use Modules\SocialLogin\Testing\SocialLoginHelpers;
use Tests\TestCase;

/** Linking, unlinking, and what account deletion does, Apple revocation included. */
final class SocialLoginLinkTest extends TestCase
{
    use RefreshDatabase, SocialLoginHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSocial(['rate-limit.auth_per_minute' => 0]);
    }

    public function test_a_user_links_lists_and_unlinks_a_provider(): void
    {
        $user = $this->user();

        $this->link($user)->assertOk()->assertJsonPath('data.items.0.provider', 'google')->assertJsonPath('data.items.0.can_unlink', true)
            ->assertJsonPath('data.available', ['google', 'apple'])->assertJsonMissingPath('data.items.0.subject');
        Notification::assertSentOnDemand(SocialAccountLinkedNotification::class);

        $this->signIn()->assertOk()->assertJsonPath('data.id', $user->id);
        $this->api('GET', '/client/profile/social', $user)->assertOk()->assertJsonCount(1, 'data.items');
        $this->api('DELETE', '/client/profile/social/google', $user)->assertOk()->assertJsonCount(0, 'data.items');
        $this->api('DELETE', '/client/profile/social/google', $user)->assertStatus(404)->assertJsonPath('data.error_code', 'SOCIAL_NOT_LINKED');
    }

    public function test_linking_needs_the_password_of_an_account_that_has_one(): void
    {
        $user = $this->user();

        $this->link($user, body: ['password' => 'wrong-pass-1'])->assertStatus(422);
        $this->link($user, body: ['password' => null])->assertStatus(422);

        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_the_endpoints_need_a_signed_in_user(): void
    {
        $this->api('GET', '/client/profile/social')->assertStatus(401);
        $this->api('POST', '/client/profile/social/google')->assertStatus(401);
        $this->api('DELETE', '/client/profile/social/google')->assertStatus(401);
    }

    public function test_a_linking_nonce_is_for_this_user_and_for_linking_only(): void
    {
        $user  = $this->user();
        $other = $this->user(['email' => 'other@gmail.com']);
        $send  = fn (string $nonce) => $this->api('POST', '/client/profile/social/google', $user, [
            'id_token' => $this->signer->sign($this->claims('google', ['nonce' => $nonce])), 'nonce' => $nonce, 'password' => 'secret-pass-1',
        ]);

        $send($this->nonce($other))->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_NONCE_INVALID');
        $send($this->nonce())->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_NONCE_INVALID');
    }

    public function test_one_provider_account_belongs_to_one_user_and_a_user_links_a_provider_once(): void
    {
        $user  = $this->user();
        $other = $this->user(['email' => 'other@gmail.com']);
        $this->link($user)->assertOk();

        $this->link($other)->assertStatus(409)->assertJsonPath('data.error_code', 'SOCIAL_LINKED_ELSEWHERE');
        $this->link($user, claims: ['sub' => 'google-subject-2'])->assertStatus(409)->assertJsonPath('data.error_code', 'SOCIAL_PROVIDER_ALREADY_LINKED');
    }

    public function test_the_last_way_to_sign_in_cannot_be_unlinked(): void
    {
        $id   = $this->signIn()->assertOk()->json('data.id');
        $user = User::query()->findOrFail($id);
        config(['identity.login_field' => 'phone']);

        $this->api('GET', '/client/profile/social', $user)->assertOk()->assertJsonPath('data.items.0.can_unlink', false);
        $this->api('DELETE', '/client/profile/social/google', $user)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_LAST_SIGN_IN');
        $this->assertSame(1, SocialAccount::query()->count());

        // a verified email the app accepts can receive a reset code, so the link may go
        config(['identity.login_field' => 'both']);
        $this->api('DELETE', '/client/profile/social/google', $user)->assertOk();
    }

    public function test_apples_private_relay_address_is_not_a_way_in_without_a_password(): void
    {
        $id   = $this->signIn('apple', ['email' => 'abc123@privaterelay.appleid.com'])->assertOk()->json('data.id');
        $user = User::query()->findOrFail($id);

        $this->api('DELETE', '/client/profile/social/apple', $user)->assertStatus(422)->assertJsonPath('data.error_code', 'SOCIAL_LAST_SIGN_IN');

        $this->link($user, claims: ['sub' => 'google-9'], body: ['password' => null])->assertOk();
        $this->api('DELETE', '/client/profile/social/apple', $user)->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_deleting_the_account_removes_its_links(): void
    {
        $id = $this->signIn()->assertOk()->json('data.id');

        $this->api('DELETE', '/client/profile', User::query()->findOrFail($id), ['confirm' => true])->assertOk();

        $this->assertSame(0, SocialAccount::query()->count());
        // and the same provider account starts again as a new user
        $this->assertNotSame($id, $this->signIn()->assertOk()->json('data.id'));
    }

    public function test_the_apple_token_is_stored_encrypted_and_revoked_on_deletion(): void
    {
        config([
            'social-login.apple.team_id'     => 'TEAM123456',
            'social-login.apple.key_id'      => 'KEY1234567',
            'social-login.apple.private_key' => FakeProvider::appleKeyPem(),
        ]);

        $this->signIn('apple')->assertStatus(422);
        $id = $this->signIn('apple', body: ['authorization_code' => 'one-time-code'])->assertOk()->json('data.id');

        $this->assertSame('apple-refresh-1', SocialAccount::query()->firstOrFail()->refresh_token);
        $this->assertNotSame('apple-refresh-1', DB::table('social_accounts')->value('refresh_token'));
        $this->assertSame('one-time-code', $this->appleCalls[0]['code']);
        $this->assertSame(self::APPLE_CLIENT, $this->appleCalls[0]['client_id']);

        $this->api('DELETE', '/client/profile', User::query()->findOrFail($id), ['confirm' => true])->assertOk();

        $revoke = end($this->appleCalls);
        $this->assertStringContainsString('/auth/revoke', $revoke['url']);
        $this->assertSame('apple-refresh-1', $revoke['token']);
    }
}
