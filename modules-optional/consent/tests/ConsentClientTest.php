<?php

declare(strict_types=1);

namespace Modules\Consent\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Modules\Consent\Models\ConsentAcceptance;
use Modules\Consent\Testing\ConsentHelpers;
use Tests\TestCase;

final class ConsentClientTest extends TestCase
{
    use ConsentHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootConsent();
    }

    public function test_nothing_is_asked_until_something_is_published(): void
    {
        $user = $this->member();

        $this->api('GET', '/client/consent/documents')->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', '/client/consent-probe', $user)->assertOk();
        $this->api('GET', '/client/consent', $user)->assertOk()->assertJsonPath('data.required', false);
    }

    public function test_the_public_list_shows_the_latest_version_of_each_kind(): void
    {
        $this->publish();
        $this->publish();
        $this->publish('terms');

        $this->api('GET', '/client/consent/documents')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.kind', 'privacy')
            ->assertJsonPath('data.0.version', 2)
            ->assertJsonPath('data.0.content', 'The text');
    }

    public function test_a_user_is_blocked_until_they_accept_and_can_still_leave(): void
    {
        $privacy = $this->publish();
        $terms   = $this->publish('terms');
        $user    = $this->member();

        $this->api('GET', '/client/consent-probe', $user)
            ->assertForbidden()
            ->assertJsonPath('data.error_code', 'CONSENT_REQUIRED')
            ->assertJsonCount(2, 'data.documents');
        $this->api('PUT', '/client/profile', $user, ['full_name' => 'New Name'])->assertForbidden();

        $this->api('GET', '/client/profile', $user)->assertOk();
        $this->api('GET', '/client/consent', $user)->assertOk()->assertJsonPath('data.required', true)
            ->assertJsonPath('data.documents.0.accepted', false);

        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$privacy->id]])->assertOk()->assertJsonPath('data.required', true);
        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$terms->id]])->assertOk()->assertJsonPath('data.required', false);

        $this->api('GET', '/client/consent-probe', $user)->assertOk();
    }

    public function test_the_record_is_written_once_and_never_edited(): void
    {
        $document = $this->publish();
        $user     = $this->member();

        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$document->id]], ['User-Agent' => 'first-app', 'Accept-Language' => 'en'])->assertOk();
        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$document->id]], ['User-Agent' => 'second-app'])->assertOk();

        $record = ConsentAcceptance::query()->sole();
        $this->assertSame(['first-app', 'en', 'app', '127.0.0.1'], [$record->user_agent, $record->locale, $record->source, $record->ip]);

        $this->expectException(LogicException::class);
        $record->update(['ip' => '10.0.0.1']);
    }

    public function test_only_a_version_that_asks_blocks_again_and_an_old_one_is_refused(): void
    {
        $first = $this->publish();
        $user  = $this->member();
        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$first->id]])->assertOk();

        $this->publish('privacy', false);
        $this->api('GET', '/client/consent-probe', $user)->assertOk();

        $this->publish('privacy', true);
        $this->api('GET', '/client/consent-probe', $user)->assertForbidden()->assertJsonPath('data.documents.0.version', 3);
        $this->api('POST', '/client/consent/accept', $this->member(), ['consents' => [$first->id]])
            ->assertStatus(409)->assertJsonPath('data.error_code', 'CONSENT_OUTDATED');
        $this->api('POST', '/client/consent/accept', $user, ['consents' => [999999]])
            ->assertStatus(422)->assertJsonPath('data.error_code', 'CONSENT_DOCUMENT_UNKNOWN');
        $this->api('POST', '/client/consent/accept', $user, [])->assertStatus(422);
    }

    public function test_guests_cannot_accept(): void
    {
        $this->api('GET', '/client/consent')->assertUnauthorized();
        $this->api('POST', '/client/consent/accept', null, ['consents' => [1]])->assertUnauthorized();
    }

    public function test_the_guard_option_decides_which_routes_are_blocked(): void
    {
        $this->publish();
        $user = $this->member();

        $this->api('GET', '/provider/consent-probe', $user)->assertOk();

        config(['consent.guard' => 'client-provider']);
        $this->api('GET', '/provider/consent-probe', $user)->assertForbidden();
    }

    public function test_nothing_is_blocked_automatically_when_the_guard_is_off(): void
    {
        config(['consent.guard' => 'off']);
        $this->publish();

        $this->api('GET', '/client/consent-probe', $this->member())->assertOk();
    }
}
