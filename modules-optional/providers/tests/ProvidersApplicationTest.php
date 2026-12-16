<?php

declare(strict_types=1);

namespace Modules\Providers\Tests;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Approvals\Approvals;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;
use Modules\Providers\Testing\ProvidersHelpers;
use Tests\TestCase;

final class ProvidersApplicationTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase;

    private const IBAN = 'SA0380000000608010167519';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootProviders();
    }

    public function test_a_client_applies_and_the_provider_starts_pending_with_them_as_owner(): void
    {
        $user = $this->client();

        $res = $this->api('POST', '/client/provider-applications', $user, ['name_ar' => 'مزود', 'name_en' => 'Acme'])->assertCreated();

        $provider = Provider::query()->findOrFail($res->json('data.id'));
        $this->assertSame('pending', $provider->status);
        $this->assertSame('owner', $res->json('data.my_role'));
        $this->assertSame(1, ProviderMember::query()->where(['provider_id' => $provider->id, 'user_id' => $user->id, 'role' => 'owner'])->count());
        $this->assertSame(['status'], array_keys($provider->pendingApproval()->firstOrFail()->proposed));
        $this->assertNull($provider->approved_at);
    }

    public function test_an_application_needs_a_name_and_a_login(): void
    {
        $this->api('POST', '/client/provider-applications', $this->client(), [])->assertStatus(422);
        $this->api('POST', '/client/provider-applications', null, ['name_ar' => 'x'])->assertUnauthorized();
    }

    public function test_the_admin_approves_through_the_approvals_inbox_and_the_provider_becomes_active(): void
    {
        $user = $this->client();
        $id   = $this->api('POST', '/client/provider-applications', $user, ['name_ar' => 'مزود'])->json('data.id');
        $req  = Provider::query()->findOrFail($id)->pendingApproval()->firstOrFail();

        $this->api('POST', "/admin/approvals/{$req->id}/approve", $this->superAdmin())->assertOk();

        $provider = Provider::query()->findOrFail($id);
        $this->assertSame('active', $provider->status);
        $this->assertNotNull($provider->approved_at);
    }

    public function test_a_rejected_application_shows_the_reason_and_can_be_submitted_again(): void
    {
        $user     = $this->client();
        $id       = $this->api('POST', '/client/provider-applications', $user, ['name_ar' => 'مزود'])->json('data.id');
        $provider = Provider::query()->findOrFail($id);

        app(Approvals::class)->reject($provider->pendingApproval()->firstOrFail(), 'Missing registration', ['status'], $this->superAdmin());

        $this->api('GET', "/provider/{$id}/profile", $user)->assertOk()->assertJsonPath('data.last_rejection.reason', 'Missing registration');
        $this->api('PUT', "/provider/{$id}/profile", $user, ['commercial_registration' => '1010101010'])->assertOk();
        $this->api('POST', "/provider/{$id}/application/resubmit", $user)->assertSuccessful();
        $this->assertSame(1, $provider->approvalRequests()->where('status', ApprovalRequest::PENDING)->count());
    }

    public function test_the_applicant_is_told_the_decision_with_the_reason_and_a_profile_change_is_not_announced(): void
    {
        if (! class_exists(\App\Notifications\GeneralNotification::class)) {
            $this->markTestSkipped('notifications module not installed');
        }

        $approved = $this->client();
        $rejected = $this->client();
        $idA      = $this->api('POST', '/client/provider-applications', $approved, ['name_ar' => 'مزود'])->json('data.id');
        $idR      = $this->api('POST', '/client/provider-applications', $rejected, ['name_ar' => 'مزود ٢'])->json('data.id');
        $admin    = $this->superAdmin();

        app(Approvals::class)->approve(Provider::query()->findOrFail($idA)->pendingApproval()->firstOrFail(), $admin);
        app(Approvals::class)->reject(Provider::query()->findOrFail($idR)->pendingApproval()->firstOrFail(), 'Missing registration', ['status'], $admin);

        $a = $approved->notifications()->get();
        $r = $rejected->notifications()->get();
        $this->assertSame(['provider_application_approved'], $a->map(fn ($n) => $n->data['payload']['scenario'])->all());
        $this->assertSame(['provider_application_rejected'], $r->map(fn ($n) => $n->data['payload']['scenario'])->all());
        $this->assertStringContainsString('Missing registration', json_encode($r->first()->data, JSON_UNESCAPED_UNICODE));

        // A later profile change decided by the admin is not an application: nothing more is sent.
        $this->api('PUT', "/provider/{$idA}/profile", $approved, ['name_en' => 'New name'])->assertOk();
        $change = Provider::query()->findOrFail($idA)->pendingApproval()->first();

        if ($change !== null) {
            app(Approvals::class)->approve($change, $admin);
        }

        $this->assertSame(1, $approved->notifications()->count());
    }

    public function test_a_client_who_is_also_a_provider_member_uses_both_route_groups(): void
    {
        $user     = $this->client();
        $provider = $this->activeProvider($user);

        $this->api('GET', '/client/providers', $user)->assertOk()->assertJsonPath('data.0.id', $provider->id)->assertJsonPath('data.0.my_role', 'owner');
        $this->api('GET', "/provider/{$provider->id}/profile", $user)->assertOk()->assertJsonPath('data.id', $provider->id);
        $this->api('GET', '/client/provider-invites', $user)->assertOk(); // a client-group route stays reachable
    }

    public function test_no_provider_route_uses_rbac_auto_and_the_admin_ones_do(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();

            if (str_starts_with($route->getName() ?? '', 'provider.') || str_starts_with($route->getName() ?? '', 'client.provider')) {
                $this->assertNotContains('rbac.auto', $middleware, $route->getName());
            }

            if (str_starts_with($route->getName() ?? '', 'admin.providers.')) {
                $this->assertContains('rbac.auto', $middleware, $route->getName());
            }
        }
    }

    public function test_a_stranger_gets_404_not_403_for_any_provider(): void
    {
        $provider = $this->activeProvider();
        $stranger = $this->client();

        $this->api('GET', "/provider/{$provider->id}/profile", $stranger)->assertNotFound();
        $this->api('GET', '/provider/999999/profile', $stranger)->assertNotFound();
        $this->api('GET', "/provider/{$provider->id}/profile", null)->assertUnauthorized();
    }

    public function test_the_owner_of_one_provider_cannot_reach_another(): void
    {
        $mine  = $this->activeProvider($owner = $this->client());
        $other = $this->activeProvider();

        $this->api('GET', "/provider/{$mine->id}/profile", $owner)->assertOk();
        $this->api('GET', "/provider/{$other->id}/profile", $owner)->assertNotFound();
        $this->api('PUT', "/provider/{$other->id}/profile", $owner, ['description_ar' => 'x'])->assertNotFound();
    }

    public function test_the_ability_map_owner_manager_staff(): void
    {
        $manager  = $this->client();
        $staff    = $this->client();
        $owner    = $this->client();
        $provider = $this->activeProvider($owner, ['manager' => $manager, 'staff' => $staff]);
        $p        = "/provider/{$provider->id}";

        $this->api('GET', "{$p}/payout", $owner)->assertOk();
        $this->api('GET', "{$p}/payout", $manager)->assertForbidden();
        $this->api('GET', "{$p}/payout", $staff)->assertForbidden();

        $this->api('GET', "{$p}/earnings", $manager)->assertOk();
        $this->api('GET', "{$p}/earnings", $staff)->assertForbidden();

        $this->api('PUT', "{$p}/profile", $manager, ['description_ar' => 'x'])->assertOk();
        $this->api('PUT', "{$p}/profile", $staff, ['description_ar' => 'x'])->assertForbidden();

        $this->api('POST', "{$p}/close", $manager)->assertForbidden();
    }

    public function test_a_pending_provider_can_only_edit_its_application(): void
    {
        $user = $this->client();
        $id   = $this->api('POST', '/client/provider-applications', $user, ['name_ar' => 'مزود'])->json('data.id');

        $this->api('GET', "/provider/{$id}/profile", $user)->assertOk();
        $this->api('PUT', "/provider/{$id}/profile", $user, ['name_ar' => 'اسم جديد'])->assertOk(); // applies at once while pending
        $this->assertSame('اسم جديد', Provider::query()->findOrFail($id)->name_ar);
        $this->api('GET', "/provider/{$id}/earnings", $user)->assertForbidden();
        $this->api('GET', "/provider/{$id}/payout", $user)->assertForbidden();
    }

    public function test_free_fields_apply_at_once_and_gated_fields_wait_for_approval(): void
    {
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);

        $res = $this->api('PUT', "/provider/{$provider->id}/profile", $owner, ['description_ar' => 'وصف', 'name_en' => 'Renamed'])->assertOk();

        $provider->refresh();
        $this->assertSame('وصف', $provider->description_ar);
        $this->assertSame('Provider', $provider->name_en, 'name_en waits');
        $this->assertSame(['name_en'], $res->json('data.pending_change.fields'));

        $this->api('PUT', "/provider/{$provider->id}/profile", $owner, ['tax_number' => '3000'])->assertStatus(409); // one request at a time

        $this->approve($provider);
        $this->assertSame('Renamed', $provider->refresh()->name_en);
    }

    public function test_bank_details_are_owner_only_encrypted_masked_and_wait_for_approval(): void
    {
        $owner    = $this->client();
        $manager  = $this->client();
        $provider = $this->activeProvider($owner, ['manager' => $manager]);
        $path     = "/provider/{$provider->id}/payout";
        $body     = ['iban' => self::IBAN, 'account_name' => 'Acme Co', 'bank_name' => 'Bank'];

        $this->api('PUT', $path, $manager, $body)->assertForbidden();
        $this->api('PUT', $path, $owner, ['iban' => 'DE89370400440532013000', 'account_name' => 'x'])->assertStatus(422);
        $this->api('PUT', $path, $owner, $body)->assertStatus(202);

        $this->assertNull($provider->refresh()->bankDetails(), 'the old (empty) details stay until approval');
        $this->api('GET', $path, $owner)->assertJsonPath('data.pending_change', true);

        $stored = $provider->pendingApproval()->firstOrFail()->proposed[Provider::BANK_FIELD];
        $this->assertStringNotContainsString(self::IBAN, json_encode($stored));
        $this->assertStringNotContainsString(self::IBAN, (string) \DB::table('approval_requests')->value('proposed'));

        $this->approve($provider);

        $this->assertStringNotContainsString(self::IBAN, (string) \DB::table('providers')->value('bank_details'));
        $this->assertSame(self::IBAN, $provider->refresh()->bankDetails()['iban']);

        $shown = $this->api('GET', $path, $owner)->assertOk();
        $this->assertSame(str_repeat('*', 20).'7519', $shown->json('data.bank.iban'));
        $this->assertStringNotContainsString(self::IBAN, $shown->getContent());
    }

    public function test_the_admin_sees_the_decrypted_bank_change_in_the_approval_but_it_is_never_listed_as_ciphertext(): void
    {
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $this->api('PUT', "/provider/{$provider->id}/payout", $owner, ['iban' => self::IBAN, 'account_name' => 'Acme Co'])->assertStatus(202);

        $req  = $provider->pendingApproval()->firstOrFail();
        $show = $this->api('GET', "/admin/approvals/{$req->id}", $this->superAdmin())->assertOk();

        $this->assertStringContainsString(self::IBAN, $show->getContent());
    }

    public function test_suspended_and_closed_providers_keep_only_their_inactive_abilities(): void
    {
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $p        = "/provider/{$provider->id}";

        $provider->forceFill(['status' => Provider::SUSPENDED])->save();
        $this->api('GET', "{$p}/profile", $owner)->assertOk();
        $this->api('GET', "{$p}/earnings", $owner)->assertForbidden();
        $this->api('PUT', "{$p}/profile", $owner, ['description_ar' => 'x'])->assertForbidden();

        $provider->forceFill(['status' => Provider::CLOSED])->save();
        $this->api('GET', "{$p}/profile", $owner)->assertOk();
        $this->api('GET', "{$p}/payout", $owner)->assertForbidden();
    }

    public function test_the_admin_lists_filters_suspends_activates_and_closes(): void
    {
        $a     = $this->activeProvider();
        $b     = $this->activeProvider();
        $admin = $this->superAdmin();

        $this->api('GET', '/admin/providers', $admin)->assertOk()->assertJsonPath('data.meta.total', 2);
        $this->api('GET', '/admin/providers?q=Provider&status=active', $admin)->assertJsonPath('data.meta.total', 2);
        $this->api('GET', '/admin/providers?status=nonsense', $admin)->assertStatus(422);

        $this->api('POST', "/admin/providers/{$a->id}/suspend", $admin)->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->api('POST', "/admin/providers/{$a->id}/suspend", $admin)->assertStatus(409);
        $this->api('POST', "/admin/providers/{$a->id}/activate", $admin)->assertOk()->assertJsonPath('data.status', 'active');
        $this->api('POST', "/admin/providers/{$b->id}/close", $admin)->assertOk()->assertJsonPath('data.status', 'closed');
        $this->api('POST', "/admin/providers/{$b->id}/activate", $admin)->assertStatus(409);
    }

    public function test_admin_endpoints_need_the_permission_and_a_client_cannot_call_them(): void
    {
        $provider = $this->activeProvider($owner = $this->client());

        $this->api('GET', '/admin/providers', $owner)->assertForbidden();
        $this->api('GET', '/admin/providers', $this->staff([]))->assertForbidden();
        $this->api('GET', '/admin/providers', $this->staff(['admin.providers.index']))->assertOk();
        $this->api('POST', "/admin/providers/{$provider->id}/suspend", $this->staff(['admin.providers.index']))->assertForbidden();
    }

    public function test_the_gateway_destination_is_admin_only_and_saved(): void
    {
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);

        $this->api('PUT', "/admin/providers/{$provider->id}/gateway-destination", $owner, ['gateway_destination_id' => 'dest_1'])->assertForbidden();
        $this->api('PUT', "/admin/providers/{$provider->id}/gateway-destination", $this->superAdmin(), ['gateway_destination_id' => 'dest_1'])
            ->assertOk()->assertJsonPath('data.gateway_destination_id', 'dest_1');
        $this->assertSame('dest_1', $provider->refresh()->gateway_destination_id);
        $this->api('PUT', "/provider/{$provider->id}/profile", $owner, ['gateway_destination_id' => 'evil'])->assertOk();
        $this->assertSame('dest_1', $provider->refresh()->gateway_destination_id, 'a provider cannot set it');
    }

    public function test_closing_a_pending_provider_closes_its_application_and_it_cannot_come_back_by_approval(): void
    {
        $user = $this->client();
        $id   = $this->api('POST', '/client/provider-applications', $user, ['name_ar' => 'مزود'])->json('data.id');
        $req  = Provider::query()->findOrFail($id)->pendingApproval()->firstOrFail();

        $this->api('POST', "/admin/providers/{$id}/close", $this->superAdmin())->assertOk();

        $this->assertSame('rejected', $req->refresh()->status);
        $this->api('POST', "/admin/approvals/{$req->id}/approve", $this->superAdmin())->assertStatus(409);
        $this->assertSame('closed', Provider::query()->findOrFail($id)->status);
    }

    public function test_an_approval_to_active_is_refused_unless_the_provider_is_pending(): void
    {
        $provider = $this->activeProvider();
        $provider->forceFill(['status' => Provider::CLOSED])->save();
        $req = app(Approvals::class)->submit($provider->refresh(), ['status' => Provider::ACTIVE]);

        $this->api('POST', "/admin/approvals/{$req->id}/approve", $this->superAdmin())->assertStatus(409);
        $this->assertSame('closed', $provider->refresh()->status);
        $this->assertSame('pending', $req->refresh()->status, 'the request stays open for the admin to reject');
    }

    public function test_a_gateway_destination_cannot_be_given_to_two_open_providers(): void
    {
        $a     = $this->activeProvider();
        $b     = $this->activeProvider();
        $c     = $this->activeProvider();
        $admin = $this->superAdmin();

        $this->api('PUT', "/admin/providers/{$a->id}/gateway-destination", $admin, ['gateway_destination_id' => 'dest_X'])->assertOk();
        $this->api('PUT', "/admin/providers/{$b->id}/gateway-destination", $admin, ['gateway_destination_id' => 'dest_X'])->assertStatus(409);
        $this->api('PUT', "/admin/providers/{$a->id}/gateway-destination", $admin, ['gateway_destination_id' => 'dest_X'])->assertOk(); // the same provider again
        $this->assertNull($b->refresh()->gateway_destination_id);

        $this->api('POST', "/admin/providers/{$a->id}/close", $admin)->assertOk();
        $this->api('PUT', "/admin/providers/{$c->id}/gateway-destination", $admin, ['gateway_destination_id' => 'dest_X'])->assertOk(); // freed by a closed one
    }

    public function test_the_morph_alias_is_provider(): void
    {
        $this->assertSame(Provider::class, Relation::getMorphedModel('provider'));
    }
}
