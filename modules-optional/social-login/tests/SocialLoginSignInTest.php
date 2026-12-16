<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Tests;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\SocialLogin\Models\SocialAccount;
use Modules\SocialLogin\Notifications\SocialAccountLinkedNotification;
use Modules\SocialLogin\Testing\SocialLoginHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Who a verified token signs in: a new client, the linked user, or nobody. */
final class SocialLoginSignInTest extends TestCase
{
    use RefreshDatabase, SocialLoginHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSocial(['rate-limit.auth_per_minute' => 0]);
    }

    public function test_a_first_sign_in_creates_a_client_and_answers_like_identity(): void
    {
        $token = $this->signIn()->assertOk()
            ->assertJsonPath('data.email', 'sara@gmail.com')->assertJsonPath('data.name', 'Sara Ali')
            ->assertJsonPath('data.is_verified', true)->assertJsonPath('data.phone', null)
            ->json('data.token');

        $user = User::query()->where('email', 'sara@gmail.com')->firstOrFail();
        $this->assertSame(UserType::CLIENT->value, $user->user_type);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);

        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');
        $this->withToken($token)->getJson('/api/v1/client/profile')->assertOk()->assertJsonPath('data.email', 'sara@gmail.com');
    }

    public function test_the_next_sign_in_finds_the_user_by_subject_not_email(): void
    {
        $first = $this->signIn()->assertOk()->json('data.id');

        $this->signIn('google', ['email' => 'new-address@gmail.com'])->assertOk()->assertJsonPath('data.id', $first)->assertJsonPath('data.email', 'sara@gmail.com');

        $this->assertSame(1, SocialAccount::query()->count());
    }

    public function test_apples_name_comes_from_the_app(): void
    {
        $this->signIn('apple', body: ['name' => 'Sara from the app'])->assertOk()->assertJsonPath('data.name', 'Sara from the app');
    }

    public function test_sign_up_works_when_the_app_signs_in_by_phone(): void
    {
        config(['identity.login_field' => 'phone']);

        $this->signIn()->assertOk();
    }

    public function test_closed_registration_creates_nobody_but_linked_users_still_sign_in(): void
    {
        $this->signIn()->assertOk();
        config(['identity.registration' => 'closed']);

        $this->signIn()->assertOk();
        $this->signIn('google', ['sub' => 'other', 'email' => 'new@gmail.com'])->assertStatus(403)->assertJsonPath('data.error_code', 'SOCIAL_REGISTRATION_CLOSED');
        $this->assertSame(0, User::query()->where('email', 'new@gmail.com')->count());
    }

    public function test_an_email_that_has_an_account_is_refused_by_default(): void
    {
        $this->user();

        $this->signIn()->assertStatus(409)->assertJsonPath('data.error_code', 'SOCIAL_LINK_REQUIRED');
        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_link_mode_links_when_both_sides_verified_the_email_and_tells_the_user(): void
    {
        config(['social-login.email_match' => 'link']);
        $user = $this->user();

        $this->signIn()->assertOk()->assertJsonPath('data.id', $user->id);

        $this->assertSame($user->id, SocialAccount::query()->firstOrFail()->user_id);
        $this->assertNotNull($user->fresh()->password);
        Notification::assertSentOnDemand(SocialAccountLinkedNotification::class);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function notLinkable(): array
    {
        return [
            'the account never verified the email' => [['email_verified_at' => null], []],
            'an admin'                             => [['user_type' => 'supervisor'], []],
            'a banned account'                     => [['is_ban' => true], []],
            'a switched off account'               => [['is_active' => false], []],
            'google does not run the mailbox'      => [['email' => 'sara@company.test'], ['email' => 'sara@company.test']],
        ];
    }

    #[DataProvider('notLinkable')]
    public function test_link_mode_never_hands_over_an_account_it_cannot_be_sure_of(array $account, array $claims): void
    {
        config(['social-login.email_match' => 'link']);
        $this->user($account);

        $this->signIn('google', $claims)->assertStatus(409)->assertJsonPath('data.error_code', 'SOCIAL_LINK_REQUIRED');
        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_link_mode_trusts_a_google_workspace_domain(): void
    {
        config(['social-login.email_match' => 'link']);
        $user = $this->user(['email' => 'sara@company.test']);

        $this->signIn('google', ['email' => 'sara@company.test', 'hd' => 'company.test'])->assertOk()->assertJsonPath('data.id', $user->id);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function blocked(): array
    {
        return [
            'banned'       => [['is_ban' => true], 'SOCIAL_BANNED'],
            'switched off' => [['is_active' => false], 'SOCIAL_DEACTIVATED'],
            'made admin'   => [['user_type' => 'supervisor'], 'SOCIAL_ADMIN_PASSWORD'],
        ];
    }

    #[DataProvider('blocked')]
    public function test_every_sign_in_checks_the_linked_user_again(array $change, string $code): void
    {
        $id = $this->signIn()->assertOk()->json('data.id');
        User::query()->findOrFail($id)->forceFill($change)->save();

        $this->signIn()->assertStatus(403)->assertJsonPath('data.error_code', $code)->assertJsonMissingPath('data.token');
    }

    public function test_a_deleted_user_is_not_created_again_over_its_link(): void
    {
        $id = $this->signIn()->assertOk()->json('data.id');
        User::query()->findOrFail($id)->delete();

        $this->signIn()->assertStatus(403)->assertJsonPath('data.error_code', 'SOCIAL_ACCOUNT_UNAVAILABLE');
    }
}
