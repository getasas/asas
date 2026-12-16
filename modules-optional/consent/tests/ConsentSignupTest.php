<?php

declare(strict_types=1);

namespace Modules\Consent\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Consent\Models\ConsentAcceptance;
use Modules\Consent\Testing\ConsentHelpers;
use Tests\TestCase;

/** Sign-up through identity's routes, and account deletion. */
final class ConsentSignupTest extends TestCase
{
    use ConsentHelpers, RefreshDatabase;

    private const CODE = '123456';

    private const EMAIL = 'new@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootConsent();
        $this->seed();
        config(['verification.fixed_code' => self::CODE, 'identity.login_field' => 'email', 'identity.registration' => 'open']);
    }

    private function register(array $extra = [])
    {
        return $this->api('POST', '/client/auth/register', null, $extra + [
            'full_name'             => 'New User',
            'email'                 => self::EMAIL,
            'password'              => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ]);
    }

    private function verify(string $token, array $extra = [])
    {
        return $this->api('POST', '/client/auth/verify', null, $extra + ['login' => self::EMAIL, 'code' => self::CODE, 'token' => $token], ['User-Agent' => 'signup-app']);
    }

    public function test_register_needs_the_versions_and_verify_records_them(): void
    {
        $privacy = $this->publish();
        $terms   = $this->publish('terms');
        $ids     = [$privacy->id, $terms->id];

        $this->register()->assertStatus(422)->assertJsonPath('data.error_code', 'CONSENT_REQUIRED')->assertJsonCount(2, 'data.documents');
        $this->register(['consents' => [$privacy->id]])->assertStatus(422)->assertJsonPath('data.documents.0.kind', 'terms');

        $token = $this->register(['consents' => $ids])->assertCreated()->json('data.verification_token');
        $this->assertSame(0, ConsentAcceptance::query()->count());

        $this->verify($token, ['consents' => $ids])->assertOk();

        $user = User::query()->where('email', self::EMAIL)->firstOrFail();
        $this->assertSame(2, ConsentAcceptance::query()->where(['user_id' => $user->id, 'source' => 'signup', 'user_agent' => 'signup-app'])->count());
        $this->api('GET', '/client/consent-probe', $user)->assertOk();
    }

    public function test_a_verify_without_the_versions_still_creates_the_account_and_the_gate_asks(): void
    {
        $document = $this->publish();

        $token = $this->register(['consents' => [$document->id]])->json('data.verification_token');
        $this->verify($token)->assertOk();

        $this->assertSame(0, ConsentAcceptance::query()->count());
        $this->api('GET', '/client/consent-probe', User::query()->where('email', self::EMAIL)->firstOrFail())->assertForbidden();
    }

    public function test_register_asks_nothing_when_signup_is_off_or_nothing_is_published(): void
    {
        $this->register()->assertCreated();

        config(['consent.signup' => 'off']);
        $this->publish();
        $this->register(['email' => 'other@example.test'])->assertCreated();
    }

    public function test_deleting_the_account_keeps_the_record_without_ip_and_device(): void
    {
        $document = $this->publish();
        $user     = $this->member();
        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$document->id]], ['User-Agent' => 'app'])->assertOk();

        $this->api('DELETE', '/client/profile', $user, ['password' => 'secret-pass-1'])->assertOk();

        $record = ConsentAcceptance::query()->sole();
        $this->assertSame([$user->id, 1, null, null], [(int) $record->user_id, $record->number, $record->ip, $record->user_agent]);
    }

    public function test_on_delete_keep_leaves_the_record_whole(): void
    {
        config(['consent.on_delete' => 'keep']);
        $document = $this->publish();
        $user     = $this->member();
        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$document->id]], ['User-Agent' => 'app'])->assertOk();

        $this->api('DELETE', '/client/profile', $user, ['password' => 'secret-pass-1'])->assertOk();

        $this->assertSame('app', ConsentAcceptance::query()->sole()->user_agent);
    }
}
