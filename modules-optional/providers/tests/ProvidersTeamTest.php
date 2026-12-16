<?php

declare(strict_types=1);

namespace Modules\Providers\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Providers\Events\ProviderInviteCreated;
use Modules\Providers\Models\ProviderInvite;
use Modules\Providers\Models\ProviderMember;
use Modules\Providers\Testing\ProvidersHelpers;
use Tests\TestCase;

final class ProvidersTeamTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootProviders();
    }

    private function teamOn(): void
    {
        if (config('providers.members') !== 'team') {
            $this->markTestSkipped('Routes are registered at boot: run with PROVIDERS_MEMBERS=team.');
        }
    }

    public function test_with_owner_only_the_team_routes_do_not_exist_and_the_service_refuses(): void
    {
        if (config('providers.members') === 'team') {
            $this->markTestSkipped('This project was installed with members=team.');
        }

        $owner    = $this->client();
        $provider = $this->activeProvider($owner);

        $this->api('GET', "/provider/{$provider->id}/members", $owner)->assertNotFound();
        $this->api('POST', "/provider/{$provider->id}/invites", $owner, ['role' => 'staff', 'email' => 'a@b.test'])->assertStatus(404);
    }

    public function test_the_owner_invites_by_email_and_only_a_hash_is_stored(): void
    {
        $this->teamOn();
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        Event::fake([ProviderInviteCreated::class]);

        $res = $this->api('POST', "/provider/{$provider->id}/invites", $owner, ['role' => 'staff', 'email' => 'Staff@Example.test'])->assertCreated();

        $token = $res->json('data.token');
        $this->assertSame(48, strlen($token));
        $row = DB::table('provider_invites')->first();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertStringNotContainsString($token, json_encode($row));
        $this->assertSame('staff@example.test', $row->email);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, strtotime($row->expires_at), 5);
        Event::assertDispatched(ProviderInviteCreated::class);
        $this->assertStringNotContainsString($token, $this->api('GET', "/provider/{$provider->id}/invites", $owner)->getContent());
    }

    public function test_only_the_owner_manages_the_team_and_a_manager_only_sees_it(): void
    {
        $this->teamOn();
        $manager  = $this->client();
        $staff    = $this->client();
        $provider = $this->activeProvider($owner = $this->client(), ['manager' => $manager, 'staff' => $staff]);
        $p        = "/provider/{$provider->id}";

        $this->api('GET', "{$p}/members", $manager)->assertOk()->assertJsonCount(3, 'data');
        $this->api('GET', "{$p}/members", $staff)->assertForbidden();
        $this->api('POST', "{$p}/invites", $manager, ['role' => 'staff', 'email' => 'x@y.test'])->assertForbidden();
        $this->api('DELETE', "{$p}/members/".ProviderMember::query()->where('user_id', $staff->id)->value('id'), $manager)->assertForbidden();
        $this->api('POST', "{$p}/invites", $owner, ['role' => 'owner', 'email' => 'x@y.test'])->assertStatus(422);
        $this->api('POST', "{$p}/invites", $owner, ['role' => 'staff'])->assertStatus(422);
        $this->api('POST', "{$p}/invites", $owner, ['role' => 'staff', 'email' => 'x@y.test', 'phone' => '0555555555'])->assertStatus(422);
    }

    public function test_the_invitee_accepts_with_the_token_once_and_only_with_a_verified_matching_email(): void
    {
        $this->teamOn();
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $token    = $this->api('POST', "/provider/{$provider->id}/invites", $owner, ['role' => 'manager', 'email' => 'new@example.test'])->json('data.token');

        $invitee = $this->client(['email' => 'new@example.test']);
        $this->api('POST', '/client/provider-invites/accept', $invitee, ['token' => $token])->assertStatus(422); // not verified

        $wrong = $this->client(['email' => 'other@example.test', 'email_verified_at' => now()]);
        $this->api('POST', '/client/provider-invites/accept', $wrong, ['token' => $token])->assertStatus(422);

        $invitee->forceFill(['email_verified_at' => now()])->save();
        $this->api('POST', '/client/provider-invites/accept', $invitee, ['token' => 'nonsense'.str_repeat('x', 40)])->assertStatus(422);
        $this->api('POST', '/client/provider-invites/accept', $invitee, ['token' => $token])->assertOk()->assertJsonPath('data.role', 'manager');
        $this->assertTrue(ProviderMember::query()->where(['provider_id' => $provider->id, 'user_id' => $invitee->id, 'role' => 'manager'])->exists());

        $this->api('POST', '/client/provider-invites/accept', $invitee, ['token' => $token])->assertStatus(422); // single use
        $this->api('GET', "/provider/{$provider->id}/earnings", $invitee)->assertOk();
    }

    public function test_an_invitation_by_phone_matches_the_verified_phone_in_any_format(): void
    {
        $this->teamOn();
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $this->api('POST', "/provider/{$provider->id}/invites", $owner, ['role' => 'staff', 'phone' => '+966 55 123 4567'])->assertCreated();

        $invitee = $this->client(['phone' => '0551234567', 'phone_verified_at' => now()]);
        $list    = $this->api('GET', '/client/provider-invites', $invitee)->assertOk()->json('data');

        $this->assertCount(1, $list);
        $this->assertArrayNotHasKey('token', $list[0]);
        $this->api('POST', "/client/provider-invites/{$list[0]['id']}/accept", $invitee)->assertOk();
        $this->assertSame('staff', ProviderMember::query()->where('user_id', $invitee->id)->value('role'));
    }

    public function test_an_invitation_expires_after_seven_days(): void
    {
        $this->teamOn();
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $token    = $this->api('POST', "/provider/{$provider->id}/invites", $owner, ['role' => 'staff', 'email' => 'late@example.test'])->json('data.token');
        $invitee  = $this->client(['email' => 'late@example.test', 'email_verified_at' => now()]);

        $this->travel(7)->days();
        $this->travel(1)->minutes();

        $this->api('POST', '/client/provider-invites/accept', $invitee, ['token' => $token])->assertStatus(422);
        $this->assertSame([], $this->api('GET', '/client/provider-invites', $invitee)->json('data'));
    }

    public function test_revoking_and_reissuing_invalidate_the_older_token(): void
    {
        $this->teamOn();
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $p        = "/provider/{$provider->id}";
        $invitee  = $this->client(['email' => 'a@example.test', 'email_verified_at' => now()]);

        $first  = $this->api('POST', "{$p}/invites", $owner, ['role' => 'staff', 'email' => 'a@example.test']);
        $second = $this->api('POST', "{$p}/invites", $owner, ['role' => 'manager', 'email' => 'a@example.test']);

        $this->api('POST', '/client/provider-invites/accept', $invitee, ['token' => $first->json('data.token')])->assertStatus(422);

        $this->api('DELETE', "{$p}/invites/".$second->json('data.invite.id'), $owner)->assertOk();
        $this->api('DELETE', "{$p}/invites/".$second->json('data.invite.id'), $owner)->assertStatus(409);
        $this->api('POST', '/client/provider-invites/accept', $invitee, ['token' => $second->json('data.token')])->assertStatus(422);
        $this->assertSame(0, ProviderMember::query()->where('user_id', $invitee->id)->count());
    }

    public function test_an_invite_id_of_another_provider_is_a_404(): void
    {
        $this->teamOn();
        $mine  = $this->activeProvider($owner = $this->client());
        $other = $this->activeProvider($otherOwner = $this->client());
        $id    = $this->api('POST', "/provider/{$other->id}/invites", $otherOwner, ['role' => 'staff', 'email' => 'z@example.test'])->json('data.invite.id');

        $this->api('DELETE', "/provider/{$mine->id}/invites/{$id}", $owner)->assertNotFound();
        $this->assertNotNull(ProviderInvite::query()->find($id)->revoked_at === null ? true : null);
    }

    public function test_someone_already_a_member_cannot_be_invited_again(): void
    {
        $this->teamOn();
        $member   = $this->client(['email' => 'm@example.test']);
        $provider = $this->activeProvider($owner = $this->client(), ['staff' => $member]);

        $this->api('POST', "/provider/{$provider->id}/invites", $owner, ['role' => 'manager', 'email' => 'm@example.test'])->assertStatus(409);
    }

    public function test_leaving_removing_and_the_last_owner_rule(): void
    {
        $this->teamOn();
        $staff    = $this->client();
        $provider = $this->activeProvider($owner = $this->client(), ['staff' => $staff]);
        $p        = "/provider/{$provider->id}";

        $this->api('POST', "{$p}/leave", $owner)->assertStatus(409); // the only owner stays
        $this->api('POST', "{$p}/leave", $staff)->assertOk();
        $this->api('GET', "{$p}/profile", $staff)->assertNotFound();

        $second = $this->client();
        ProviderMember::query()->forceCreate(['provider_id' => $provider->id, 'user_id' => $second->id, 'role' => 'owner']);
        $this->api('POST', "{$p}/leave", $owner)->assertOk();
        $this->api('POST', "{$p}/leave", $second)->assertStatus(409);
        $this->assertSame(1, $provider->members()->count());
    }

    public function test_the_owner_removes_a_member_but_only_of_this_provider(): void
    {
        $this->teamOn();
        $staff    = $this->client();
        $provider = $this->activeProvider($owner = $this->client(), ['staff' => $staff]);
        $foreign  = $this->activeProvider($this->client(), ['staff' => $this->client()]);
        $foreignM = $foreign->members()->where('role', 'staff')->value('id');
        $p        = "/provider/{$provider->id}";

        $this->api('DELETE', "{$p}/members/{$foreignM}", $owner)->assertNotFound();
        $this->api('DELETE', "{$p}/members/".$provider->members()->where('user_id', $staff->id)->value('id'), $owner)->assertOk();
        $this->assertFalse($provider->members()->where('user_id', $staff->id)->exists());
    }
}
